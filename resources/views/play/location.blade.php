@php
    use App\Models\Club;
    use App\Models\Venue;

    $keep = $drafts ? ['drafts' => 1] : [];
    $here = $area->query();
    $level = $area->level();
    $km = fn (?float $distance) => $distance === null ? null : (($k = sqrt($distance) * 111.32) < 10 ? number_format($k, 1) : number_format($k)).' km';
    $dollars = fn (int $cents) => '$'.number_format($cents / 100, $cents % 100 ? 2 : 0);
    $plural = fn (int $count, string $word) => number_format($count).' '.str($word)->plural($count);

    // For the map (resources/js/map.js).
    $mapPins = $pins->map(fn ($venue) => [
        'lat' => (float) $venue->latitude,
        'lng' => (float) $venue->longitude,
        'name' => $venue->name,
        'suburb' => $venue->suburb,
        'url' => route('explore.venue', [$venue, ...$keep]),
        'club' => (bool) $venue->clubs_exists,
    ])->values();

    $levelLabels = ['state' => 'State', 'city' => 'City or region', 'council' => 'Council area', 'suburb' => 'Suburb'];
    $thin = $level !== 'australia' && $stats['venues'] < 3;
    $parent = $area->parent();

    // The same trail as the breadcrumb on the page.
    $crumbs = [['Home', route('home')], ...collect($area->trail())->map(fn ($step) => [$step->level() === 'australia' ? 'Play' : $step->name(), $step->url()])->all()];
    $avatars = ['bg-court text-white', 'bg-gum text-navy', 'bg-court-deep text-white', 'bg-ball text-navy'];
    $initials = fn (string $name) => collect(preg_split('/\s+/', preg_replace('/[^\pL\s]/u', '', $name)))
        ->reject(fn ($word) => in_array(strtolower($word), ['the', 'and', 'of', 'inc', 'club', 'pickleball', '']))
        ->take(3)->map(fn ($word) => mb_strtoupper(mb_substr($word, 0, 1)))->implode('') ?: 'PB';

    $faq = array_filter([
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
    ]);
    // Structured data (brief: BreadcrumbList, ItemList of venues, FAQPage), from what the page shows.
    $schema = [
        \App\Support\Seo\Schema::itemList("Pickleball venues in {$place}", $venues->map(fn ($venue) => ['name' => $venue->name, 'url' => route('explore.venue', $venue)])),
        \App\Support\Seo\Schema::faq($faq),
    ];
@endphp

