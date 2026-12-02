{{--
    The part of a location page that is the same for every visitor, laid out as
    files/new_feedback/LocationPages.dc.html (Concept 2 v5, one template for PUB-05 to PUB-10).
    Rendered once and cached as HTML until the directory changes (LocationController::content()).
    The markers below are where play/location.blade.php puts the parts made for each visit:
    the admin preview bar, the sessions (they say "Today") and the "tell us about a court" form.
    A section with nothing to show is left out.
--}}
@php
    use App\Models\Club;
    use App\Models\Venue;

    $keep = $drafts ? ['drafts' => 1] : [];
    $here = $area->query();
    $level = $area->level();
    $big = in_array($level, ['australia', 'state']);
    $parent = $area->parent();
    $km = fn (?float $distance) => $distance === null ? null : (($k = sqrt($distance) * 111.32) < 10 ? rtrim(rtrim(number_format($k, 1), '0'), '.') : number_format($k)).' km';
    $dollars = fn (int $cents) => '$'.number_format($cents / 100, $cents % 100 ? 2 : 0);
    $plural = fn (int $count, string $word) => number_format($count).' '.str($word)->plural($count);
    $percent = fn (int $count) => $stats['venues'] ? rtrim(rtrim(number_format($count * 100 / $stats['venues'], 1), '0'), '.') : 0;

    // Indoor or outdoor, as a pill: blue, green, yellow, grey (TDC027).
    $setting = [
        'indoor' => ['Indoor', 'bg-court-soft text-court-deep'],
        'outdoor' => ['Outdoor', 'bg-gum-soft text-gum-text'],
        'both' => ['Indoor and outdoor', 'bg-ball-soft text-navy'],
    ];
    $settingOf = fn (?string $kind) => $setting[$kind] ?? ['Not confirmed', 'bg-[#e4e9f0] text-muted'];

    // The map (resources/js/area-map.js). Numbers match the venue table; on a thin page the
    // nearest venues carry on the numbering. Australia and states get a circle per area.
    $numbered = ($showTable ? $venues : collect())->values()->map(fn (Venue $venue, int $i) => [$venue, $i + 1, $thin])
        ->concat($nearest->values()->map(fn (Venue $venue, int $i) => [$venue, $venues->count() + $i + 1, false]));
    $numberedIds = $numbered->map(fn ($row) => $row[0]->id)->all();
    $mapConfig = [
        'pins' => $numbered->filter(fn ($row) => $row[0]->latitude !== null)->map(fn ($row) => [
            'lat' => (float) $row[0]->latitude, 'lng' => (float) $row[0]->longitude, 'no' => $row[1], 'here' => $row[2],
            'name' => $row[0]->name, 'suburb' => $row[0]->suburb, 'url' => route('explore.venue', [$row[0], ...$keep]),
        ])->values(),
        'dots' => $pins->reject(fn (Venue $venue) => in_array($venue->id, $numberedIds))->map(fn (Venue $venue) => [
            'lat' => (float) $venue->latitude, 'lng' => (float) $venue->longitude, 'io' => $venue->indoor_outdoor,
            'name' => $venue->name, 'suburb' => $venue->suburb, 'url' => route('explore.venue', [$venue, ...$keep]),
        ])->values(),
        'areas' => $big ? $ranking->filter(fn ($row) => $row->lat !== null && $row->venues > 0)->map(fn ($row) => [
            'lat' => $row->lat, 'lng' => $row->lng, 'venues' => $row->venues, 'url' => $row->area->url($keep),
            'name' => 'Pickleball in '.$row->area->name(), 'label' => $level === 'australia' ? $row->area->state : (string) $row->venues,
        ])->values() : [],
        'ring' => $radius && $centre ? ['lat' => $centre['lat'], 'lng' => $centre['lng'], 'km' => $radius] : null,
    ];
    $mapLabel = match (true) {
        $level === 'australia' => 'Australia · venues by state',
        $level === 'state' => $place.' · venues by city',
        $thin && $nearest->isNotEmpty() => $place.' and the nearest '.$nearest->count(),
        (bool) $radius => $place.' · '.$radius.' km',
        $level === 'council' => $place.' council area',
        default => $place,
    };
    $mapKey = match (true) {
        $big => 'Circle size = number of venues',
        count($mapConfig['dots']) > 0 && count($mapConfig['pins']) > 0 => 'Numbers match the list · dots = all '.$pins->count(),
        count($mapConfig['pins']) > 0 => 'Numbers match the list',
        default => $plural($pins->count(), 'venue'),
    };
    $mapEmpty = ! count($mapConfig['pins']) && ! count($mapConfig['dots']) && ! count($mapConfig['areas']);

    // "New to pickleball?" step 1: a club here that welcomes first-timers, from the city down.
    $starterVenue = $starter?->venues->first();
    $startLine = $starter && ! $big
        ? $starter->name.' '.($starter->come_and_try ? 'runs come and try sessions' : 'welcomes beginners')
            .($starterVenue ? ' at '.$starterVenue->name.($starterVenue->suburb ? ' in '.$starterVenue->suburb : '') : '').'.'
            .($starter->casual_fee_cents !== null ? ' Casual sessions are '.$dollars($starter->casual_fee_cents).'.' : '')
        : 'Most clubs welcome first-timers and lend paddles and balls. Search your suburb to find the nearest beginner session.';
    $guide = \App\Models\Article::anyLive() ? route('university') : route('soon', 'guides');

    $chips = $level === 'australia' ? $ranking : $nearby;
    $mostInRanking = max(1, $ranking->max('venues') ?? 1);
