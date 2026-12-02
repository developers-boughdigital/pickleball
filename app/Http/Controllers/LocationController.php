<?php

namespace App\Http\Controllers;

use App\Models\Club;
use App\Models\ClubSession;
use App\Models\Locality;
use App\Models\Venue;
use App\Support\Area;
use Carbon\CarbonImmutable;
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

    /** Part of the cache key: change it when the page's layout changes, so no old copy is served. */
    private const TEMPLATE = 'concept-2-v5';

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
                'location-page:'.self::TEMPLATE.':'.Venue::directoryVersion().':'.Vite::manifestHash().':'.implode('/', $area->values()),
                now()->addDay(),
                fn () => $this->content($area, false),
            );

        // Sessions say "Today" and "Tomorrow", so they're worked out on every visit, from the
        // session ids the cached copy keeps (one small query), in the state's time zone.
        $now = CarbonImmutable::now(Venue::timezoneFor($area->state));
        $sessions = $page['sessionIds'] === [] ? collect() : ClubSession::query()->whereKey($page['sessionIds'])
            ->with(['club:id,slug,name,booking_url,casual_fee_cents','venue:id,slug,name,suburb,indoor_outdoor'])
            ->get();

        return view('play.location', [
            ...$page,
            'area' => $area,
            'place' => $area->name(),
            'drafts' => $drafts,
            'canPreview' => (bool) $request->user()?->canAny(['clubs.view', 'venues.view']),
            'sessions' => $sessions,
            'upcoming' => ClubSession::occurrences($sessions, $now),
            'now' => $now,
        ]);
    }

    /**
     * The page's content as HTML, with the title, description and structured data
     * that go with it, ready to cache. Sessions are kept as ids (see page()).
     *
     * @return array{content: string, title: string, description: string, schema: array, thin: bool, sessionIds: list<string>}
     */
    private function content(Area $area, bool $drafts): array
    {
        $data = $this->pageData($area, $drafts);
        $place = $data['place'];
        $stats = $data['stats'];
        $faq = $this->faq($area, $data);
        $plural = fn (int $count, string $word) => number_format($count).' '.str($word)->plural($count);

        // Structured data (brief: CollectionPage, BreadcrumbList, ItemList, FAQPage), from what the page shows:
        // the venues in the table, or on Australia and state pages the areas to choose from.
        $list = $data['showTable']
            ? Schema::itemList("Pickleball venues in {$place}", $data['venues']->map(fn (Venue $venue) => ['name' => $venue->name, 'url' => route('explore.venue', $venue)]))
            : Schema::itemList($data['rankTitle'], $data['ranking']->map(fn (object $row) => ['name' => 'Pickleball in '.$row->area->name(), 'url' => $row->area->url()]));

        return [
            'content' => view('play.partials.location-content', [...$data, 'faq' => $faq, 'drafts' => $drafts])->render(),
            'title' => 'Pickleball in '.$place,
            'description' => 'Pickleball in '.$place.': '.$plural($stats['venues'], 'venue').' and '.$plural($stats['clubs'], 'club').', with courts, sessions, fees and coaches.',
            'schema' => [$list, Schema::faq($faq)],
            'thin' => $data['thin'],
            'sessionIds' => $data['sessionIds'],
        ];
    }

    /**
     * The short answer under "{place} at a glance" (TDC036), the first text after
     * the heading for search and AI answers. Every number comes from the page.
     */
    private function answer(Area $area, array $data): string
    {
        $stats = $data['stats'];
        $split = $data['split'];
        $place = $data['place'];
        $plural = fn (int $count, string $word) => number_format($count).' '.str($word)->plural($count);
        $listOf = fn (array $items) => collect($items)->join(', ', ' and ');

        $lead = match (true) {
            ! $stats['venues'] && ! $stats['clubs'] => "No pickleball venues or clubs are listed in {$place} yet.",
            $area->level() === 'australia' => "The Dink Circle lists {$plural($stats['venues'], 'pickleball venue')} and {$plural($stats['clubs'], 'club')} across Australia.",
            (bool) $data['radius'] => "There ".($stats['venues'] === 1 ? 'is' : 'are')." {$plural($stats['venues'], 'pickleball venue')} within {$data['radius']} km of {$place}, and {$plural($stats['clubs'], 'club')} play at them.",
            default => "{$place} has {$plural($stats['venues'], 'pickleball venue')} and {$plural($stats['clubs'], 'club')}.",
        };

        $kinds = array_filter([
            $split['indoor'] ? "{$split['indoor']} ".($split['indoor'] === 1 ? 'is' : 'are').' indoor' : null,
            $split['outdoor'] ? "{$split['outdoor']} ".($split['outdoor'] === 1 ? 'is' : 'are').' outdoor' : null,
            $split['both'] ? "{$split['both']} ".($split['both'] === 1 ? 'has' : 'have').' both' : null,
        ]);
        $sentences = [$lead, $kinds && $stats['venues'] > 1 ? ucfirst($listOf($kinds)).'.' : null];

        // Australia and states: where most of them are.
        $top = $data['ranking']->take(3)->values();
        if (in_array($area->level(), ['australia', 'state']) && $top->count() > 1) {
            $rest = $top->slice(1)->map(fn (object $row) => $row->area->name().' with '.$row->venues)->all();
            $sentences[] = $top[0]->area->name()." has the most venues with {$top[0]->venues}, then ".$listOf($rest).'.';
        }

        // Councils and suburbs: the closest one.
        $first = $data['venues']->first();
        if ($data['showDistance'] && $first?->distanceKm() !== null) {
            $sentences[] = "The closest is {$first->name}".($first->suburb ? " in {$first->suburb}" : '').', '.$this->km($first->distance).' away.';
        }

        if ($data['thin'] && $data['nearest']->isNotEmpty() && $data['nearest']->first()->distanceKm() !== null) {
            $near = $data['nearest']->take(2)->pluck('suburb')->filter()->unique()->values()->all();
            $sentences[] = 'The next nearest venues are '.$this->km($data['nearest']->first()->distance).' away'.($near ? ', in '.$listOf($near) : '').'.';
        }

        $fees = $stats['fees'];
        if ($fees?->low !== null) {
            $dollars = fn (int $cents) => '$'.number_format($cents / 100, $cents % 100 ? 2 : 0);
            $sentences[] = $fees->low === $fees->high
                ? "Casual club sessions cost {$dollars($fees->low)}."
                : "Casual club sessions cost {$dollars($fees->low)} to {$dollars($fees->high)}.";
        }

        return implode(' ', array_filter($sentences));
    }

    /** The line under the H1 (hero), one per kind of page as in the design. */
    private function intro(Area $area, array $data): string
    {
        $place = $data['place'];
        $venues = $data['stats']['venues'];
        $clubs = $data['stats']['clubs'];
        $week = $data['sessionIds'] ? ', and what’s on this week' : '';
        $places = fn (int $count) => $count === 1 ? 'One place' : number_format($count).' places';

        return match (true) {
            $area->level() === 'australia' => 'Every place to play in every state and territory, from council courts to leisure centres, with the clubs that run sessions there.',
            $area->level() === 'state' => "Courts, clubs and sessions across {$place}, from city leisure centres to regional stadiums.",
            $venues === 0 => "We don’t list a place to play in {$place} yet. Here are the nearest venues further afield.",
            $data['thin'] => "{$places($venues)} to play in {$place}".($clubs ? ', '.($clubs === 1 ? 'the club that plays there' : 'the clubs that play there') : '').', and the nearest venues further afield.',
            (bool) $data['radius'] => "Courts within {$data['radius']} km of {$place}, the clubs that play there{$week}.",
            default => "{$places($venues)} to play in {$place}, the clubs that run sessions there{$week}.",
        };
    }

    /** "1.9 km", "12 km" from a squared-degrees distance (see distanceSql()). */
    private function km(float $distance): string
    {
        $km = sqrt($distance) * 111.32;

        return ($km < 10 ? rtrim(rtrim(number_format($km, 1), '0'), '.') : number_format($km)).' km';
    }

    /**
     * The common questions, answered from the numbers on the page; a question
     * the data can't answer isn't asked.
     *
     * @return list<array{0: string, 1: string}>
     */
    private function faq(Area $area, array $data): array
    {
        $place = $data['place'];
        $stats = $data['stats'];
        $biggest = $data['biggest'];
        $dollars = fn (int $cents) => '$'.number_format($cents / 100, $cents % 100 ? 2 : 0);
        $plural = fn (int $count, string $word) => number_format($count).' '.str($word)->plural($count);
        $listOf = fn (array $items) => collect($items)->join(', ', ' and ');

        // "Where can I play?": the areas with the most venues, or the venues themselves.
        $where = match (true) {
            $stats['venues'] === 0 => null,
            in_array($area->level(), ['australia', 'state']) && $data['ranking']->isNotEmpty() => "There are {$plural($stats['venues'], 'pickleball venue')} in {$place}. "
                .$listOf($data['ranking']->take(4)->map(fn (object $row) => $row->area->name().' has '.$row->venues)->all()).'.',
            default => ($data['radius'] ? "There ".($stats['venues'] === 1 ? 'is' : 'are')." {$plural($stats['venues'], 'venue')} within {$data['radius']} km of {$place}." : "{$place} has {$plural($stats['venues'], 'venue')}.")
                .' '.match (true) {
                    $data['venues']->count() === 1 => 'It’s ',
                    $data['showDistance'] => 'The closest are ',
                    default => 'They include ',
                }
                .$listOf($data['venues']->take(3)->map(fn (Venue $venue) => $venue->name.($venue->suburb ? " in {$venue->suburb}" : '')
                    .($data['showDistance'] && $venue->distanceKm() !== null ? ' ('.$this->km($venue->distance).')' : ''))->all()).'.',
        };

        return array_values(array_filter([
            $where ? ["Where can I play pickleball in {$place}?", $where] : null,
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

        $level = $area->level();
        $venueCount = $venues()->count();
        $showDistance = $centre && in_array($level, ['council', 'suburb']);
        $thin = $level !== 'australia' && $venueCount < self::THIN_AREA;

        // Courts by type (TDC058): each venue counted once, so the bars add up to 100%.
        $types = $venues()->toBase()->groupBy('indoor_outdoor')->selectRaw('indoor_outdoor, count(*) as total')->pluck('total', 'indoor_outdoor');
        $split = ['indoor' => (int) ($types['indoor'] ?? 0), 'outdoor' => (int) ($types['outdoor'] ?? 0), 'both' => (int) ($types['both'] ?? 0)];
        $split['unknown'] = max(0, $venueCount - array_sum($split));

        // The ranked list (TDC059): the level below, or on a suburb page the suburbs around it.
        $children = $this->children($area, $drafts);
        $nearby = $this->nearby($area, $centre, $drafts);
        $ranking = $level === 'suburb' ? $nearby->sortByDesc('venues')->values() : $children;

        // Area path (TDC063): Australia down to here, with the venues at each step.
        $path = collect($area->trail())->map(fn (Area $step) => (object) [
            'area' => $step,
            'venues' => $step == $area ? $venueCount : $step->scope(Venue::query()->visible($drafts))->count(),
        ]);

        $data = [
            'area' => $area,
            'place' => $area->name(),
            'centre' => $centre,
            'radius' => $nearbyVenueIds->isNotEmpty() ? self::SUBURB_RADIUS_KM : null,
            'thin' => $thin,
            'split' => $split,
            'path' => $path,
            'ranking' => $ranking,
            'rankTitle' => match ($level) {
                'australia' => 'Choose a state or territory',
                'state' => 'Choose a city or region',
                'city' => 'Browse by council area',
                'council' => 'Suburbs in '.$area->name(),
                default => 'Nearby suburbs',
            },
            // Australia and states choose an area first; the venue table starts at cities.
            'showTable' => ! in_array($level, ['australia', 'state']),
            'checked' => $venues()->max('checked_at'),
            'sessionIds' => in_array($level, ['australia', 'state']) ? [] : ClubSession::query()->active()
                ->whereIn('venue_id', $venues()->select('venues.id'))
                ->whereHas('club', fn (Builder $query) => $query->visible($drafts))
                ->limit(200)->pluck('id')->all(),
            // Step 1 of "New to pickleball? Start here": a club here that welcomes first-timers.
            'starter' => $clubs()->where(fn (Builder $query) => $query->where('come_and_try', true)->orWhere('beginners_welcome', true))
                ->with($visibleVenues)->orderByDesc('come_and_try')->orderByDesc('profile_tier')->orderBy('name')->first(),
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
            // The map's small dots: every venue here (Australia and states show area circles instead).
            'pins' => in_array($level, ['australia', 'state']) ? collect() : $venues()->whereNotNull('latitude')->whereNotNull('longitude')
                ->get(['id', 'slug', 'name', 'suburb', 'latitude', 'longitude', 'indoor_outdoor']),
            'nearby' => $nearby,
            'venues' => $this->withDistance($venues(), $showDistance ? $centre : null)
                ->when(! $showDistance, fn (Builder $query) => $query->orderByRaw('court_count desc nulls last'))
                ->orderBy('name')->limit(8)->get(),
            'biggest' => $venues()->whereNotNull('court_count')->orderByDesc('court_count')->limit(3)->get(['name', 'suburb']),
            'clubs' => $clubs()->withCount(['venues' => fn (Builder $query) => $query->visible($drafts)])->with($visibleVenues)
                ->orderByDesc('profile_tier')->orderBy('name')->limit(6)->get(),
            // Thin area: the nearest venues outside it, so the page is still useful.
            'nearest' => $thin && $centre
                ? $this->withDistance(Venue::query()->visible($drafts)->whereNotIn('venues.id', $venues()->select('venues.id')), $centre)->whereNotNull('latitude')->limit(5)->get()
                : collect(),
            'showDistance' => $showDistance,
        ];

        return [...$data, 'answer' => $this->answer($area, $data), 'intro' => $this->intro($area, $data)];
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

        // Venues with their middle point, for the circles on the Australia and state maps.
        $venues = $area->scope(Venue::query()->visible($drafts))->whereNotNull($level)->groupBy($level)
            ->selectRaw("{$level} as name, count(*) as total, avg(latitude) as lat, avg(longitude) as lng")
            ->toBase()->get()->keyBy('name');
        $clubs = $area->scope(Club::query()->visible($drafts))->whereNotNull($level)
            ->groupBy($level)->selectRaw("{$level} as name, count(*) as total")->pluck('total', 'name');

        return $venues->keys()->merge($clubs->keys())->unique()
            ->map(fn (string $name) => (object) [
                'area' => $area->with($level, $name),
                'venues' => (int) ($venues[$name]->total ?? 0),
                'clubs' => (int) ($clubs[$name] ?? 0),
                'lat' => isset($venues[$name]->lat) ? (float) $venues[$name]->lat : null,
                'lng' => isset($venues[$name]->lng) ? (float) $venues[$name]->lng : null,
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
