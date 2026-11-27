<?php

namespace App\Http\Controllers;

use App\Models\Club;
use App\Models\Locality;
use App\Models\Venue;
use App\Support\Area;
use App\Support\SampleCoaches;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use App\Support\Seo\Schema;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Vite;
use Illuminate\View\View;

/**
 * Location pages, the main way in from Google: /play/, /play/{state}/,
 * /play/{state}/{city}/, /play/{state}/{city}/{council}/ and
 * /play/{state}/{city}/{council}/{suburb}/ (brief: "Location page, the most
 * important template"). Only published listings show; admins can add ?drafts=1.
 */
class LocationController extends Controller
{
    /** A suburb page also lists venues this close to the suburb's centre. */
    private const SUBURB_RADIUS_KM = 5;

    /** Under this many venues an area is "thin" and the page offers the nearest ones. */
    private const THIN_AREA = 3;

    public function hub(Request $request): View
    {
        return $this->page($request, Area::australia());
    }

    /**
     * The "Find a game near you" box. A state, city, council, suburb or postcode
     * goes to its location page; anything else (a club name) searches the lists.
     */
    public function find(Request $request): RedirectResponse
    {
        $keep = $request->boolean('drafts') ? ['drafts' => 1] : [];

        if ($request->filled('lat')) {
            return redirect()->route('explore.clubs', $request->only('lat', 'lng', 'drafts'));
        }

        $text = $request->string('q')->squish()->limit(100, '')->value();
        $area = $text === '' ? Area::australia() : $this->placeNamed($text);

        return $area
            ? redirect()->to($area->url($keep))
            : redirect()->route('explore.clubs', ['q' => $text, ...$keep]);
    }

    private function placeNamed(string $text): ?Area
    {
        // "Greensborough VIC" or "Banyule, Vic": a state on the end narrows it down.
        $state = null;
        if (preg_match('/^(.+?)[\s,]+([a-z]{2,3})$/i', $text, $parts) && in_array(strtoupper($parts[2]), Venue::STATES)) {
            [$text, $state] = [trim($parts[1], ' ,'), strtoupper($parts[2])];
        }

        $code = strtoupper($text);
        $named = array_search(mb_strtolower($text), array_map('mb_strtolower', Venue::STATE_NAMES));
        if (! $state && (in_array($code, Venue::STATES) || $named)) {
            return Area::make($named ?: $code);
        }

        if (preg_match('/^\d{4}$/', $text)) {
            $place = Locality::query()->where('postcode', $text)->whereNotNull('city')->orderBy('suburb')->first();

            return $place ? Area::make($place->state, $place->city, $place->council, $place->suburb) : null;
        }

        // Biggest first, so "Melbourne" is the city rather than the suburb.
        $name = mb_strtolower($text);
        foreach (['city', 'council', 'suburb'] as $level) {
            foreach ([Venue::class, Club::class, Locality::class] as $model) {
                $match = $model::query()->whereRaw("lower({$level}) = ?", [$name])->whereNotNull('city')
                    ->when($state, fn (Builder $query) => $query->where('state', $state))
                    ->first(['state', 'city', 'council', 'suburb']);
                if ($match && ($level === 'city' || $match->council)) {
                    return Area::make($match->state, $match->city, $level === 'city' ? null : $match->council, $level === 'suburb' ? $match->suburb : null);
                }
            }
        }

        return null;
    }

    public function show(Request $request, string $state, ?string $city = null, ?string $council = null, ?string $suburb = null): View
    {
        $area = Area::fromSlugs($state, $city, $council, $suburb);
        abort_unless($area, 404);

        return $this->page($request, $area);
    }

    private function page(Request $request, Area $area): View
    {
        $drafts = $request->boolean('drafts') && $request->user()?->canAny(['clubs.view', 'venues.view']);

        // Every visitor sees the same content until a venue or club changes, so the ~30 queries
        // and the rendering behind it run once per change, not once per visit. The directory
        // version moves on any save or delete, which retires the old copy straight away.
        // Kept as HTML and plain arrays: the cache won't store objects (config/cache.php).
        // The key has the build too, so a deploy doesn't serve links to old scripts. Admin previews aren't cached.
        $page = $drafts
            ? $this->content($area, true)
            : Cache::remember(
                'location-page:'.Venue::directoryVersion().':'.Vite::manifestHash().':'.implode('/', $area->values()),
                now()->addDay(),
                fn () => $this->content($area, false),
            );

        return view('play.location', [
            ...$page,
            'area' => $area,
            'place' => $area->name(),
            'drafts' => $drafts,
            'canPreview' => (bool) $request->user()?->canAny(['clubs.view', 'venues.view']),
        ]);
    }