@endphp

    {{-- 2A Hero: breadcrumb, H1, intro, search (the one yellow button), and the area path --}}
    <section class="site-wrap my-4 sm:my-6">
        <div class="grid items-center gap-5 rounded-xl bg-court px-4 py-5 text-white sm:p-6 lg:grid-cols-[minmax(0,7fr)_minmax(0,5fr)] lg:gap-8">
            <div class="flex min-w-0 flex-col gap-3.5">
                <nav aria-label="Breadcrumb" class="flex flex-wrap gap-1.5 text-[#c9d8f4]">
                    <a href="{{ route('home') }}" class="text-white hover:text-white">Home</a><span aria-hidden="true">›</span>
                    @foreach ($area->trail() as $step)
                        @if ($loop->last)
                            <span aria-current="page">{{ $step->level() === 'australia' ? 'Play' : $step->name() }}</span>
                        @else
                            <a href="{{ $step->url($keep) }}" data-prefetch class="text-white hover:text-white">{{ $step->level() === 'australia' ? 'Play' : $step->name() }}</a><span aria-hidden="true">›</span>
                        @endif
                    @endforeach
                </nav>

                <h1 class="font-display text-4xl leading-[42px] font-bold text-balance text-white sm:text-[52px] sm:leading-[56px]">{{ $level === 'australia' ? 'Where to play pickleball in Australia' : 'Pickleball in '.$place }}</h1>
                <p class="text-lg leading-7 text-court-soft sm:text-xl sm:leading-[30px]">{{ $intro }}</p>

                {{-- TDC005 Search bar --}}
                <div x-data="nearMe" class="flex flex-col gap-2">
                    <form method="GET" action="{{ route('play.find') }}" role="search" class="flex flex-col gap-2 rounded-[20px] bg-white p-2 shadow-[0_12px_32px_rgb(15_27_45/0.14)] sm:flex-row">
                        @if ($drafts) <input type="hidden" name="drafts" value="1"> @endif
                        <input type="hidden" name="lat" x-ref="lat" disabled>
                        <input type="hidden" name="lng" x-ref="lng" disabled>
                        <label for="q" class="sr-only">Suburb or postcode</label>
                        <span class="relative flex min-w-0 flex-1">
                            <x-icon name="search" class="pointer-events-none absolute top-4 left-3.5 size-6 text-muted" />
                            <input id="q" name="q" type="search" placeholder="Suburb or postcode" autocomplete="off"
                                class="min-h-14 w-full rounded-xl border-2 border-line-strong bg-white pr-3.5 pl-12 text-lg text-navy placeholder:text-muted focus:border-court focus:outline-none">
                        </span>
                        <button type="button" class="site-btn-outline min-h-14 max-sm:order-3" @click="locate()" :disabled="locating">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" class="size-5" aria-hidden="true"><circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3"/></svg>
                            <span x-text="locating ? 'Finding you…' : 'Use my location'">Use my location</span>
                        </button>
                        <button class="site-btn-ball min-h-14 px-7 text-lg max-sm:order-2">Search</button>
                    </form>
                    <p x-show="problem" x-text="problem" x-cloak class="rounded-lg bg-white px-3 py-2 font-bold text-[#b42318]"></p>
                </div>
            </div>

            {{-- TDC063 Area path: Australia down to here, venues at each step, each a link up --}}
            <nav aria-label="Area path" class="flex flex-col rounded-xl bg-court-deep p-4">
                @foreach ($path as $step)
                    @php($last = $loop->last)
                    <div class="grid min-h-11 grid-cols-[28px_minmax(0,1fr)_auto] items-center gap-3">
                        <span class="relative self-stretch" aria-hidden="true">
                            <span @class([
                                'absolute left-1/2 w-[3px] -translate-x-1/2 bg-line-strong',
                                'top-1/2' => $loop->first, 'top-0' => ! $loop->first,
                                'bottom-1/2' => $last && $ranking->isEmpty(), 'bottom-0' => ! ($last && $ranking->isEmpty()),
                                'hidden' => $loop->first && $last && $ranking->isEmpty(),
                            ])></span>
                            <span @class(['absolute top-1/2 left-1/2 size-4 -translate-1/2 rounded-full', 'bg-ball' => $last, 'bg-white' => ! $last])></span>
                        </span>
                        @if ($last)
                            <span class="min-w-0 font-display text-[22px] leading-[26px] font-bold text-ball" aria-current="page">{{ $step->area->level() === 'australia' ? 'Australia' : $step->area->name() }}</span>
                        @else
                            <a href="{{ $step->area->url($keep) }}" data-prefetch class="min-w-0 font-bold text-white hover:text-white hover:underline">{{ $step->area->level() === 'australia' ? 'Australia' : $step->area->name() }}</a>
                        @endif
                        <span @class(['font-display text-2xl leading-7 font-bold tabular-nums', 'text-ball' => $last, 'text-[#c9d8f4]' => ! $last])>{{ number_format($step->venues) }}</span>
                    </div>
                @endforeach
                @if ($ranking->isNotEmpty())
                    <div class="grid min-h-11 grid-cols-[28px_minmax(0,1fr)] items-center gap-3">
                        <span class="mx-auto size-4 rounded-full border-2 border-dashed border-[#c9d8f4]" aria-hidden="true"></span>
                        <a href="#areas" class="text-[#c9d8f4] hover:text-white">{{ ['australia' => 'Pick a state below', 'state' => 'Pick a city or region below', 'city' => 'Pick a council area below', 'council' => 'Pick a suburb below'][$level] ?? 'Or try a nearby suburb' }}</a>
                    </div>
                @endif
            </nav>
        </div>
    </section>

