<?php

namespace App\Http\Controllers;

use App\Models\Club;
use App\Models\ClubSession;
use App\Models\Coach;
use App\Models\CoachBooking;
use App\Models\Locality;
use App\Models\Venue;
use App\Support\Area;
use App\Support\CoachDirectory;
use App\Support\Coaches\Lessons;
use App\Support\CoachSearch;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/** Public directory pages. Admins can add ?drafts=1 to include unpublished listings. */
class ExploreController extends Controller
{
    private const PER_PAGE = 24;

    public function index(Request $request): RedirectResponse
    {
        // Old links like /explore?tab=venues&q=... went straight to a list.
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

    /**
     * Coaches by state, near a suburb or postcode, with filters (design PUB-29). The state tabs
     * count every listed coach; a suburb typed in the box picks its state's tab and measures from it.
     */
    public function coaches(Request $request): View
    {
        $drafts = $this->showsDrafts($request);
        // ?where= is the old name for the box.
        $text = $request->string($request->has('near') ? 'near' : 'where')->squish()->limit(60, '')->value() ?: null;
        $state = $this->state($request);
        if ($text && ($named = $this->stateNamed($text))) {
            [$state, $text] = [$named, null];
        }
        $place = $text ? $this->placeFor($text, $state) : null;
        $state = $place->state ?? $state;
        $near = $place ? ['lat' => (float) $place->latitude, 'lng' => (float) $place->longitude] : $this->near($request);

        $filters = [
            'near' => $text,
            'state' => $state,
            // Only with somewhere to measure from. Blank is "Any".
            'distance' => $near && in_array((int) $request->query('distance'), [5, 10, 25], true) ? (int) $request->query('distance') : null,
            'levels' => $this->pick($request, 'levels', Club::LEVELS),
            'types' => $this->pick($request, 'types', Coach::LESSON_KINDS),
            'accreditation' => $this->pick($request, 'accreditation', CoachSearch::accreditations()),
            'wwcc' => $request->boolean('wwcc'),
            // On until they untick it (the form sends unknown=0 then, from a hidden field).
            'unknown' => $request->has('unknown') ? $request->boolean('unknown') : true,
            'sort' => $request->query('sort') === 'price' ? 'price' : 'nearest',
        ];

        $all = CoachDirectory::listed()
            // How far the nearest place they coach is. Unknown when we can't place them.
            ->each(fn (Coach $coach) => $coach->setAttribute('km', $near && $coach->points
                ? collect($coach->points)->map(fn (array $point) => $this->km($near, $point[0], $point[1]))->min()
                : null));
        $inArea = $state ? $all->where('state', $state)->values() : $all;
        // Words that aren't a suburb we know: a venue's name, an area they say they cover.
        if ($text && ! $place) {
            $words = mb_strtolower($text);
            $inArea = $inArea->filter(fn (Coach $coach) => str_contains(mb_strtolower(implode(' ', [
                $coach->first_name, $coach->last_name, $coach->suburb, $coach->areas, $coach->city, $coach->council,
                ...$coach->venues->flatMap(fn (Venue $venue) => [$venue->name, $venue->suburb]),
            ])), $words))->values();
        }

        $search = new CoachSearch($inArea, $filters);
        ['sure' => $sure, 'unsure' => $unsure] = $search->results();
        $order = fn (Collection $coaches) => match (true) {
            // No price listed goes last.
            $filters['sort'] === 'price' => $coaches->sortBy(fn (Coach $coach) => $coach->fromPrice()['cents'] ?? PHP_INT_MAX)->values(),
            (bool) $near => $coaches->sortBy(fn (Coach $coach) => $coach->km ?? PHP_INT_MAX)->values(),
            // Nowhere to measure from: the fullest profiles first.
            default => CoachDirectory::fullestFirst($coaches),
        };

        return view('explore.coaches', [
            'sure' => $order($sure),
            'unsure' => $order($unsure),
            'counts' => $search->counts(),
            'perState' => $all->countBy('state'),
            'listedHere' => $inArea->count(),
            'place' => $place,
            'filters' => $filters,
            'near' => $near,
            'drafts' => $drafts,
        ]);
    }

    /** "Victoria", "vic" or "VIC": a state on its own picks that state's tab. */
    private function stateNamed(string $text): ?string
    {
        $code = strtoupper($text);
        if (in_array($code, Venue::STATES, true)) {
            return $code;
        }
        $named = array_search(mb_strtolower($text), array_map('mb_strtolower', Venue::STATE_NAMES), true);

        return $named === false ? null : $named;
    }

    /**
     * The suburb to measure from: "Thornbury 3071", "3071", "Thornbury" or "Thornbury VIC".
     * On a state's tab, that state's Thornbury wins over one elsewhere.
     */
    private function placeFor(string $text, ?string $tab): ?Locality
    {
        $postcode = preg_match('/\b(\d{4})\b/', $text, $match) ? $match[1] : null;
        $words = trim((string) preg_replace('/\b\d{4}\b/', '', $text), ' ,');
        $state = null;
        if (preg_match('/^(.+?)[\s,]+([a-z]{2,3})$/i', $words, $parts) && in_array(strtoupper($parts[2]), Venue::STATES, true)) {
            [$words, $state] = [trim($parts[1], ' ,'), strtoupper($parts[2])];
        }
        if (! $postcode && $words === '') {
            return null;
        }

        $query = Locality::query()->whereNotNull('latitude')->whereNotNull('longitude')
            ->when($postcode, fn (Builder $query) => $query->where('postcode', $postcode))
            ->when($words !== '', fn (Builder $query) => $query->whereRaw('upper(suburb) = ?', [mb_strtoupper($words)]))
            ->when($state, fn (Builder $query) => $query->where('state', $state))
            ->orderBy('suburb');

        return ($tab && ! $state ? (clone $query)->where('state', $tab)->first() : null) ?? $query->first();
    }

    /** A coach's profile, with their lesson calendar to book from. */
    public function coach(Request $request, Coach $coach, Lessons $lessons): View
    {
        $drafts = $this->showsDrafts($request);
        $user = $request->user();
        // Coaches can see their own profile before it's approved, to check how it looks.
        $own = $user && $coach->user_id === $user->id;
        abort_unless($coach->status === 'published' || $drafts || $own, 404);

        $coach->load([
            'venues' => fn ($query) => $query->visible($drafts)->orderBy('name'),
            'availabilities.venue:id,slug,name,suburb,state',
        ]);
        $venueNames = $coach->availabilities->pluck('venue')->filter()->mapWithKeys(fn (Venue $venue) => [$venue->id => $venue->name]);

        // Day => its free times, for the calendar.
        $calendar = collect($lessons->calendar($coach))->map(fn (array $slots) => array_map(fn (array $slot) => [
            'time' => CoachBooking::time($slot['start']),
            'label' => ClubSession::clock($slot['start']),
            'until' => ClubSession::clock($slot['end']),
            'venue' => $venueNames[$slot['venue_id']] ?? null,
        ], $slots));

        $today = CarbonImmutable::now($coach->timezone())->toDateString();
        $picked = collect([old('date'), $request->query('date')])->first(fn ($date) => is_string($date) && $calendar->has($date));

        return view('explore.coach', [
            'coach' => $coach,
            'drafts' => $drafts,
            'own' => $own,
            'calendar' => $calendar,
            'picked' => $picked,
            'pickedTime' => old('time', $request->query('time')),
            'today' => $today,
            'lessonsOffered' => CoachBookingController::lessonsOffered($coach),
            // The signed-in player's lessons still to come with this coach.
            'mine' => $user ? $coach->bookings()->upcoming($today)->where('user_id', $user->id)->with('venue:id,name')->get() : collect(),
        ]);
    }

    public function club(Request $request, Club $club): View
    {
        $drafts = $this->showsDrafts($request);
        abort_unless($drafts || $club->status === 'published', 404);

        $club->load(['venues' => fn ($query) => $query->visible($drafts)->orderByDesc('club_venue.is_primary')->orderBy('name')]);

        // "Book a session" opens the club's next session here, never the club's own booking site.
        $sessions = $club->sessions()->bookable()->with('venue:id,state')->get();
        $next = ClubSession::occurrences($sessions, CarbonImmutable::now($sessions->first()?->timezone() ?? Venue::timezoneFor($club->state)))
            ->firstWhere('past', false);

        return view('explore.club', ['club' => $club, 'drafts' => $drafts, 'next' => $next]);
    }

    public function venue(Request $request, Venue $venue): View
    {
        $drafts = $this->showsDrafts($request);
        abort_unless($drafts || $venue->status === 'published', 404);

        $venue->load(['clubs' => fn ($query) => $query->visible($drafts)->orderByDesc('club_venue.is_primary')->orderBy('name')]);

        // Only sessions of the clubs shown, dated in the venue's time zone.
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
            'states' => Venue::query()->visible($drafts)->whereNotNull('state')
                ->selectRaw('state, count(*) as total')->groupBy('state')->orderByDesc('total')->pluck('total', 'state'),
        ]);
    }

    /** The three closest other venues, nearest first. */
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

    /** Squared distance in "degrees": fine for sorting and needs no trig in SQL. */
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

    /** ?council=Banyule alone is fine: the missing levels above it come from a matching listing. */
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

    /** Old ?state=VIC&area=Echuca links, where area could be a city, council or suburb. */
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

    /** Multi-choice query values, limited to $allowed's keys. */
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