    /**
     * The page's content as HTML, with the title, description and structured data
     * that go with it, ready to cache.
     *
     * @return array{content: string, title: string, description: string, schema: array, thin: bool}
     */
    private function content(Area $area, bool $drafts): array
    {
        $data = $this->pageData($area, $drafts);
        $place = $data['place'];
        $stats = $data['stats'];
        $faq = $this->faq($place, $stats, $data['biggest']);
        $plural = fn (int $count, string $word) => number_format($count).' '.str($word)->plural($count);

        return [
            'content' => view('play.partials.location-content', [...$data, 'faq' => $faq, 'drafts' => $drafts])->render(),
            'title' => 'Pickleball in '.$place,
            'description' => 'Pickleball in '.$place.': '.$plural($stats['venues'], 'venue').' and '.$plural($stats['clubs'], 'club').', with courts, sessions, fees and coaches.',
            // Structured data (brief: BreadcrumbList, ItemList of venues, FAQPage), from what the page shows.
            'schema' => [
                Schema::itemList("Pickleball venues in {$place}", $data['venues']->map(fn (Venue $venue) => ['name' => $venue->name, 'url' => route('explore.venue', $venue)])),
                Schema::faq($faq),
            ],
            'thin' => $area->level() !== 'australia' && $stats['venues'] < self::THIN_AREA,
        ];
    }

    /**
     * The common questions, answered from the numbers on the page; a question
     * the data can't answer isn't asked.
     *
     * @return list<array{0: string, 1: string}>
     */
    private function faq(string $place, array $stats, Collection $biggest): array
    {
        $dollars = fn (int $cents) => '$'.number_format($cents / 100, $cents % 100 ? 2 : 0);
        $plural = fn (int $count, string $word) => number_format($count).' '.str($word)->plural($count);

        return array_values(array_filter([
            $stats['indoor'] ? [
                "Where can I play pickleball indoors in {$place}?",
                "{$stats['indoor']} of {$place}’s {$plural($stats['venues'], 'venue')} have indoor courts."
                    .($biggest->isNotEmpty() ? ' The largest include '.$biggest->map(fn ($venue) => $venue->name.($venue->suburb ? " in {$venue->suburb}" : ''))->join(', ', ' and ').'.' : ''),
            ] : null,
            $stats['fees']?->low !== null ? [
                'How much does a session cost?',
                $stats['fees']->low === $stats['fees']->high
                    ? "Casual club sessions listed here cost {$dollars($stats['fees']->low)}."
                    : "Casual club sessions listed here cost {$dollars($stats['fees']->low)} to {$dollars($stats['fees']->high)}. Many clubs also offer a yearly membership.",
            ] : null,
            $stats['outdoor'] ? [
                'Are there outdoor courts?',
                "{$plural($stats['outdoor'], 'venue')} ".($stats['outdoor'] === 1 ? 'has' : 'have').' outdoor courts'
                    .($stats['free'] ? ", and {$stats['free']} ".($stats['free'] === 1 ? 'is' : 'are').' free to use.' : '.'),
            ] : null,
            [
                'Do I need my own paddle?',
                'No. Most come and try and beginner sessions lend paddles and balls.'
                    .($stats['equipment'] ? " {$plural($stats['equipment'], 'club')} here ".($stats['equipment'] === 1 ? 'says' : 'say').' they provide equipment.' : ''),
            ],
            [
                'How do I know which level to play?',
                'Clubs list their sessions by level, from New to Open. If you are unsure, start with a beginner or come and try session and ask the club where you fit.',
            ],
        ]));
    }