<!--preview-->

    {{-- Two columns: main 8, rail 4 (sticky map). Under 1024px one column: map first, then the sections, then "Know a court". --}}
    <div class="site-wrap flex flex-col gap-7 pb-8 sm:gap-8 lg:grid lg:grid-cols-[minmax(0,8fr)_minmax(0,4fr)] lg:items-start">
        <div class="flex min-w-0 flex-col gap-7 sm:gap-8">

            {{-- 2B Area summary: quick answer (TDC036), source line (TDC039), courts by type (TDC058) --}}
            <section class="grid items-start gap-6 md:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]">
                <div class="flex flex-col gap-3">
                    <h2 class="area-h2">{{ $place }} at a glance</h2>
                    <p class="text-lg leading-7 sm:text-xl sm:leading-[30px]">{{ $answer }}</p>
                    <p class="text-muted">Source: Pickleball Australia’s places to play list and club websites.@if ($checked) Last checked {{ \Illuminate\Support\Carbon::parse($checked)->format('j M Y') }}.@endif</p>
                </div>
                @if ($stats['venues'])
                    <div class="flex flex-col gap-3 rounded-xl border border-line bg-white p-4">
                        <div class="flex items-baseline justify-between gap-2">
                            <b>Courts by type</b>
                            <span class="font-display text-[28px] leading-8 font-bold text-court">{{ number_format($stats['venues']) }} <span class="font-sans text-base font-normal text-muted">{{ str('venue')->plural($stats['venues']) }}</span></span>
                        </div>
                        <div class="flex flex-col gap-2">
                            @foreach ([['Indoor', 'indoor', 'bg-court'], ['Outdoor', 'outdoor', 'bg-gum'], ['Indoor and outdoor', 'both', 'bg-ball'], ['Not confirmed yet', 'unknown', 'bg-line']] as [$label, $key, $colour])
                                @continue(! $split[$key])
                                <div class="flex flex-col gap-1">
                                    <span class="flex justify-between gap-2"><span>{{ $label }}</span><b class="tabular-nums">{{ $split[$key] }} · {{ $percent($split[$key]) }}%</b></span>
                                    <span class="block h-3 overflow-hidden rounded-full bg-[#e4e9f0]"><span class="block h-full {{ $colour }}" style="width: {{ $percent($split[$key]) }}%"></span></span>
                                </div>
                            @endforeach
                        </div>
                        <span class="text-muted">{{ $plural($stats['clubs'], 'club') }} play here</span>
                    </div>
                @endif
            </section>

            {{-- Nothing published yet anywhere on this page (TDC041 empty state) --}}
            @if (! $stats['venues'] && ! $stats['clubs'] && $ranking->isEmpty() && $nearest->isEmpty())
                <div class="rounded-xl border border-dashed border-line-strong bg-white p-4">
                    <b class="font-display text-2xl leading-7 text-court">No clubs listed yet.</b>
                    <p class="mt-1">We’re checking venue and club listings now. Check back soon, or tell us about a court you know.</p>
                </div>
            @endif

            {{-- 2C Area ranking bars (TDC059): the next level down, a link each, most venues first --}}
            @if ($ranking->isNotEmpty())
                <section id="areas" class="flex scroll-mt-24 flex-col gap-3" x-data="{ all: false }">
                    <h2 class="area-h2">{{ $rankTitle }}</h2>
                    <div class="rounded-xl border border-line bg-white px-4 py-2">
                        @foreach ($ranking as $row)
                            <a href="{{ $row->area->url($keep) }}" data-prefetch @if ($loop->index >= 10) x-show="all" x-cloak @endif
                                class="grid min-h-[52px] grid-cols-[28px_minmax(0,1fr)_auto] items-center gap-x-3 gap-y-1.5 border-b border-[#e4e9f0] py-2.5 text-navy no-underline hover:bg-surface sm:grid-cols-[32px_minmax(120px,2fr)_minmax(0,3fr)_64px] sm:py-1.5">
                                <span class="font-bold text-muted">{{ $loop->iteration }}</span>
                                <b class="min-w-0 text-court underline underline-offset-2">{{ $row->area->name() }}</b>
                                <span class="col-span-2 col-start-2 row-start-2 block h-4 overflow-hidden rounded-full bg-court-soft sm:col-span-1 sm:col-start-auto sm:row-start-auto" aria-hidden="true">
                                    <span class="block h-full rounded-full bg-court" style="width: {{ $row->venues ? max(3, round($row->venues * 100 / $mostInRanking)) : 0 }}%"></span>
                                </span>
                                <b class="text-right font-display text-[22px] leading-[26px] tabular-nums">{{ $row->venues }}<span class="sr-only"> {{ str('venue')->plural($row->venues) }}</span></b>
                            </a>
                        @endforeach
                        @if ($ranking->count() > 10)
                            <button type="button" class="site-link min-h-11" x-show="! all" @click="all = true">Show all {{ $ranking->count() }}</button>
                        @endif
                        <p class="pt-2.5 pb-1.5 text-muted">Counts are {{ $level === 'suburb' ? 'venues in each suburb' : 'venues' }}.</p>
                    </div>
                </section>
            @endif

            {{-- 2E Venue table (TDC027): numbers match the map. Stacked rows on phones, no sideways scroll. --}}
            @if ($showTable && ($venues->isNotEmpty() || $nearest->isEmpty()))
                <section id="venues" class="flex scroll-mt-24 flex-col gap-3" x-data>
                    <h2 class="area-h2">{{ $radius ? "Venues within {$radius} km of {$place}" : 'Where to play in '.$place }}</h2>
                    @if ($venues->isEmpty())
                        <div class="rounded-xl border border-line bg-white p-4 text-muted">No venues listed here yet. We’re checking listings now, so check back soon.</div>
                    @else
                        <div class="overflow-hidden rounded-xl border border-line bg-white">
                            <table class="w-full border-collapse text-left">
                                <thead class="max-sm:hidden">
                                    <tr class="bg-surface">
                                        <th scope="col" class="px-3 py-2.5">#</th>
                                        <th scope="col" class="px-3 py-2.5">Venue</th>
                                        <th scope="col" class="px-3 py-2.5">Suburb</th>
                                        <th scope="col" class="px-3 py-2.5">Courts</th>
                                        @if ($showDistance) <th scope="col" class="px-3 py-2.5 text-right">Distance</th> @endif
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($venues as $venue)
                                        @php([$kindLabel, $kindColour] = $settingOf($venue->indoor_outdoor))
                                        <tr class="border-t border-line first:border-t-0 sm:first:border-t max-sm:grid max-sm:grid-cols-[40px_minmax(0,1fr)_auto] max-sm:gap-x-2.5 max-sm:p-3"
                                            @mouseenter="$dispatch('area-pin', { no: {{ $loop->iteration }}, on: true })" @mouseleave="$dispatch('area-pin', { no: {{ $loop->iteration }}, on: false })">
                                            <td class="px-3 py-3 max-sm:col-start-1 max-sm:row-span-2 max-sm:row-start-1 max-sm:p-0">
                                                <span class="inline-flex size-8 items-center justify-center rounded-full bg-court font-bold text-white">{{ $loop->iteration }}</span>
                                            </td>
                                            <td class="px-3 py-3 max-sm:col-start-2 max-sm:row-start-1 max-sm:p-0">
                                                <a href="{{ route('explore.venue', [$venue, ...$keep]) }}" class="font-bold">{{ $venue->name }}</a>
                                                @if ($drafts && $venue->status !== 'published') <span class="badge-muted ml-1">Draft</span> @endif
                                            </td>
                                            <td class="px-3 py-3 max-sm:col-start-2 max-sm:row-start-2 max-sm:p-0 max-sm:text-muted">{{ trim(($venue->suburb ?? '').' '.($venue->postcode ?? '')) }}</td>
                                            <td class="px-3 py-3 max-sm:col-start-3 max-sm:row-start-2 max-sm:p-0 max-sm:text-right">
                                                <span class="rounded-full px-2.5 py-0.5 font-bold whitespace-nowrap {{ $kindColour }}">{{ $kindLabel }}</span>
                                                @if ($venue->court_count) <span class="ml-1 whitespace-nowrap text-muted max-sm:hidden">{{ $plural($venue->court_count, 'court') }}</span> @endif
                                            </td>
                                            @if ($showDistance)
                                                <td class="px-3 py-3 text-right font-bold whitespace-nowrap max-sm:col-start-3 max-sm:row-start-1 max-sm:p-0">{{ $venue->distanceKm() === null ? '—' : $km($venue->distance) }}</td>
                                            @endif
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        @if ($stats['venues'] > $venues->count())
                            <a href="{{ route('explore.venues', [...$here, ...$keep]) }}" class="site-btn-outline self-start">Show all {{ $plural($stats['venues'], 'venue') }}</a>
                        @endif
                    @endif
                </section>
            @endif

            {{-- 2K Thin areas only: the nearest venues outside, bar length is the distance (TDC056) --}}
            @if ($thin && $nearest->isNotEmpty())
                @php($farthest = max(1, $nearest->max(fn ($venue) => $venue->distanceKm() ?? 0)))
                <section class="flex flex-col gap-3">
                    <h2 class="area-h2">Next nearest places to play</h2>
                    <div class="rounded-xl border border-line bg-white px-4 py-2">
                        @foreach ($nearest as $venue)
                            <a href="{{ route('explore.venue', [$venue, ...$keep]) }}" class="grid grid-cols-[minmax(0,1fr)_88px] items-center gap-3 border-b border-[#e4e9f0] py-3 text-navy no-underline last:border-0 hover:bg-surface">
                                <span class="flex min-w-0 flex-col gap-1.5">
                                    <b>{{ $venue->name }}</b>
                                    <span class="text-muted">{{ collect([$venue->suburb, $settingOf($venue->indoor_outdoor)[0]])->filter()->implode(' · ') }}</span>
                                    @if ($venue->distanceKm() !== null)
                                        <span class="relative mt-1 block h-2 rounded-full bg-[#e4e9f0]" aria-hidden="true">
                                            <span class="absolute -top-1 -ml-2 size-4 rounded-full bg-court" style="left: {{ round($venue->distanceKm() * 92 / $farthest + 4) }}%"></span>
                                        </span>
                                    @endif
                                </span>
                                <b class="text-right font-display text-2xl leading-7 text-court">{{ $venue->distanceKm() === null ? '' : $km($venue->distance) }}</b>
                            </a>
                        @endforeach
                    </div>
                </section>
            @endif

            {{-- 2F Club cards (TDC028), wide: one a row, what's known and what isn't --}}
            @if ($clubs->isNotEmpty() && ! $big)
                <section class="flex flex-col gap-3">
                    <h2 class="area-h2">{{ ($radius ? 'Clubs near ' : 'Clubs in ').$place }}</h2>
                    @foreach ($clubs as $club)
                        @php($days = $club->sessionDays())
                        <a href="{{ route('explore.club', [$club, ...$keep]) }}" class="flex flex-col gap-3 rounded-xl border border-line bg-white px-4 py-3.5 text-navy no-underline transition hover:border-court sm:flex-row sm:items-center sm:justify-between sm:gap-4">
                            <span class="min-w-0">
                                <b class="font-display text-[22px] leading-[26px]">{{ $club->name }}</b>
                                @if ($drafts && $club->status !== 'published') <span class="badge-muted ml-1">Draft</span> @endif
                                <span class="block text-muted">
                                    @if ($club->venues_count > 1)
                                        Plays at {{ $club->venues_count }} venues{{ $level === 'australia' ? '' : ' in '.$place }}
                                    @elseif ($club->venues_count === 1)
                                        {{ $club->venues->first()->name }}{{ $club->venues->first()->suburb ? ', '.$club->venues->first()->suburb : '' }}
                                    @else
                                        {{ $club->suburb ?: 'Venue to be confirmed' }}
                                    @endif
                                </span>
                                @if ($days)
                                    <span class="block text-muted"><span class="font-bold text-navy">Plays</span> {{ collect($days)->join(', ', ' and ') }}</span>
                                @endif
                            </span>
                            <span class="flex flex-wrap items-center gap-2 sm:justify-end">
                                @forelse ($club->levels ?? [] as $clubLevel)
                                    <x-site.level :level="$clubLevel" class="min-h-7 px-2.5 text-sm" />
                                @empty
                                    <span class="text-muted">Levels not listed yet</span>
                                @endforelse
                                @if ($club->casual_fee_cents !== null)
                                    <span><b>{{ $dollars($club->casual_fee_cents) }}</b> a session, casual</span>
                                @else
                                    <span class="text-muted">Price not listed yet</span>
                                @endif
                            </span>
                        </a>
                    @endforeach
                    @if ($stats['clubs'] > $clubs->count())
                        <a href="{{ route('explore.clubs', [...$here, ...$keep]) }}" class="site-btn-outline self-start">Show all {{ $plural($stats['clubs'], 'club') }}</a>
                    @endif
                </section>
            @endif