<x-site :title="'Pickleball in '.$place" :description="'Pickleball in '.$place.': '.$plural($stats['venues'], 'venue').' and '.$plural($stats['clubs'], 'club').', with courts, sessions, fees and coaches.'"
    :canonical="$area->url()" :noindex="$drafts" page-type="CollectionPage" :breadcrumbs="$crumbs" :schema="$schema">

    {{-- Hero --}}
    <section class="border-b border-line bg-white">
        <div class="site-wrap pt-6 pb-10">
            <nav aria-label="Breadcrumb" class="flex flex-wrap gap-2 text-muted">
                <a href="{{ route('home') }}" class="site-link font-normal">Home</a><span aria-hidden="true">›</span>
                @foreach ($area->trail() as $step)
                    @if ($loop->last)
                        <span class="font-bold text-navy" aria-current="page">{{ $step->level() === 'australia' ? 'Play' : $step->name() }}</span>
                    @else
                        <a href="{{ $step->url($keep) }}" class="site-link font-normal">{{ $step->level() === 'australia' ? 'Play' : $step->name() }}</a><span aria-hidden="true">›</span>
                    @endif
                @endforeach
            </nav>

            <div class="mt-5 flex flex-wrap items-end gap-10">
                <div class="min-w-0 flex-[1_1_520px]">
                    <h1 class="font-display text-[40px] leading-[44px] font-bold sm:text-5xl sm:leading-[52px]">Pickleball in {{ $place }}</h1>
                    <p class="mt-4 max-w-[640px] text-lg leading-7 text-muted">
                        {{ $place }} has {{ $plural($stats['venues'], 'pickleball venue') }} and {{ $plural($stats['clubs'], 'club') }}{{ $stats['withSessions'] ? ', '.$stats['withSessions'].' of them with weekly session times' : '' }}.
                        @if ($radius)
                            That includes venues within {{ $radius }} km of {{ $place }}.
                        @elseif ($stats['venues'] && $stats['indoor'] * 2 > $stats['venues'])
                            Most courts are indoor, so you can play all year.
                        @elseif ($stats['beginners'])
                            {{ $plural($stats['beginners'], 'club') }} welcome beginners.
                        @endif
                    </p>
                    <dl class="mt-6 flex flex-wrap gap-3">
                        @foreach ([
                            ['venues', $stats['venues'], 'bg-court-soft text-court-deep'],
                            ['clubs', $stats['clubs'], 'bg-court-soft text-court-deep'],
                            ['clubs welcome beginners', $stats['beginners'], 'bg-ball-soft text-navy'],
                            ['indoor venues', $stats['indoor'], 'bg-gum-soft text-gum-text'],
                        ] as [$label, $value, $colour])
                            <div class="flex min-w-[120px] flex-col-reverse rounded-xl px-5 py-3 {{ $colour }}">
                                <dt class="font-bold">{{ $label }}</dt>
                                <dd class="font-display text-[32px] leading-9 font-bold">{{ number_format($value) }}</dd>
                            </div>
                        @endforeach
                    </dl>
                </div>

                <form method="GET" action="{{ route('play.find') }}" class="flex min-w-0 flex-[1_1_380px] flex-col gap-3 rounded-[20px] bg-white p-6 shadow-[0_12px_32px_rgb(15_27_45/0.14)]"
                    x-data="nearMe">
                    @if ($drafts) <input type="hidden" name="drafts" value="1"> @endif
                    <input type="hidden" name="lat" x-ref="lat" disabled>
                    <input type="hidden" name="lng" x-ref="lng" disabled>
                    <label for="q" class="site-h3">Find a game near you</label>
                    <input id="q" name="q" type="search" placeholder="Suburb, postcode or club name" class="site-field">
                    <div class="flex flex-wrap gap-3">
                        <button type="button" class="site-btn-outline min-h-14 flex-[1_1_160px]" @click="locate()" :disabled="locating">
                            <span x-text="locating ? 'Finding you…' : 'Use my location'">Use my location</span>
                        </button>
                        <button class="site-btn-ball min-h-14 flex-[1_1_160px] text-lg">Search</button>
                    </div>
                    <p x-show="problem" x-text="problem" x-cloak class="text-[#b42318]"></p>
                </form>
            </div>
        </div>
    </section>

    @if ($canPreview)
        <div class="site-wrap pt-6">
            <div @class(['flex flex-wrap items-center justify-between gap-2 rounded-xl px-4 py-3', 'bg-ball-soft ring-1 ring-ball' => $drafts, 'bg-white ring-1 ring-line' => ! $drafts])>
                <span>
                    @if ($drafts)
                        <strong>Previewing drafts.</strong> Only you can see listings that aren’t published yet.
                    @else
                        You’re signed in as an admin. Visitors see published listings only.
                    @endif
                </span>
                <a href="{{ $area->url($drafts ? [] : ['drafts' => 1]) }}" class="site-link">{{ $drafts ? 'Show only published' : 'Preview drafts' }}</a>
            </div>
        </div>
    @endif

    {{-- Quick filters --}}
    <div class="site-wrap pt-6">
        <div role="group" aria-label="Quick filters" class="flex flex-wrap gap-3">
            @foreach ([
                ['explore.clubs', ['beginners' => 1], 'Beginner friendly'],
                ['explore.clubs', ['come_and_try' => 1], 'Come and try'],
                ['explore.venues', ['setting' => 'indoor'], 'Indoor'],
                ['explore.venues', ['lights' => 1], 'Night play'],
                ['explore.clubs', ['max_fee' => 15], 'Under $15'],
                ['explore.clubs', ['equipment' => 1], 'Paddles provided'],
                ['explore.venues', ['free' => 1], 'Free courts'],
            ] as [$route, $filter, $label])
                <a href="{{ route($route, [...$here, ...$filter, ...$keep]) }}" class="site-chip">{{ $label }}</a>
            @endforeach
            <a href="{{ route('explore.clubs', [...$here, ...$keep]) }}" class="site-chip border-court text-court">All filters</a>
        </div>
    </div>

    {{-- Map and areas --}}
    <section class="site-wrap pt-8">
        <div class="flex flex-wrap gap-6">
            <div class="site-card relative isolate min-h-[440px] min-w-0 flex-[3_1_560px] overflow-hidden bg-court-soft" x-data="venueMap(@js($mapPins))">
                {{-- The map itself is drawn by Leaflet once it scrolls into view. The venue table below has the same venues for screen readers. --}}
                <div x-ref="map" class="absolute inset-0 z-0" role="region" aria-label="Map of pickleball venues in {{ $place }}"></div>
                @if ($mapPins->isEmpty())
                    <p class="absolute inset-0 grid place-items-center text-muted">No venues on the map yet.</p>
                @else
                    <p x-show="! ready && ! failed" class="absolute inset-0 grid place-items-center text-muted">Loading map…</p>
                    <p x-show="failed" x-cloak class="absolute inset-0 grid place-items-center text-muted">The map couldn’t load. The venues are listed below.</p>
                @endif

                <div class="absolute top-4 right-4 z-[1000] flex overflow-hidden rounded-xl border-2 border-line-strong bg-white shadow-sm">
                    <span class="site-btn rounded-none bg-court text-white">Map</span>
                    <a href="{{ route('explore.venues', [...$here, ...$keep]) }}" class="site-btn rounded-none bg-white text-court">List</a>
                </div>
                <div class="pointer-events-none absolute right-4 bottom-6 left-4 z-[1000] flex flex-wrap items-center justify-between gap-3">
                    {{-- The legend is also the filter: click one to hide those pins, again to show them. --}}
                    <div role="group" aria-label="Show on the map" class="pointer-events-auto flex flex-wrap gap-1 rounded-xl bg-white p-1 shadow-sm">
                        @foreach (['venue' => 'Venue', 'club' => 'A club plays here'] as $kind => $label)
                            <button type="button" @click="toggle('{{ $kind }}')" :aria-pressed="show.{{ $kind }}"
                                :title="show.{{ $kind }} ? 'Hide these from the map' : 'Show these on the map'"
                                class="inline-flex min-h-9 items-center gap-2 rounded-lg px-2.5 transition hover:bg-court-soft"
                                :class="show.{{ $kind }} ? '' : 'text-muted line-through opacity-60'">
                                <x-site.map-pin :club="$kind === 'club'" class="h-5 transition" ::class="show.{{ $kind }} ? '' : 'grayscale'" />
                                {{ $label }}
                            </button>
                        @endforeach
                    </div>
                    <span class="rounded-xl bg-white px-3.5 py-2 text-muted shadow-sm"
                        x-text="shown === {{ $mapPins->count() }} ? @js($plural($mapPins->count(), 'venue').' mapped') : shown + ' of {{ $mapPins->count() }} venues shown'">{{ $plural($mapPins->count(), 'venue') }} mapped</span>
                </div>
            </div>

            {{-- "Browse by": tabs, one row per level. Each tab is a real link to its
                 page (for Google and for sharing), but the page swaps in place and
                 stays where it is on screen (data-keep-scroll, resources/js/router.js). --}}
            <nav id="browse" aria-label="Browse by place" class="order-first min-w-0 flex-[2_1_340px] lg:order-none">
                <h2 class="site-h2 mb-4">Browse by place</h2>
                <div class="site-card divide-y divide-line">
                    @foreach ($tabs as $row)
                        @php
                            $options = $row['options'];
                            // Somewhere with nothing published yet still shows as chosen.
                            if ($row['active'] && ! $options->contains(fn ($option) => $option->area->name() === $row['active']->name())) {
                                $options = $options->prepend((object) ['area' => $row['active'], 'venues' => 0, 'clubs' => 0]);
                            }
                            $activeAt = $row['active'] ? $options->search(fn ($option) => $option->area->name() === $row['active']->name()) : false;
                        @endphp
                        @php
                            // Levels already chosen fold up to the choice; the one to choose from now stays open.
                            $open = $loop->last;
                        @endphp
                        <div class="p-4" x-data="{ open: @js($open), all: @js($activeAt !== false && $activeAt >= 8) }">
                            <div class="mb-2 flex items-center justify-between gap-2">
                                <p class="font-bold text-muted">{{ $levelLabels[$row['level']] }}</p>
                                @unless ($open)
                                    <button type="button" class="site-link text-sm" @click="open = ! open" :aria-expanded="open" x-text="open ? 'Done' : 'Change'">Change</button>
                                @endunless
                            </div>
                            <ul class="flex flex-wrap gap-2">
                                <li @unless ($open || ! $row['active']) x-show="open" x-cloak @endunless>
                                    <a href="{{ $row['parent']->url($keep) }}" data-keep-scroll="browse" @if (! $row['active']) aria-current="page" @endif
                                        @class(['site-tab', 'site-tab-on' => ! $row['active']])>All</a>
                                </li>
                                @foreach ($options as $option)
                                    @php($on = $row['active'] && $option->area->name() === $row['active']->name())
                                    <li @if (! $on && ! $open) x-show="open && (all || {{ $loop->index }} < 8)" x-cloak @elseif (! $on && $loop->index >= 8) x-show="all" x-cloak @endif>
                                        <a href="{{ $option->area->url($keep) }}" data-keep-scroll="browse" @if ($on) aria-current="{{ $row['active'] == $area ? 'page' : 'true' }}" @endif
                                            title="{{ $plural($option->venues, 'venue') }}{{ $option->clubs ? ' · '.$plural($option->clubs, 'club') : '' }}"
                                            @class(['site-tab', 'site-tab-on' => $on])>
                                            {{ $option->area->name() }}
                                            @if ($option->venues)
                                                <span @class(['text-sm font-normal', 'text-white/80' => $on, 'text-muted' => ! $on])>{{ $option->venues }}</span>
                                            @endif
                                        </a>
                                    </li>
                                @endforeach
                                @if ($options->count() > 8)
                                    <li x-show="{{ $open ? '' : 'open && ' }}! all" @unless ($open) x-cloak @endunless><button type="button" class="site-tab border-dashed" @click="all = true">+ {{ $options->count() - 8 }} more</button></li>
                                @endif
                            </ul>
                        </div>
                    @endforeach
                    <div class="p-4">
                        <p class="text-muted">{{ $plural($stats['venues'], 'venue') }} and {{ $plural($stats['clubs'], 'club') }}{{ $radius ? " in or within {$radius} km of {$place}" : " in {$place}" }}.</p>
                        <a href="{{ route('explore.venues', [...$here, ...$keep]) }}" class="site-link mt-1 inline-flex min-h-11 items-center">See every venue in {{ $place }}</a>
                    </div>
                </div>
            </nav>
        </div>
    </section>

    {{-- When clubs play --}}
    @if ($sessions->isNotEmpty())
        <section class="site-wrap pt-16">
            <div class="flex flex-wrap items-baseline justify-between gap-3">
                <h2 class="site-h2">When clubs play</h2>
                <a href="{{ route('explore.clubs', [...$here, ...$keep]) }}" class="site-link">See all {{ $plural($stats['clubs'], 'club') }}</a>
            </div>
            <p class="mt-2 text-muted">Session times as the clubs publish them. Check with the club before you go.</p>
            <div class="mt-4 grid grid-cols-[repeat(auto-fill,minmax(min(340px,100%),1fr))] gap-6">
                @foreach ($sessions as $club)
                    @php($venue = $club->venues->first())
                    <article class="site-card flex flex-col gap-2.5 p-6">
                        <h3 class="site-h3 font-bold"><a href="{{ route('explore.club', [$club, ...$keep]) }}" class="text-navy no-underline hover:text-court">{{ $club->name }}</a></h3>
                        <p class="text-muted">
                            {{ $venue ? $venue->name.($venue->suburb ? ', '.$venue->suburb : '') : ($club->location() ?: 'Venue to be confirmed') }}
                            @if ($venue?->indoor_outdoor) · {{ Venue::SETTINGS[$venue->indoor_outdoor] }} @endif
                        </p>
                        <div class="flex flex-wrap gap-2">
                            @forelse ($club->levels ?? [] as $level)
                                <x-site.level :level="$level" />
                            @empty
                                <span class="site-tag border-2 border-line-strong bg-white">All levels</span>
                            @endforelse
                            @if ($club->beginners_welcome) <span class="site-tag bg-gum-soft text-gum-text">Beginners welcome</span> @endif
                        </div>
                        <p class="line-clamp-3">{{ $club->session_times_text }}</p>
                        <div class="mt-auto flex flex-wrap items-center justify-between gap-2 pt-1">
                            @if ($club->casual_fee_cents !== null)
                                <span><span class="font-display text-[22px] font-bold">{{ $dollars($club->casual_fee_cents) }}</span> <span class="text-muted">casual</span></span>
                            @else
                                <span class="text-muted">Times from the club website</span>
                            @endif
                            @if ($club->booking_url)
                                <a href="{{ $club->booking_url }}" target="_blank" rel="noopener" class="site-btn-primary">Book a spot</a>
                            @else
                                <a href="{{ route('explore.club', [$club, ...$keep]) }}" class="site-btn-outline">Check with club</a>
                            @endif
                        </div>
                    </article>
                @endforeach
            </div>
        </section>
    @endif

    {{-- Venues --}}
    <section class="site-wrap pt-16">
        <div class="flex flex-wrap items-baseline justify-between gap-3">
            <h2 class="site-h2">Courts and venues</h2>
            @if ($stats['venues'])
                <a href="{{ route('explore.venues', [...$here, ...$keep]) }}" class="site-link">See all {{ $plural($stats['venues'], 'venue') }}</a>
            @endif
        </div>
        @if ($venues->isEmpty())
            <div class="site-card mt-4 p-6 text-muted">No venues listed here yet. We’re checking listings now, so check back soon.</div>
        @else
            <div class="site-card mt-4 overflow-x-auto">
                <table class="w-full min-w-[820px] border-collapse text-left">
                    <thead>
                        <tr class="border-b-2 border-line text-muted">
                            @foreach (['Venue', 'Suburb', 'Indoor or outdoor', 'Courts', 'Surface', 'Lights', 'Price', ...($showDistance ? ['Distance'] : [])] as $heading)
                                <th scope="col" class="px-4 py-3 font-bold">{{ $heading }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($venues as $venue)
                            <tr class="border-b border-line last:border-0">
                                <td class="px-4 py-3.5"><a href="{{ route('explore.venue', [$venue, ...$keep]) }}" class="site-link">{{ $venue->name }}</a>@if ($drafts && $venue->status !== 'published') <span class="badge-muted ml-1">Draft</span>@endif</td>
                                <td class="px-4 py-3.5">{{ $venue->suburb ?? '' }}</td>
                                <td @class(['px-4 py-3.5', 'text-muted' => ! $venue->indoor_outdoor])>{{ $venue->indoor_outdoor ? Venue::SETTINGS[$venue->indoor_outdoor] : 'Not listed yet' }}</td>
                                @if ($venue->court_count)
                                    <td class="px-4 py-3.5 font-display text-xl font-bold">{{ $venue->court_count }}</td>
                                @else
                                    <td class="px-4 py-3.5 text-muted">Not listed yet</td>
                                @endif
                                <td @class(['px-4 py-3.5', 'text-muted' => ! $venue->surface])>{{ $venue->label('surface') ?? 'Not listed yet' }}</td>
                                <td @class(['px-4 py-3.5', 'text-muted' => $venue->lights === null])>{{ match ($venue->lights) { true => 'Yes', false => 'No', default => 'Not listed yet' } }}</td>
                                @if ($venue->free_to_use)
                                    <td class="px-4 py-3.5 font-bold text-gum-text">Free</td>
                                @elseif ($venue->court_hire_cents !== null)
                                    <td class="px-4 py-3.5">From {{ $dollars($venue->court_hire_cents) }}</td>
                                @else
                                    <td class="px-4 py-3.5 text-muted">Check venue</td>
                                @endif
                                @if ($showDistance)
                                    <td class="px-4 py-3.5 whitespace-nowrap">{{ $km($venue->distanceKm() === null ? null : $venue->distance) ?? '—' }}</td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
        <p class="mt-3 text-muted">Something wrong or missing? <a href="#tell-us" class="site-link">Tell us about a court</a></p>
    </section>

    {{-- Thin area: the nearest venues outside it --}}
    @if ($thin && $nearest->isNotEmpty())
        <section class="site-wrap pt-16">
            <h2 class="site-h2">Courts near {{ $place }}</h2>
            <p class="mt-2 text-muted">We don’t list many courts in {{ $place }} yet. These are the nearest ones.</p>
            <ul class="mt-4 grid grid-cols-[repeat(auto-fill,minmax(min(300px,100%),1fr))] gap-4">
                @foreach ($nearest as $venue)
                    <li>
                        <a href="{{ route('explore.venue', [$venue, ...$keep]) }}" class="site-card flex items-center justify-between gap-3 p-5 text-navy no-underline transition hover:shadow-[0_12px_32px_rgb(15_27_45/0.14)]">
                            <span class="min-w-0">
                                <span class="site-h3 block text-court">{{ $venue->name }}</span>
                                <span class="text-muted">{{ $venue->suburb }}{{ $venue->indoor_outdoor ? ' · '.Venue::SETTINGS[$venue->indoor_outdoor] : '' }}</span>
                            </span>
                            @if ($venue->distanceKm() !== null)
                                <span class="shrink-0 font-bold">{{ $km($venue->distance) }}</span>
                            @endif
                        </a>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    {{-- Clubs --}}
    <section class="site-wrap pt-16">
        <div class="flex flex-wrap items-baseline justify-between gap-3">
            <h2 class="site-h2">Clubs in {{ $place }}</h2>
            @if ($stats['clubs'])
                <a href="{{ route('explore.clubs', [...$here, ...$keep]) }}" class="site-link">See all {{ $plural($stats['clubs'], 'club') }}</a>
            @endif
        </div>
        @if ($clubs->isEmpty())
            <div class="site-card mt-4 p-6 text-muted">No clubs listed yet. Check back soon.</div>
        @else
            <div class="mt-4 grid grid-cols-[repeat(auto-fill,minmax(min(340px,100%),1fr))] gap-6">
                @foreach ($clubs as $club)
                    @php($highlights = array_filter(['Beginners welcome' => $club->beginners_welcome, 'Come and try' => $club->come_and_try, 'Coaching' => $club->coaching_available]))
                    <article class="site-card flex flex-col gap-3 p-6">
                        <div class="flex items-center gap-3.5">
                            <div aria-hidden="true" class="grid size-14 shrink-0 place-items-center rounded-xl font-display text-[22px] font-bold {{ $avatars[$loop->index % count($avatars)] }}">{{ $initials($club->name) }}</div>
                            <div class="min-w-0">
                                <h3 class="site-h3">{{ $club->name }}</h3>
                                <p class="text-muted">
                                    {{ $club->suburb ?: ($club->state ?: 'Australia') }}
                                    · {{ $club->venues_count === 1 ? $club->venues->first()->name : ($club->venues_count ? $plural($club->venues_count, 'venue') : 'Venue to be confirmed') }}
                                    @if ($drafts && $club->status !== 'published') <span class="badge-muted ml-1">Draft</span> @endif
                                </p>
                            </div>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            @forelse ($club->levels ?? [] as $level)
                                <x-site.level :level="$level" />
                            @empty
                                <span class="site-tag border-2 border-line-strong bg-white">Levels not listed yet</span>
                            @endforelse
                        </div>
                        @if ($highlights)
                            <div class="flex flex-wrap gap-2">
                                @foreach (array_keys($highlights) as $label)
                                    <span class="site-tag bg-gum-soft text-gum-text">{{ $label }}</span>
                                @endforeach
                            </div>
                        @endif
                        @if ($days = $club->sessionDays())
                            <p><span class="font-bold">Plays</span> {{ collect($days)->join(', ', ' and ') }}</p>
                        @elseif ($club->session_times_text)
                            <p class="line-clamp-2">{{ $club->session_times_text }}</p>
                        @else
                            <p class="text-muted">Session times not listed yet</p>
                        @endif
                        @if ($club->casual_fee_cents !== null || $club->membership_fee_cents !== null)
                            <p>
                                @if ($club->casual_fee_cents !== null)<span class="font-display text-[22px] font-bold">{{ $dollars($club->casual_fee_cents) }}</span> <span class="text-muted">casual</span>@endif
                                @if ($club->casual_fee_cents !== null && $club->membership_fee_cents !== null)<span class="text-muted"> · </span>@endif
                                @if ($club->membership_fee_cents !== null)<span class="font-display text-[22px] font-bold">{{ $dollars($club->membership_fee_cents) }}</span> <span class="text-muted">a year</span>@endif
                            </p>
                        @else
                            <p class="text-muted">Fees not listed yet</p>
                        @endif
                        <div class="mt-auto flex flex-wrap items-center gap-3">
                            <a href="{{ route('explore.club', [$club, ...$keep]) }}" class="site-btn-primary">See club</a>
                            @if ($club->canBeClaimed())
                                <a href="{{ route('claims.create', ['club', $club]) }}" class="site-link" rel="nofollow">Run this club? Claim it</a>
                            @endif
                        </div>
                    </article>
                @endforeach
            </div>
        @endif
    </section>

    {{-- Coaches (placeholders until coaches are in the database) --}}
    <section class="site-wrap pt-16">
        <div class="flex flex-wrap items-baseline justify-between gap-3">
            <h2 class="site-h2">Coaches</h2>
            <a href="{{ route('explore.coaches') }}" class="site-link">See all coaches</a>
        </div>
        <div class="mt-4 grid grid-cols-[repeat(auto-fill,minmax(min(320px,100%),1fr))] gap-6">
            @foreach ($coaches as $coach)
                <a href="{{ route('explore.coaches') }}" class="site-card flex gap-4 p-6 text-navy no-underline transition hover:shadow-[0_12px_32px_rgb(15_27_45/0.14)]">
                    <span aria-hidden="true" class="grid size-16 shrink-0 place-items-center rounded-full font-display text-[22px] font-bold {{ ['bg-court-soft text-court-deep', 'bg-gum-soft text-gum-text', 'bg-ball-soft text-navy'][$loop->index % 3] }}">{{ $coach['initials'] }}</span>
                    <span class="flex flex-col gap-1.5">
                        <span class="site-h3">{{ $coach['name'] }}</span>
                        <span class="text-muted">{{ App\Support\SampleCoaches::ACCREDITATIONS[$coach['accreditation']] }} · {{ $coach['suburb'] }}</span>
                        <span class="flex flex-wrap gap-2">@foreach (array_slice($coach['levels'], 0, 2) as $level)<x-site.level :level="$level" />@endforeach</span>
                        <span>From <strong>{{ $dollars($coach['price_cents']) }}</strong> {{ $coach['unit'] === 'hr' ? 'a lesson' : 'a person' }}</span>
                    </span>
                </a>
            @endforeach
        </div>
    </section>

    {{-- Beginners --}}
    <section class="site-wrap pt-16">
        <div class="flex flex-wrap items-center gap-8 rounded-[20px] bg-gum-soft p-6 sm:p-10">
            <div class="min-w-0 flex-[2_1_420px]">
                <h2 class="font-display text-4xl leading-[42px] font-bold">Never played? Start here.</h2>
                <p class="mt-3 text-lg leading-7">
                    Come and try sessions run most weeks. Paddles are usually provided and nobody minds if you miss a shot.
                    @if ($stats['beginners'])
                        {{ $plural($stats['beginners'], 'club') }} in {{ $place }} {{ $stats['beginners'] === 1 ? 'welcomes' : 'welcome' }} beginners.
                    @endif
                </p>
            </div>
            <div class="flex flex-[1_1_260px] flex-col gap-3">
                <a href="{{ route('explore.clubs', [...$here, 'beginners' => 1, ...$keep]) }}" class="site-btn-primary min-h-14 text-lg">Find a beginner-friendly club</a>
                <a href="{{ route('explore.coaches', ['levels' => ['new']]) }}" class="site-btn-outline min-h-14 text-lg">Book a first lesson</a>
            </div>
        </div>
    </section>

    {{-- FAQ --}}
    <section class="site-wrap pt-16">
        <h2 class="site-h2 mb-4">Pickleball in {{ $place }}: common questions</h2>
        <div class="site-card px-6 py-2">
            @foreach ($faq as [$question, $answer])
                <details @class(['py-4', 'border-b border-line' => ! $loop->last]) @if ($loop->first) open @endif>
                    <summary class="site-h3 cursor-pointer list-none">{{ $question }}</summary>
                    <p class="mt-2.5">{{ $answer }}</p>
                </details>
            @endforeach
        </div>
    </section>

    {{-- Nearby and parent areas --}}
    @if ($nearby->isNotEmpty() || $parent)
        <section class="site-wrap pt-16">
            <h2 class="site-h2 mb-4">{{ $level === 'state' ? 'Other states' : 'Nearby areas' }}</h2>
            <div class="flex flex-wrap gap-3">
                @foreach ($nearby as $row)
                    <a href="{{ $row->area->url($keep) }}" class="site-chip">{{ $row->area->name() }}</a>
                @endforeach
                @if ($parent)
                    <a href="{{ $parent->url($keep) }}" class="site-chip border-court text-court">All of {{ $parent->name() }}</a>
                @endif
            </div>
        </section>
    @endif

    {{-- Tell us about a court --}}
    <section id="tell-us" class="site-wrap scroll-mt-6 pt-16 pb-16">
        @if (session('report_sent'))
            <div class="rounded-[20px] bg-gum-soft p-6 sm:p-8" role="status">
                <h2 class="site-h2">Thanks, we’ve got it.</h2>
                <p class="mt-2 text-lg">We check every message and add the court once we’ve confirmed it.</p>
            </div>
        @else
            <details class="site-card p-6 sm:p-8" @if ($thin || $errors->any()) open @endif>
                <summary class="site-h2 cursor-pointer list-none">Know a court we’re missing{{ $level === 'australia' ? '' : ' in '.$place }}?</summary>
                <p class="mt-2 text-muted">Tell us where it is and we’ll add it. You don’t need an account.</p>
                <form method="POST" action="{{ route('reports.store') }}" class="mt-5 grid gap-4 sm:grid-cols-2">
                    @csrf
                    <input type="hidden" name="kind" value="new_court">
                    <input type="hidden" name="state" value="{{ $area->state }}">
                    <input type="hidden" name="area" value="{{ $level === 'australia' ? '' : $place }}">
                    <div class="hidden" aria-hidden="true"><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
                    <div class="flex flex-col gap-1.5 sm:col-span-2">
                        <label for="details" class="font-bold">Where is the court, and what’s there?</label>
                        <textarea id="details" name="details" rows="3" required class="site-field min-h-28 py-3" placeholder="For example: 2 outdoor courts with lines at Smith Reserve, Banksia Street">{{ old('details') }}</textarea>
                        @error('details') <p class="font-bold text-[#b42318]">{{ $message }}</p> @enderror
                    </div>
                    <div class="flex flex-col gap-1.5">
                        <label for="report-name" class="font-bold">Your name <span class="font-normal text-muted">(optional)</span></label>
                        <input id="report-name" name="name" value="{{ old('name') }}" autocomplete="name" class="site-field">
                    </div>
                    <div class="flex flex-col gap-1.5">
                        <label for="report-email" class="font-bold">Email, if we can ask you about it <span class="font-normal text-muted">(optional)</span></label>
                        <input id="report-email" name="email" type="email" value="{{ old('email') }}" autocomplete="email" class="site-field">
                        @error('email') <p class="font-bold text-[#b42318]">{{ $message }}</p> @enderror
                    </div>
                    <div class="sm:col-span-2">
                        <button class="site-btn-primary min-h-14 text-lg">Send to the team</button>
                    </div>
                </form>
            </details>
        @endif
    </section>
</x-site>
