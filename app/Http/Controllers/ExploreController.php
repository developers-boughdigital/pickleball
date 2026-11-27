<?php

namespace App\Http\Controllers;

use App\Models\Club;
use App\Models\ClubSession;
use App\Models\Locality;
use Carbon\CarbonImmutable;
use App\Models\Venue;
use App\Support\Area;
use App\Support\SampleCoaches;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * The public directory: an area page ("Pickleball in Victoria"), full club and
 * venue lists, the coach index, and a page per club and venue.
 *
 * Only published listings are shown (files/IMPORT_GUIDE.md, rule 3). Admins can
 * add ?drafts=1 to preview everything before it goes live.
 */
class ExploreController extends Controller
{
    private const PER_PAGE = 24;

    public function index(Request $request): RedirectResponse
    {
        // Links from before the area page (/explore?tab=venues&q=…) went straight to a list.
        if ($request->hasAny(['tab', 'q', 'lat'])) {
            return redirect()->route($request->query('tab') === 'venues' ? 'explore.venues' : 'explore.clubs', $request->except('tab'));
        }

        // The area page moved to /play/{state}/{city}/{council}/{suburb}/.
        $area = $this->legacyArea($request);

        return redirect()->to($area->url($request->boolean('drafts') ? ['drafts' => 1] : []), 301);
    }

    public function clubs(Request $request): View
    {
        return $this->list($request, 'clubs');
    }

    public function venues(Request $request): View
    {
        return $this->list($request, 'venues');
    }

    public function coaches(Request $request): View
    {
        $near = $this->near($request);
        $filters = [
            'where' => $request->string('where')->trim()->limit(60, '')->value() ?: null,
            'distance' => in_array((int) $request->query('distance'), [5, 10, 25, 50]) ? (int) $request->query('distance') : 25,
            'levels' => $this->pick($request, 'levels', Club::LEVELS),
            'types' => $this->pick($request, 'types', SampleCoaches::LESSON_TYPES),
            'focus' => $this->pick($request, 'focus', SampleCoaches::FOCUS),
            'price' => array_key_exists((string) $request->query('price'), SampleCoaches::PRICES) ? $request->query('price') : null,
            'times' => $this->pick($request, 'times', SampleCoaches::TIMES),
            'accreditation' => $this->pick($request, 'accreditation', SampleCoaches::ACCREDITATIONS),
            'wwcc' => $request->boolean('wwcc'),
            'sort' => in_array($request->query('sort'), ['nearest', 'price']) ? $request->query('sort') : 'best',
        ];

        $coaches = SampleCoaches::all()
            ->map(fn (array $coach) => $coach + ['km' => $near ? $this->km($near, $coach['lat'], $coach['lng']) : null])
            ->when($near, fn (Collection $coaches) => $coaches->where('km', '<=', $filters['distance']))
            ->when(! $near && $filters['where'], fn (Collection $coaches) => $coaches->filter(fn (array $coach) => str_contains(
                mb_strtolower("{$coach['suburb']} {$coach['state']} ".Venue::STATE_NAMES[$coach['state']]),
                mb_strtolower($filters['where']),
            )))
            ->filter(fn (array $coach) => (! $filters['levels'] || array_intersect($filters['levels'], $coach['levels']))
                && (! $filters['types'] || array_intersect($filters['types'], $coach['types']))
                && (! $filters['focus'] || array_intersect($filters['focus'], $coach['focus']))
                && (! $filters['times'] || array_intersect($filters['times'], $coach['times']))
                && (! $filters['accreditation'] || in_array($coach['accreditation'], $filters['accreditation']))
                && (! $filters['wwcc'] || $coach['wwcc'])
                && (! $filters['price'] || ($coach['price_cents'] >= SampleCoaches::PRICES[$filters['price']][1] && $coach['price_cents'] <= SampleCoaches::PRICES[$filters['price']][2])))
            ->sortBy(match ($filters['sort']) {
                'nearest' => fn (array $coach) => $coach['km'] ?? PHP_INT_MAX,
                'price' => 'price_cents',
                default => fn (array $coach) => -count(array_intersect($filters['focus'] ?: $coach['focus'], $coach['focus'])),
            })
            ->values();

        $drafts = $this->showsDrafts($request);

        return view('explore.coaches', [
            'coaches' => $coaches,
            'filters' => $filters,
            'near' => $near,
            'drafts' => $drafts,
            // Real data while coaches are placeholders: clubs that say they coach.
            'coachingClubs' => Club::query()->visible($drafts)
                ->where('coaching_available', true)
                ->when(! $near && $filters['where'], fn (Builder $query, string $where) => $query->search($where))
                ->when($filters['levels'], fn (Builder $query, array $levels) => $query->where(fn (Builder $query) => collect($levels)->each(fn ($level) => $query->orWhereJsonContains('levels', $level))))
                ->orderByRaw('coach_names_text is null')->orderBy('name')
                ->limit(6)->get(),
        ]);
    }