<!--sessions-->

            {{-- 2H Start playing flow (TDC060): find a session, turn up, join a club --}}
            <section class="flex flex-col gap-3">
                <h2 class="area-h2">New to pickleball? Start here</h2>
                <div class="flex flex-col gap-3 md:flex-row md:items-stretch md:gap-2">
                    @foreach ([['Find a beginner session', $startLine], ['Turn up and play', 'Wear court shoes and bring water. Most clubs lend paddles and balls.'], ['Join a club', 'Members pay less per session and get a level band after a few games.']] as [$title, $line])
                        <div class="flex flex-1 flex-col gap-1.5 rounded-xl bg-gum-soft p-4">
                            <span class="grid size-9 place-items-center rounded-full bg-gum-text font-bold text-white">{{ $loop->iteration }}</span>
                            <b class="font-display text-[22px] leading-[26px]">{{ $title }}</b>
                            <span>{{ $line }}</span>
                        </div>
                        @unless ($loop->last)
                            <span class="hidden self-center font-display text-[28px] leading-none font-bold text-gum-text md:block" aria-hidden="true">→</span>
                        @endunless
                    @endforeach
                </div>
                <div class="flex">
                    <a href="{{ $guide }}" class="inline-flex min-h-11 items-center text-muted underline underline-offset-[3px] hover:text-navy">Never played? Read the beginner’s guide</a>
                </div>
            </section>

            {{-- 2I Coaches (TDC041 empty state) until coaches have profiles --}}
            @if (in_array($level, ['city', 'council', 'suburb']))
                <section class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-dashed border-line-strong bg-white p-4">
                    <span><b class="font-display text-2xl leading-7 text-court">Coaches</b><br>No coaches are listed in {{ $place }} yet.</span>
                    <a href="{{ route('explore.coaches') }}" class="site-btn-outline">Coach here? List free</a>
                </section>
            @endif
        </div>

        {{-- Rail: the map (TDC018, sticky) and "Know a court" (TDC020). Under 1024px the map goes first and the banner last. --}}
        <aside class="contents lg:sticky lg:top-24 lg:flex lg:min-w-0 lg:flex-col lg:gap-4">
            <div id="map" class="order-first scroll-mt-24 lg:order-none" x-data="areaMap(@js($mapConfig))"
                @area-pin.window="highlight($event.detail.no, $event.detail.on)" @keydown.escape.window="big = false">
                <div class="relative isolate aspect-[4/3] overflow-hidden rounded-xl border border-line bg-[#e9edf3] sm:aspect-[16/10] lg:aspect-square"
                    :class="big && 'fixed! inset-0! z-[70]! aspect-auto! rounded-none! border-0!'">
                    <div x-ref="map" class="absolute inset-0 z-0" role="region" aria-label="Map of pickleball venues in {{ $place }}"></div>
                    @if ($mapEmpty)
                        <p class="absolute inset-0 grid place-items-center p-4 text-center text-muted">No venues on the map yet.</p>
                    @else
                        <p x-show="! ready && ! failed" class="absolute inset-0 grid place-items-center text-muted">Loading map…</p>
                        <p x-show="failed" x-cloak class="absolute inset-0 grid place-items-center p-4 text-center text-muted">The map couldn’t load. The venues are listed {{ $showTable ? 'in the table' : 'by area' }}.</p>
                    @endif
                    <span class="absolute top-3 left-3 z-[1000] max-w-[calc(100%-5rem)] truncate rounded-full bg-white px-3 py-0.5 font-bold shadow-[0_1px_2px_rgb(15_27_45/0.08)]">{{ $mapLabel }}</span>
                    <div class="pointer-events-none absolute right-3 bottom-7 left-3 z-[1000] flex flex-wrap items-center justify-between gap-2">
                        <span class="pointer-events-auto rounded-xl bg-white px-3 py-1">{{ $mapKey }}</span>
                        @unless ($mapEmpty)
                            <button type="button" class="site-btn-outline pointer-events-auto" @click="big = ! big" :aria-pressed="big.toString()">
                                <span x-text="big ? 'Close the map' : 'Open the map'">Open the map</span>
                            </button>
                        @endunless
                    </div>
                </div>
            </div>

            <div class="order-last flex flex-col gap-2 rounded-xl bg-gum p-4 text-navy lg:order-none">
                <b class="font-display text-[22px] leading-7">Know a court we’ve missed?</b>
                <span>Tell us and we’ll add it. About a minute.</span>
                <a href="#tell-us" x-data @click="document.querySelector('#tell-us details')?.setAttribute('open', '')" class="site-btn self-start border-navy bg-white text-navy hover:text-navy">Tell us about a court</a>
            </div>
        </aside>
    </div>