    /** Everything on a location page that comes from the directory. */
    private function pageData(Area $area, bool $drafts): array
    {
        $centre = $area->centre();
        $nearbyVenueIds = $area->level() === 'suburb' && $centre ? $this->venueIdsNear($centre, self::SUBURB_RADIUS_KM, $drafts) : collect();

        // A suburb page takes in venues within 5km, and the clubs that play at them.
        $venues = fn () => Venue::query()->visible($drafts)->where(fn (Builder $query) => $area->scope($query)
            ->when($nearbyVenueIds->isNotEmpty(), fn (Builder $query) => $query->orWhereIn('venues.id', $nearbyVenueIds)));
        $clubs = fn () => Club::query()->visible($drafts)->where(fn (Builder $query) => $area->scope($query)
            ->when($nearbyVenueIds->isNotEmpty(), fn (Builder $query) => $query->orWhereHas('venues', fn (Builder $query) => $query->whereIn('venues.id', $nearbyVenueIds))));
        $visibleVenues = ['venues' => fn ($query) => $query->visible($drafts)->orderByDesc('club_venue.is_primary')];

        $venueCount = $venues()->count();
        $showDistance = $centre && in_array($area->level(), ['council', 'suburb']);

        return [
            'area' => $area,
            'place' => $area->name(),
            'centre' => $centre,
            'radius' => $nearbyVenueIds->isNotEmpty() ? self::SUBURB_RADIUS_KM : null,
            'stats' => [
                'venues' => $venueCount,
                'clubs' => $clubs()->count(),
                'indoor' => $venues()->whereIn('indoor_outdoor', ['indoor', 'both'])->count(),
                'outdoor' => $venues()->whereIn('indoor_outdoor', ['outdoor', 'both'])->count(),
                'free' => $venues()->where('free_to_use', true)->count(),
                'beginners' => $clubs()->where('beginners_welcome', true)->count(),
                'equipment' => $clubs()->where('equipment_provided', true)->count(),
                'withSessions' => $clubs()->whereNotNull('session_times_text')->count(),
                'fees' => $clubs()->whereNotNull('casual_fee_cents')->selectRaw('min(casual_fee_cents) as low, max(casual_fee_cents) as high')->toBase()->first(),
            ],
            'pins' => $venues()->whereNotNull('latitude')->whereNotNull('longitude')
                ->withExists(['clubs' => fn (Builder $query) => $query->visible($drafts)])
                ->get(['id', 'slug', 'name', 'suburb', 'latitude', 'longitude']),
            'children' => $children = $this->children($area, $drafts),
            'tabs' => $this->tabs($area, $children, $drafts),
            'nearby' => $this->nearby($area, $centre, $drafts),
            'sessions' => $clubs()->whereNotNull('session_times_text')->with($visibleVenues)
                ->orderByDesc('beginners_welcome')->orderBy('name')->limit(4)->get(),
            'venues' => $this->withDistance($venues(), $showDistance ? $centre : null)
                ->withCount(['clubs' => fn (Builder $query) => $query->visible($drafts)])
                ->when(! $showDistance, fn (Builder $query) => $query->orderByRaw('court_count desc nulls last'))
                ->orderBy('name')->limit(10)->get(),
            'biggest' => $venues()->whereNotNull('court_count')->orderByDesc('court_count')->limit(3)->get(['name', 'suburb']),
            'clubs' => $clubs()->withCount(['venues' => fn (Builder $query) => $query->visible($drafts)])->with($visibleVenues)
                ->orderByDesc('profile_tier')->orderBy('name')->limit(6)->get(),
            // Thin area: the nearest venues outside it, so the page is still useful.
            'nearest' => $venueCount < self::THIN_AREA && $centre
                ? $this->withDistance(Venue::query()->visible($drafts)->whereNotIn('venues.id', $venues()->select('venues.id')), $centre)->whereNotNull('latitude')->limit(5)->get()
                : collect(),
            'coaches' => SampleCoaches::all()->take(3),
            'showDistance' => $showDistance,
        ];
    }