    public function club(Request $request, Club $club): View
    {
        $drafts = $this->showsDrafts($request);
        abort_unless($drafts || $club->status === 'published', 404);

        $club->load(['venues' => fn ($query) => $query->visible($drafts)->orderByDesc('club_venue.is_primary')->orderBy('name')]);

        return view('explore.club', ['club' => $club, 'drafts' => $drafts]);
    }

    public function venue(Request $request, Venue $venue): View
    {
        $drafts = $this->showsDrafts($request);
        abort_unless($drafts || $venue->status === 'published', 404);

        $venue->load(['clubs' => fn ($query) => $query->visible($drafts)->orderByDesc('club_venue.is_primary')->orderBy('name')]);

        // The weekly sessions of the clubs shown here, as dated sessions for the next two weeks, in the venue's time.
        $sessions = $venue->sessions()->active()->whereIn('club_id', $venue->clubs->modelKeys())
            ->orderBy('weekday')->orderBy('starts_at')->get()
            ->each(fn (ClubSession $session) => $session->setRelation('club', $venue->clubs->find($session->club_id)));
        $now = CarbonImmutable::now($venue->timezone());

        return view('explore.venue', [
            'venue' => $venue,
            'drafts' => $drafts,
            'sessions' => $sessions,
            'now' => $now,
            'upcoming' => ClubSession::occurrences($sessions, $now),
            'nearby' => $this->nearbyVenues($venue, $drafts),
            // "Pickleball by state" at the foot of the page.
            'states' => Venue::query()->visible($drafts)->whereNotNull('state')
                ->selectRaw('state, count(*) as total')->groupBy('state')->orderByDesc('total')->pluck('total', 'state'),
        ]);
    }

    /** The three closest other venues, nearest first, each with its distance (distanceKm()). */
    private function nearbyVenues(Venue $venue, bool $drafts): Collection
    {
        if ($venue->latitude === null || $venue->longitude === null) {
            return collect();
        }

        return Venue::query()->visible($drafts)->whereKeyNot($venue->getKey())
            ->whereNotNull('latitude')->whereNotNull('longitude')
            ->select('*')->selectRaw($this->distanceSql(['lat' => $venue->latitude, 'lng' => $venue->longitude]).' as distance')
            ->orderBy('distance')->limit(3)->get()
            // Over 50 km away isn't "near" any more.
            ->filter(fn (Venue $other) => $other->distanceKm() <= 50)->values();
    }

    private function list(Request $request, string $tab): View
    {
        $drafts = $this->showsDrafts($request);
        $near = $this->near($request);
        $state = $this->state($request);

        $filters = [
            'q' => $request->string('q')->trim()->limit(100, '')->value() ?: null,
            'state' => $state,
            'city' => $state ? $this->text($request, 'city') : null,
            'council' => $state ? $this->text($request, 'council') : null,
            'suburb' => $state ? $this->text($request, 'suburb') : null,
            'level' => array_key_exists((string) $request->query('level'), Club::LEVELS) ? $request->query('level') : null,
            'beginners' => $request->boolean('beginners'),
            'coaching' => $request->boolean('coaching'),
            'equipment' => $request->boolean('equipment'),
            'come_and_try' => $request->boolean('come_and_try'),
            'max_fee' => in_array((int) $request->query('max_fee'), [10, 15, 20]) ? (int) $request->query('max_fee') : null,
            'setting' => array_key_exists((string) $request->query('setting'), Venue::SETTINGS) ? $request->query('setting') : null,
            'lights' => $request->boolean('lights'),
            'free' => $request->boolean('free'),
        ];

        $results = $tab === 'clubs' ? $this->clubResults($filters, $near, $drafts) : $this->venueResults($filters, $near, $drafts);

        return view('explore.list', [
            'tab' => $tab,
            'filters' => $filters,
            'near' => $near,
            'drafts' => $drafts,
            'canPreview' => $this->canPreview($request),
            'results' => $results->withQueryString(),
            'area' => $this->areaOf($filters),
        ]);
    }

    private function clubResults(array $filters, ?array $near, bool $drafts): LengthAwarePaginator
    {
        $query = Club::query()
            ->visible($drafts)
            ->search($filters['q'])
            ->tap(fn (Builder $query) => $this->areaOf($filters)->scope($query))
            ->withCount(['venues' => fn (Builder $query) => $query->visible($drafts)])
            ->when($filters['level'], fn (Builder $query, string $level) => $query->whereJsonContains('levels', $level))
            ->when($filters['beginners'], fn (Builder $query) => $query->where('beginners_welcome', true))
            ->when($filters['coaching'], fn (Builder $query) => $query->where('coaching_available', true))
            ->when($filters['equipment'], fn (Builder $query) => $query->where('equipment_provided', true))
            ->when($filters['come_and_try'], fn (Builder $query) => $query->where('come_and_try', true))
            ->when($filters['max_fee'], fn (Builder $query, int $dollars) => $query->where('casual_fee_cents', '<=', $dollars * 100));

        if ($near) {
            // A club is as close as the nearest venue it plays at.
            $query->addSelect(['distance' => Venue::query()
                ->join('club_venue', 'club_venue.venue_id', '=', 'venues.id')
                ->whereColumn('club_venue.club_id', 'clubs.id')
                ->selectRaw('coalesce(min('.$this->distanceSql($near).'), '.Venue::UNKNOWN_DISTANCE.')'),
            ])->orderBy('distance');
        }

        return $query->orderBy('name')->paginate(self::PER_PAGE);
    }