<!--tell-us-->

    {{-- 2J FAQ (TDC022), nearby areas (TDC023) and "Run a club or venue?" (TDC020) --}}
    <section class="border-t border-line bg-white">
        <div class="site-wrap grid gap-6 py-6 sm:gap-8 sm:py-8 md:grid-cols-[minmax(0,7fr)_minmax(0,5fr)]">
            <div class="flex flex-col">
                <h2 class="area-h2 mb-3">Questions about pickleball in {{ $place }}</h2>
                @foreach ($faq as [$question, $reply])
                    <details class="border-t border-line py-3" @if ($loop->first) open @endif>
                        <summary class="min-h-7 cursor-pointer text-lg font-bold">{{ $question }}</summary>
                        <p class="mt-1.5 text-muted">{{ $reply }}</p>
                    </details>
                @endforeach
            </div>

            <div class="flex flex-col gap-4">
                @if ($chips->isNotEmpty() || $parent)
                    <div class="flex flex-col gap-3">
                        <h2 class="area-h2">{{ match ($level) { 'australia' => 'States and territories', 'state' => 'Other states and territories', default => 'Nearby areas' } }}</h2>
                        <div class="flex flex-wrap gap-2">
                            @foreach ($chips as $row)
                                <a href="{{ $row->area->url($keep) }}" data-prefetch class="site-chip">{{ $level === 'australia' ? $row->area->state : $row->area->name() }} <span class="font-normal text-muted">{{ $row->venues }}</span></a>
                            @endforeach
                            @if ($parent)
                                <a href="{{ $parent->url($keep) }}" data-prefetch class="site-chip border-court text-court">All of {{ $parent->name() }}</a>
                            @endif
                        </div>
                    </div>
                @endif
                <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl bg-court-soft p-4">
                    <span><b class="font-display text-[22px] leading-7">Run a club or venue?</b><br>Claim your page free to add sessions and prices.</span>
                    <a href="{{ route('home') }}#for-clubs" class="site-btn-primary">Claim your page</a>
                </div>
            </div>
        </div>
    </section>

    {{-- TDC051 Mobile sticky action bar: Map and Search, no yellow (the hero's Search keeps it) --}}
    <div class="sticky bottom-0 z-[15] flex gap-2 bg-navy px-4 py-2.5 lg:hidden">
        <a href="#map" class="site-btn flex-1 bg-white text-court hover:text-court">Map</a>
        <a href="#q" class="site-btn flex-1 border-white bg-court text-white hover:text-white" x-data @click="$nextTick(() => document.getElementById('q')?.focus())">Change area</a>
    </div>