    /**
     * The "Browse by" tabs: a row for each level from Australia down to here, each
     * with the places beside the one chosen, then a row for the level below.
     * On /play/vic/melbourne: states (Victoria chosen), then councils in Melbourne
     * (none chosen yet), with the cities of Victoria in between.
     *
     * @return list<array{parent: Area, level: string, options: Collection, active: ?Area}>
     */
    private function tabs(Area $area, Collection $children, bool $drafts): array
    {
        $trail = $area->trail();

        return collect($trail)
            ->filter(fn (Area $step) => $step->childLevel() !== null)
            ->map(fn (Area $step, int $i) => [
                'parent' => $step,
                'level' => $step->childLevel(),
                'options' => $step === $area ? $children : $this->children($step, $drafts),
                'active' => $trail[$i + 1] ?? null,
            ])
            ->filter(fn (array $row) => $row['options']->isNotEmpty() || $row['active'])
            ->values()
            ->all();
    }

    /**
     * The next level down with what's listed in each: cities in a state, councils
     * in a city, suburbs in a council. States across Australia.
     *
     * @return Collection<int, object{area: Area, venues: int, clubs: int}>
     */
    private function children(Area $area, bool $drafts): Collection
    {
        $level = $area->childLevel();
        if (! $level) {
            return collect();
        }

        $count = fn (string $model) => $area->scope($model::query()->visible($drafts))->whereNotNull($level)
            ->groupBy($level)->selectRaw("{$level} as name, count(*) as total")->pluck('total', 'name');
        $venues = $count(Venue::class);
        $clubs = $count(Club::class);

        return $venues->keys()->merge($clubs->keys())->unique()
            ->map(fn (string $name) => (object) [
                'area' => $area->with($level, $name),
                'venues' => (int) ($venues[$name] ?? 0),
                'clubs' => (int) ($clubs[$name] ?? 0),
            ])
            ->sortByDesc(fn (object $row) => [$row->venues, $row->clubs])
            ->values();
    }

    /**
     * Places beside this one (same parent), nearest first when we know where this
     * area is. A state lists the other states.
     *
     * @return Collection<int, object{area: Area, venues: int}>
     */
    private function nearby(Area $area, ?array $centre, bool $drafts): Collection
    {
        $parent = $area->parent();
        $level = $area->level();
        if (! $parent) {
            return collect();
        }

        $rows = $parent->scope(Venue::query()->visible($drafts))->whereNotNull($level)
            ->whereRaw("lower({$level}) <> ?", [mb_strtolower($area->{$level})])
            ->groupBy($level)
            ->selectRaw("{$level} as name, count(*) as total, avg(latitude) as lat, avg(longitude) as lng")
            ->toBase()->get();

        return $rows
            ->map(fn (object $row) => (object) [
                'area' => $parent->with($level, $row->name),
                'venues' => (int) $row->total,
                'distance' => $centre && $row->lat !== null
                    ? ($row->lat - $centre['lat']) ** 2 + (($row->lng - $centre['lng']) * cos(deg2rad($centre['lat']))) ** 2
                    : INF,
            ])
            ->sortBy(fn (object $row) => [$row->distance, -$row->venues])
            ->take(8)
            ->values();
    }

    /** @return Collection<int, string> */
    private function venueIdsNear(array $centre, int $km, bool $drafts): Collection
    {
        // Written into the SQL as a number: SQLite compares a bound value as text.
        $squared = sprintf('%.10F', ($km / 111.32) ** 2);

        return Venue::query()->visible($drafts)->whereNotNull('latitude')
            ->whereRaw($this->distanceSql($centre).' <= '.$squared)
            ->pluck('id');
    }

    /** Orders by distance from a point and adds a `distance` the views turn into km. */
    private function withDistance(Builder $query, ?array $centre): Builder
    {
        if (! $centre) {
            return $query;
        }

        return $query->select('venues.*')
            ->selectRaw('coalesce('.$this->distanceSql($centre).', '.Venue::UNKNOWN_DISTANCE.') as distance')
            ->orderBy('distance');
    }

    /** Squared distance in "degrees", as on the lists: arithmetic only, so it runs on any database. */
    private function distanceSql(array $centre): string
    {
        $lat = (float) $centre['lat'];
        $lng = (float) $centre['lng'];
        $scale = cos(deg2rad($lat));

        return "((latitude - {$lat}) * (latitude - {$lat}) + (longitude - {$lng}) * {$scale} * (longitude - {$lng}) * {$scale})";
    }
}