    private function venueResults(array $filters, ?array $near, bool $drafts): LengthAwarePaginator
    {
        $query = Venue::query()
            ->visible($drafts)
            ->search($filters['q'])
            ->tap(fn (Builder $query) => $this->areaOf($filters)->scope($query))
            ->withCount(['clubs' => fn (Builder $query) => $query->visible($drafts)])
            ->when($filters['setting'], fn (Builder $query, string $setting) => $query->whereIn('indoor_outdoor', $setting === 'both' ? ['both'] : [$setting, 'both']))
            ->when($filters['lights'], fn (Builder $query) => $query->where('lights', true))
            ->when($filters['free'], fn (Builder $query) => $query->where('free_to_use', true));

        if ($near) {
            $query->selectRaw('coalesce('.$this->distanceSql($near).', '.Venue::UNKNOWN_DISTANCE.') as distance')->orderBy('distance');
        }

        return $query->orderBy('name')->paginate(self::PER_PAGE);
    }

    /**
     * Squared distance in "degrees", good enough to sort by and cheap enough to run
     * anywhere (no trig in SQL). The view turns it into kilometres.
     */
    private function distanceSql(array $near): string
    {
        $lat = (float) $near['lat'];
        $lng = (float) $near['lng'];
        $scale = cos(deg2rad($lat)); // a degree of longitude shrinks away from the equator

        return "((latitude - {$lat}) * (latitude - {$lat}) + (longitude - {$lng}) * {$scale} * (longitude - {$lng}) * {$scale})";
    }

    /** The same flat-earth sum in PHP, in km, for the placeholder coaches. */
    private function km(array $near, float $lat, float $lng): float
    {
        $scale = cos(deg2rad($near['lat']));

        return sqrt(($lat - $near['lat']) ** 2 + (($lng - $near['lng']) * $scale) ** 2) * 111.32;
    }

    /** @return array{lat: float, lng: float}|null */
    private function near(Request $request): ?array
    {
        $lat = $request->query('lat');
        $lng = $request->query('lng');

        if (! is_numeric($lat) || ! is_numeric($lng) || abs($lat) > 90 || abs($lng) > 180) {
            return null;
        }

        return ['lat' => round((float) $lat, 4), 'lng' => round((float) $lng, 4)];
    }

    private function state(Request $request): ?string
    {
        $state = strtoupper((string) $request->query('state'));

        return in_array($state, Venue::STATES) ? $state : null;
    }

    private function text(Request $request, string $key): ?string
    {
        return $request->string($key)->trim()->limit(100, '')->value() ?: null;
    }

    /**
     * The area the list filters describe. ?council=Banyule on its own is fine:
     * the levels above it are filled from a listing or suburb that has it.
     */
    private function areaOf(array $filters): Area
    {
        ['state' => $state, 'city' => $city, 'council' => $council, 'suburb' => $suburb] = $filters;

        if ($state && (! $city && ($council || $suburb) || ! $council && $suburb)) {
            $column = $suburb ? 'suburb' : 'council';
            $match = collect([Venue::class, Club::class, Locality::class])->map(fn (string $model) => $model::query()
                ->where('state', $state)->whereRaw("lower({$column}) = ?", [mb_strtolower($suburb ?? $council)])
                ->whereNotNull('city')->first(['city', 'council']))->filter()->first();
            $city ??= $match?->city;
            $council ??= $match?->council;
        }

        return Area::make($state, $city, $council, $suburb);
    }

    /**
     * The old ?state=VIC&area=Echuca links: the area could be a city, council or
     * suburb, so look for a listing that has it.
     */
    private function legacyArea(Request $request): Area
    {
        $state = $this->state($request);
        $name = $state ? $this->text($request, 'area') : null;
        if (! $name) {
            return $state ? Area::make($state) : Area::australia();
        }

        foreach (['city', 'council', 'suburb'] as $level) {
            $listing = Venue::query()->where('state', $state)->whereRaw("lower({$level}) = ?", [mb_strtolower($name)])->first()
                ?? Club::query()->where('state', $state)->whereRaw("lower({$level}) = ?", [mb_strtolower($name)])->first();
            if ($listing && ($level === 'city' || $listing->city) && ($level !== 'suburb' || $listing->council)) {
                return Area::make($state, $listing->city, $level === 'city' ? null : $listing->council, $level === 'suburb' ? $listing->suburb : null);
            }
        }

        return Area::make($state);
    }

    /** The values of a multi-choice query parameter that are among $allowed's keys. */
    private function pick(Request $request, string $key, array $allowed): array
    {
        return array_values(array_intersect((array) $request->query($key), array_keys($allowed)));
    }

    private function canPreview(Request $request): bool
    {
        return (bool) $request->user()?->canAny(['clubs.view', 'venues.view']);
    }

    private function showsDrafts(Request $request): bool
    {
        return $request->boolean('drafts') && $this->canPreview($request);
    }
}
