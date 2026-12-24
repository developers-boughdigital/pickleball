{{-- Sections we know nothing about are left out; a single unknown detail reads "Not confirmed". --}}
@php
    use App\Models\Club;
    use App\Models\ClubSession;
    use App\Models\Venue;

    $keep = $drafts ? ['drafts' => 1] : [];
    $url = route('explore.venue', $venue);
    $short = fn (string $link) => preg_replace('~^https?://(www\.)?~', '', rtrim($link, '/'));
    // "$13", or "$12.50" when there are cents.
    $dollars = fn (?int $cents) => $cents === null ? null : '$'.($cents % 100 ? number_format($cents / 100, 2) : intdiv($cents, 100));
    $listOf = fn (array $items) => collect($items)->join(', ', ' and ');

    $clubs = $venue->clubs;
    $club = $clubs->first();
    $area = $venue->locationArea();
    $setting = ['indoor' => 'Indoor', 'outdoor' => 'Outdoor', 'both' => 'Indoor and outdoor'][$venue->indoor_outdoor] ?? null;
    $place = $venue->suburb ?: ($venue->city ?: ($venue->state ? Venue::STATE_NAMES[$venue->state] ?? $venue->state : null));

    // Real weekly sessions win over the clubs' own text.
    $week = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
    $next = $upcoming->firstWhere('past', false);
    // The price most sessions charge, not a cheaper come and try.
    $sessionCasual = $sessions->pluck('casual_cents')->filter(fn ($cents) => $cents !== null)->countBy()->sortDesc()->keys()->first();
    $casual = $clubs->pluck('casual_fee_cents')->filter(fn ($cents) => $cents !== null)->min() ?? $sessionCasual;
    $casualClub = $casual === null ? null : ($clubs->firstWhere('casual_fee_cents', $casual) ?? $sessions->firstWhere('casual_cents', $casual)?->club);
    $clubDays = $clubs->mapWithKeys(fn (Club $c) => [$c->id => $c->sessionDays()]);
    $days = $sessions->isNotEmpty()
        ? array_values(array_intersect($week, $sessions->map(fn ($s) => $week[$s->weekday - 1])->unique()->all()))
        : array_values(array_intersect($week, $clubDays->flatten()->unique()->all()));
    $levels = array_values(array_intersect(array_keys(Club::LEVELS), $sessions->isNotEmpty()
        ? $sessions->flatMap(fn ($s) => $s->levelKeys())->unique()->all()
        : $clubs->pluck('levels')->flatten()->filter()->unique()->all()));
    $beginners = $clubs->contains(fn (Club $c) => $c->beginners_welcome === true);
    $comeAndTry = $clubs->firstWhere('come_and_try', true);
    $hire = $dollars($venue->court_hire_cents);
    $free = $venue->free_to_use === true;

    // The rail's button books the next session, here on our site. Never a link to another site.
    $book = $next ? [$next->session->bookingUrl($next->date), 'Book my spot'] : null;
    $phone = $venue->phone ?: $club?->phone;
    $website = $venue->website ?: $club?->website;

    $levelLabel = match (true) {
        $levels === [] => null,
        count($levels) === count(Club::LEVELS) => 'All levels',
        count($levels) === 1 => Club::LEVELS[$levels[0]],
        default => Club::LEVELS[$levels[0]].' to '.Club::LEVELS[end($levels)],
    };
    $levelColours = ['new' => '#0E7C86', 'beginner' => '#2E7D32', 'intermediate' => '#1F4FA3', 'advanced' => '#6A3FB5', 'open' => '#9E2A2B'];

    // The sentence under the name.
    $summary = collect([
        trim(($setting ? (in_array($setting[0], ['I', 'O']) ? 'An ' : 'A ').mb_strtolower($setting) : 'A').' venue'
            .($venue->court_count ? ' with '.$venue->court_count.' '.str('court')->plural($venue->court_count) : '')
            .($venue->street_address ? ' at '.$venue->street_address : ($place ? ' in '.$place : '')).'.'),
        $sessions->isNotEmpty()
            ? $listOf($sessions->pluck('club.name')->unique()->all()).' '.($sessions->pluck('club_id')->unique()->count() > 1 ? 'run' : 'runs').' '.$sessions->count().' '.str('session')->plural($sessions->count()).' here a week, on '.$listOf($days).'.'
            : ($clubs->isNotEmpty() ? $listOf($clubs->pluck('name')->all()).' '.($clubs->count() > 1 ? 'play' : 'plays').' here'.($days ? ' on '.$listOf($days) : '').'.' : null),
        $casual !== null ? 'Casual sessions are '.$dollars($casual).'.' : ($free ? 'The courts are free to use.' : null),
    ])->filter()->implode(' ');

    // "At a glance": one link per section we can fill.
    $glance = array_filter([
        $clubs->isNotEmpty() || $hire || $free ? ['#play', 'Ways to play', $clubs->isNotEmpty() ? 'Club sessions' : ($free ? 'Free to use' : 'Court hire'),
            $casual !== null ? 'Non-members welcome' : ($clubs->count() > 1 ? $clubs->count().' clubs play here' : ($club ? 'Run by '.$club->name : 'Book with the venue'))] : null,
        $days ? ['#sessions', 'When', $sessions->isNotEmpty() ? $sessions->count().' '.str('session')->plural($sessions->count()).' a week' : count($days).' '.str('day')->plural(count($days)).' a week', $listOf($days)] : null,
        $casual !== null || $hire || $free ? ['#prices', 'How much', $casual !== null ? $dollars($casual).' a session' : ($hire ? $hire.' an hour' : 'Free'), $casual !== null ? 'Casual, in a club session' : ($hire ? 'Court hire' : 'No booking fee')] : null,
        $venue->street_address || $place ? ['#getting', 'Getting there', $venue->street_address ?: $place, collect([$venue->suburb, trim("{$venue->state} {$venue->postcode}")])->filter()->implode(' ')] : null,
    ]);

    // Court details: Yes, No, or "Not confirmed" when the venue hasn't told us.
    $yesNo = fn ($value) => $value === null ? null : ($value ? 'Yes' : 'No');
    $facts = [
        'Setting' => $setting,
        'Surface' => $venue->label('surface'),
        'Lines' => $venue->label('court_lines'),
        'Nets' => $yesNo($venue->nets),
        'Lights' => $yesNo($venue->lights),
        'Covered' => $yesNo($venue->covered),
        'Parking' => $yesNo($venue->parking),
        'Toilets' => $yesNo($venue->toilets),
        'Accessible' => $yesNo($venue->accessible),
    ];
    // The rarer ones only when we know.
    foreach (['changing_rooms', 'cafe_kiosk', 'paddle_hire'] as $key) {
        if ($venue->getAttribute($key) !== null) {
            $facts[Venue::FACILITIES[$key]] = $yesNo($venue->getAttribute($key));
        }
    }

    // Questions answered from the data; a question we can't answer isn't asked.
    $faqs = array_filter([
        $casualClub ? ['Can I play here if I’m not a club member?', $casualClub->booking_method === 'members_only'
            ? "{$casualClub->name} lists its sessions as members only. Ask the club about joining or a trial session."
            : "Yes. {$casualClub->name}’s sessions are open to non-members for {$dollars($casual)}."
                .($casualClub->booking_method ? ' '.match ($casualClub->booking_method) {
                    'walk_up' => 'Just turn up.',
                    'book_online' => 'Book your spot online before you go.',
                    'walk_up_or_book' => 'Turn up, or book online to be sure of a spot.',
                    default => 'Contact the club before you go.',
                } : '')] : null,
        $clubs->isNotEmpty() && $clubs->contains(fn (Club $c) => $c->beginners_welcome !== null) ? ['Is it good for beginners?', $beginners
            ? 'Yes. '.$listOf($clubs->where('beginners_welcome', true)->pluck('name')->all()).' '.($clubs->where('beginners_welcome', true)->count() > 1 ? 'welcome' : 'welcomes').' beginners'
                .($comeAndTry ? ', and '.$comeAndTry->name.' runs come and try sessions'.($comeAndTry->equipment_provided ? ' with paddles to borrow' : '') : '').'.'
            : 'The clubs here don’t list sessions for beginners. Ask them before you go, or see nearby venues.'] : null,
        $setting ? [$venue->indoor_outdoor === 'outdoor' ? 'Are the courts indoors?' : 'Are there outdoor courts?', match ($venue->indoor_outdoor) {
            'both' => 'Yes. There are indoor and outdoor courts here.',
            'indoor' => 'No. The courts here are indoors, so you can play in any weather.',
            default => 'No. The courts here are outdoors'.($venue->lights === true ? ', with lights for evening play.' : '.'),
        }] : null,
        ['Can I hire a court on my own?', match (true) {
            $free => 'You don’t need to. The courts are free to use when no one has booked them.',
            $hire !== null => "Yes, from {$hire} an hour.".($venue->phone ? ' Call the venue on '.$venue->phone.' to book.' : ' Contact the venue to book.'),
            default => 'The venue hasn’t told us its hire hours or prices yet. Contact the venue directly, or tell us if you know.',
        }],
        $venue->court_count ? ['How many courts are there?', $venue->court_count.' '.str('court')->plural($venue->court_count).($setting ? ', '.mb_strtolower($setting) : '').'. Every pickleball court is 13.41 by 6.10 metres.'] : null,
    ]);

    $crumbs = [['Home', route('home')]];
    foreach ($area?->trail() ?? [] as $step) {
        $crumbs[] = [$step->level() === 'australia' ? 'Play' : $step->name(), $step->url($keep)];
    }
    $crumbs[] = [$venue->name, $url];
@endphp

<x-site
    :title="$venue->meta_title ?: $venue->name.' pickleball courts'.($venue->suburb ? ', '.$venue->suburb : '')"
    :description="$venue->meta_description ?: 'Pickleball at '.$venue->name.($venue->suburb ? ', '.$venue->suburb : '').($venue->court_count ? ': '.$venue->court_count.' '.str('court')->plural($venue->court_count) : '').', facilities, prices and how to book.'"
    :canonical="$url" :noindex="$venue->status !== 'published'" :breadcrumbs="$crumbs" :schema="[\App\Support\Seo\Schema::venue($venue, $url)]" layout="venue">

    <x-block name="hero" label="Venue name and photo">
    {{-- Hero --}}
    <section class="bg-court text-white" aria-labelledby="venue-name">
        <div class="site-wrap pt-4 pb-7 sm:pt-7 sm:pb-10">
            <nav aria-label="Breadcrumb" class="text-sm leading-5 text-[#c9d8f4]">
                @foreach ($crumbs as [$label, $href])
                    @if ($loop->last)
                        <span aria-current="page">{{ $label }}</span>
                    @else
                        <a href="{{ $href }}" class="border-b border-white/40 text-white no-underline">{{ $label }}</a> <span aria-hidden="true">›</span>
                    @endif
                @endforeach
            </nav>
            <div class="mt-3 grid items-center gap-8 sm:mt-5 sm:gap-12 lg:grid-cols-[minmax(0,7fr)_minmax(0,5fr)]">
                <div>
                    <h1 id="venue-name" class="font-display text-3xl leading-[35px] font-bold text-balance sm:text-5xl sm:leading-[52px]">{{ $venue->name }}</h1>
                    <p class="mt-2 font-display text-base leading-[21px] font-semibold text-court-soft sm:text-[22px] sm:leading-7">
                        {{ $venue->label('venue_type') ? $venue->label('venue_type').' with p' : 'P' }}ickleball courts{{ $place ? ' in '.$place : '' }}{{ $venue->city && $venue->city !== $place ? ', '.$venue->city : '' }}
                    </p>
                    <div class="mt-4 flex flex-wrap gap-2">
                        @if ($setting) <span class="rounded-md border-2 border-white/60 px-2.5 py-0.5 font-bold">{{ $setting }}</span> @endif
                        @if ($venue->court_count) <span class="rounded-md border-2 border-white/60 px-2.5 py-0.5 font-bold">{{ $venue->court_count }} {{ str('court')->plural($venue->court_count) }}</span> @endif
                        @if ($beginners) <span class="rounded-md bg-gum px-2.5 py-1 font-bold text-navy">Beginners welcome</span> @endif
                        @if ($comeAndTry) <span class="rounded-md bg-gum px-2.5 py-1 font-bold text-navy">Come and try</span> @endif
                        @if ($free) <span class="rounded-md bg-gum px-2.5 py-1 font-bold text-navy">Free to use</span> @endif
                        @if ($drafts && $venue->status !== 'published') <span class="rounded-md bg-ball px-2.5 py-1 font-bold text-navy">Draft</span> @endif
                    </div>
                    <p class="mt-3.5 max-w-[38em] leading-6 text-court-soft sm:mt-[18px] sm:text-lg sm:leading-7">{{ $summary }}</p>
                    <p class="mt-3.5 text-sm text-[#c9d8f4]">
                        @if ($venue->source_url)
                            From <a href="{{ $venue->source_url }}" target="_blank" rel="noopener nofollow" class="text-white">{{ \Illuminate\Support\Str::before($short($venue->source_url), '/') }}</a> ·
                        @endif
                        @if ($venue->checked_at) Checked {{ $venue->checked_at->format('j M Y') }} · @endif
                        <a href="#tell-us" class="text-white">Report a mistake</a>
                    </p>
                </div>
                @if ($venue->photoUrl())
                    {{-- The venue's own picture takes the place of the drawn court. --}}
                    <img src="{{ $venue->photoUrl() }}" alt="{{ $venue->name }}" width="800" height="800"
                         class="aspect-square w-full max-w-60 rounded-[20px] border-4 border-white/20 object-cover lg:max-w-[22rem] lg:justify-self-end">
                @else
                <div class="hidden lg:block" aria-hidden="true">
                    <svg viewBox="0 0 360 240" class="block h-auto w-full"><rect x="6" y="6" width="348" height="228" rx="20" fill="#5DC293"/><rect x="34" y="34" width="292" height="172" rx="6" fill="#163B7A"/><g stroke="#fff" stroke-width="4"><line x1="180" y1="34" x2="180" y2="206"/><line x1="138" y1="34" x2="138" y2="206"/><line x1="222" y1="34" x2="222" y2="206"/><line x1="34" y1="120" x2="138" y2="120"/><line x1="222" y1="120" x2="326" y2="120"/></g><circle cx="276" cy="78" r="12" fill="#FFC93C"/></svg>
                </div>
                @endif
            </div>
        </div>
    </section>
    </x-block>

    <x-block name="glance" label="At a glance bar">
    {{-- At a glance: a contents bar --}}
    @if ($glance)
        <nav class="border-b border-line bg-white" aria-label="On this page">
            <div class="site-wrap venue-glance">
                @foreach ($glance as [$href, $kicker, $big, $small])
                    <a href="{{ $href }}" class="group">
                        <span class="font-display text-sm font-semibold tracking-[.09em] text-muted uppercase">{{ $kicker }}</span>
                        <b class="font-display text-[19px] leading-[24px] text-court group-hover:underline group-hover:underline-offset-4 sm:text-[22px] sm:leading-7">{{ $big }}</b>
                        <span class="text-sm leading-5 text-muted">{{ $small }}</span>
                    </a>
                @endforeach
            </div>
        </nav>
    @endif
    </x-block>

    <x-block name="main" label="Venue details and booking">
    <div class="pt-5 pb-8 sm:pt-10 sm:pb-12" x-data="{ bar: false, toast: '' }">
        <div class="site-wrap grid items-start gap-0 min-[1061px]:grid-cols-[minmax(0,1fr)_360px] min-[1061px]:gap-14">
            <div class="grid min-w-0 gap-9 sm:gap-12">

                {{-- Ways to play and who runs it --}}
                @if ($clubs->isNotEmpty() || $hire || $free || $venue->booking_url)
                    <section id="play" class="scroll-mt-24" aria-labelledby="play-h">
                        <h2 id="play-h" class="venue-h2">Ways to play here</h2>
                        <div class="mt-5 border-t-2 border-navy">
                            @if ($clubs->isNotEmpty())
                                <div class="venue-way">
                                    <h3>Join a club session</h3>
                                    <span class="text-muted">{{ $casual !== null ? 'Anyone, members or not.' : 'Through the club.' }}{{ $levelLabel ? ' '.$levelLabel.'.' : '' }}</span>
                                    <span><b class="block">{{ $casual !== null ? $dollars($casual).' casual' : 'Ask the club' }}</b><span class="text-muted">{{ $casualClub?->label('booking_method') ?? $club->label('booking_method') ?? 'See the club page' }}</span></span>
                                </div>
                            @endif
                            @if ($comeAndTry)
                                <div class="venue-way">
                                    <h3>Come and try</h3>
                                    <span class="text-muted">For people who have never played.{{ $comeAndTry->equipment_provided ? ' Paddles lent.' : '' }}</span>
                                    <span><b class="block">Dates set by the club</b><a class="site-link" href="{{ route('explore.club', [$comeAndTry, ...$keep]) }}">Ask the club</a></span>
                                </div>
                            @endif
                            @if ($hire || $venue->booking_url)
                                <div class="venue-way">
                                    <h3>Hire a court</h3>
                                    <span class="text-muted">Bring your own group of two to four.</span>
                                    <span><b class="block">{{ $hire ? 'From '.$hire.' an hour' : 'Prices not listed yet' }}</b>
                                        {{-- Court hire is the venue's own system, so no link out: players call them. --}}
                                        @if ($venue->phone) <a class="site-link" href="tel:{{ preg_replace('/[^0-9+]/', '', $venue->phone) }}">Call {{ $venue->phone }}</a> @else <span class="text-muted">Book with the venue</span> @endif
                                    </span>
                                </div>
                            @endif
                            @if ($free)
                                <div class="venue-way">
                                    <h3>Turn up and play</h3>
                                    <span class="text-muted">The courts are free when no one has booked them.</span>
                                    <span><b class="block">Free</b><span class="text-muted">Bring a paddle and balls</span></span>
                                </div>
                            @endif
                        </div>
                        @foreach ($clubs->take(3) as $each)
                            <div class="mt-5 grid grid-cols-[56px_minmax(0,1fr)] items-center gap-3 rounded-xl border border-line bg-white px-4 py-3.5 sm:grid-cols-[56px_minmax(0,1fr)_auto] sm:gap-4 sm:px-5 sm:py-4">
                                <span class="grid size-14 place-items-center rounded-full bg-court font-display text-lg font-bold text-white sm:text-xl" aria-hidden="true">{{ collect(preg_split('/\s+/', $each->name))->map(fn ($word) => mb_substr($word, 0, 1))->filter(fn ($l) => ctype_upper($l))->take(3)->implode('') ?: mb_substr($each->name, 0, 1) }}</span>
                                <div>
                                    <span class="text-sm text-muted">{{ $each->pivot->is_primary ? 'Sessions here are run by' : 'Also plays here' }}</span>
                                    <h3 class="font-display text-[19px] leading-[24px] font-bold sm:text-[22px] sm:leading-7">{{ $each->name }}</h3>
                                    @if ($each->beginners_welcome || $each->come_and_try || $each->coaching_available)
                                        <div class="mt-1.5 flex flex-wrap gap-1.5">
                                            @foreach (['beginners_welcome', 'come_and_try', 'coaching_available'] as $feature)
                                                @if ($each->{$feature}) <span class="rounded-md bg-gum px-2 py-0.5 text-sm font-bold text-navy">{{ Club::FEATURES[$feature] }}</span> @endif
                                            @endforeach
                                        </div>
                                    @endif
                                </div>
                                <a class="site-btn-outline col-span-2 sm:col-span-1" href="{{ route('explore.club', [$each, ...$keep]) }}">See club page</a>
                            </div>
                        @endforeach
                    </section>
                @endif

                {{-- Sessions this week --}}
                @if ($sessions->isNotEmpty())
                    @php
                        $rows = $upcoming->where('past', false)->values();
                        $severalClubs = $sessions->pluck('club_id')->unique()->count() > 1;
                        $settingOf = fn ($session) => $session->setting ?? (in_array($venue->indoor_outdoor, ['indoor', 'outdoor']) ? $venue->indoor_outdoor : null);
                        $dayLabel = fn ($row) => match ($row->day) { 0 => 'Today', 1 => 'Tomorrow', default => $row->date->format('D') };
                        $priceOf = fn ($session) => $session->casual_cents ?? $session->club?->casual_fee_cents;
                        // Week chart: 6am to 10pm.
                        [$from, $to] = [360, 1320];
                        $at = fn (int $minute) => max(0, min(100, ($minute - $from) / ($to - $from) * 100));
                        $nowMinute = $now->hour * 60 + $now->minute;
                    @endphp
                    <section id="sessions" class="scroll-mt-24" aria-labelledby="sessions-h"
                        x-data="{ tab: 'next', level: 'any', rows: @js($rows->map(fn ($row) => $row->session->levelKeys())->all()),
                            get visible() { return this.rows.map((levels, i) => [levels, i]).filter(([levels]) => this.level === 'any' || levels.includes(this.level)).slice(0, 6).map(([, i]) => i) } }">
                        <h2 id="sessions-h" class="venue-h2">Sessions here this week</h2>

                        <div class="mt-5 grid gap-2">
                            <span class="font-bold">Show sessions for</span>
                            <div class="grid grid-cols-3 items-end gap-x-1 gap-y-2.5 sm:grid-cols-[auto_repeat(5,minmax(0,1fr))]" role="group" aria-label="Level">
                                @foreach (['any' => ['Any level', '#0F1B2D'], ...collect(Club::LEVELS)->mapWithKeys(fn ($name, $key) => [$key => [$name, $levelColours[$key]]])->all()] as $key => [$name, $colour])
                                    <button type="button" class="grid gap-1.5 text-left {{ $key === 'any' ? 'pr-3' : '' }}" style="--c: {{ $colour }}" @click="level = @js($key)" :aria-pressed="(level === @js($key)).toString()">
                                        <span class="block rounded-sm bg-(--c) transition-all" :class="level === @js($key) ? 'h-4 opacity-100' : 'h-2.5 opacity-25'"></span>
                                        <span class="text-sm leading-[18px] font-bold" :class="level === @js($key) && 'text-(--c)'">{{ $name }}</span>
                                    </button>
                                @endforeach
                            </div>
                        </div>

                        <div class="mt-6 flex flex-wrap items-end justify-between gap-2 border-b-2 border-line">
                            <div role="tablist" aria-label="Session view" class="flex">
                                @foreach (['next' => 'Next sessions', 'week' => 'Week at a glance'] as $key => $label)
                                    <button type="button" role="tab" id="tab-{{ $key }}" aria-controls="panel-{{ $key }}" @click="tab = @js($key)" :aria-selected="(tab === @js($key)).toString()"
                                        class="-mb-0.5 mr-4 border-b-4 py-2.5 pr-0 font-display text-base font-bold sm:pr-4 sm:text-[22px]"
                                        :class="tab === @js($key) ? 'border-court text-court' : 'border-transparent text-muted'">{{ $label }}</button>
                                @endforeach
                            </div>
                            @if ($club)
                                <a class="site-link pb-2.5" href="{{ route('explore.club', [$club, ...$keep]) }}">{{ $club->name }}’s page</a>
                            @endif
                        </div>

                        {{-- Next sessions --}}
                        <div id="panel-next" role="tabpanel" aria-labelledby="tab-next" x-show="tab === 'next'">
                            @foreach ($rows as $i => $row)
                                @php($s = $row->session)
                                @php($where = $settingOf($s))
                                @php($link = $s->bookingUrl($row->date))
                                <div class="venue-srow" x-show="visible.includes({{ $i }})" :class="visible[0] === {{ $i }} && 'venue-srow-first'">
                                    <div class="text-center leading-none">
                                        <b class="block font-display text-[26px] leading-[29px] tabular-nums sm:text-[32px] sm:leading-9">{{ $row->date->day }}</b>
                                        <span class="text-sm font-bold text-muted">{{ $dayLabel($row) }}</span>
                                    </div>
                                    <div class="min-w-0">
                                        <div class="font-display text-[19px] leading-[24px] font-bold tabular-nums sm:text-[22px] sm:leading-7">{{ $s->timeRange() }}</div>
                                        <div class="text-sm leading-5 text-muted">
                                            <i class="mr-1.5 inline-block size-2.5 rounded-sm" style="background: {{ $where === 'outdoor' ? 'var(--color-gum)' : ($where === 'indoor' ? 'var(--color-court)' : 'var(--color-line-strong)') }}"></i>{{ collect([$s->name, $where ? ClubSession::SETTINGS[$where] : null, $s->levelLabel(), $severalClubs ? $s->club?->name : null])->filter()->implode(' · ') }}
                                            @if ($priceOf($s) !== null) <span class="sm:hidden">· {{ ClubSession::dollars($priceOf($s)) }}</span> @endif
                                        </div>
                                    </div>
                                    <div class="hidden font-display text-[24px] font-bold tabular-nums sm:block sm:text-[28px]">{{ ClubSession::dollars($priceOf($s)) }}</div>
                                    <div>
                                        @if ($link)
                                            <a class="site-btn-primary min-h-10 px-3.5 sm:min-h-11 sm:px-[18px]" href="{{ $link }}">Book</a>
                                        @elseif ($s->club)
                                            <a class="site-btn-outline min-h-10 px-3.5 sm:min-h-11" href="{{ route('explore.club', [$s->club, ...$keep]) }}">Details</a>
                                        @endif
                                    </div>
                                </div>
                            @endforeach
                            <p class="py-5 text-muted" x-show="visible.length === 0" x-cloak>
                                No sessions at this level here in the next two weeks. Try another level{{ $nearby->isNotEmpty() ? ', or see the venues nearby below' : '' }}.
                            </p>
                        </div>

                        {{-- Week at a glance: a booking sheet from 6am to 10pm --}}
                        <div id="panel-week" role="tabpanel" aria-labelledby="tab-week" x-show="tab === 'week'" x-cloak>
                            <div class="mt-3 grid grid-cols-[52px_minmax(0,1fr)] sm:grid-cols-[76px_minmax(0,1fr)]">
                                <div></div>
                                <div class="relative h-[26px] border-b-[1.5px] border-line-strong">
                                    @foreach ([6, 8, 10, 12, 14, 16, 18, 20, 22] as $hour)
                                        <span class="absolute top-0 -translate-x-1/2 text-sm whitespace-nowrap text-muted" style="left: {{ min(96, max(4, $at($hour * 60))) }}%">{{ ClubSession::clock($hour * 60) }}</span>
                                    @endforeach
                                </div>
                                @foreach (range(0, 6) as $day)
                                    @php($date = $now->startOfDay()->addDays($day))
                                    <div @class(['flex flex-col justify-center border-b border-line text-sm leading-[18px] text-muted', 'bg-ball-soft' => $day === 0])>
                                        <b class="text-base text-navy">{{ $day === 0 ? 'Today' : $date->format('D') }}</b>{{ $date->format('j M') }}
                                    </div>
                                    <div @class(['venue-week-row relative h-[50px] border-b border-line', 'bg-ball-soft' => $day === 0])>
                                        @foreach ($upcoming->where('day', $day) as $row)
                                            @php($where = $settingOf($row->session))
                                            <span @class(['absolute top-[7px] bottom-[7px] flex items-center overflow-hidden rounded-md px-1 text-[12.5px] leading-4 font-bold whitespace-nowrap sm:px-2 sm:text-sm',
                                                    'bg-gum text-navy' => $where === 'outdoor', 'bg-court text-white' => $where !== 'outdoor', 'opacity-35' => $row->past])
                                                style="left: {{ $at($row->session->startMinute()) }}%; width: {{ $at($row->session->endMinute()) - $at($row->session->startMinute()) }}%"
                                                title="{{ $row->session->timeRange() }}{{ $row->session->name ? ', '.$row->session->name : '' }}">{{ ClubSession::clock($row->session->startMinute()) }}</span>
                                        @endforeach
                                        @if ($day === 0 && $nowMinute > $from && $nowMinute < $to)
                                            <span class="absolute -top-[26px] bottom-0 border-l-2 border-dashed border-navy" style="left: {{ $at($nowMinute) }}%">
                                                <span class="absolute top-[3px] left-1 rounded-[3px] bg-navy px-[5px] text-[12.5px] leading-[18px] font-bold text-white">Now</span>
                                            </span>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                            <p class="mt-3 flex flex-wrap gap-x-5 gap-y-1 text-sm text-muted">
                                <span><i class="mr-1.5 inline-block size-2.5 rounded-sm bg-court"></i>Indoor courts</span>
                                <span><i class="mr-1.5 inline-block size-2.5 rounded-sm bg-gum"></i>Outdoor courts</span>
                            </p>
                        </div>

                        <p class="mt-4 flex flex-wrap gap-x-6 gap-y-1.5 text-muted">
                            <b class="text-navy">Court hire hours</b>
                            @if ($venue->opening_hours_text)
                                <span class="text-navy">{{ $venue->opening_hours_text }}</span>
                            @else
                                <span>The venue hasn’t listed them yet. <a class="site-link" href="#tell-us">Know them? Add them</a></span>
                            @endif
                        </p>
                    </section>

                {{-- No session records yet: the days each club's timetable names --}}
                @elseif ($days || $clubs->contains(fn (Club $c) => filled($c->session_times_text)) || $venue->opening_hours_text)
                    <section id="sessions" class="scroll-mt-24" aria-labelledby="sessions-h">
                        <h2 id="sessions-h" class="venue-h2">When people play here</h2>
                        @foreach ($clubs as $each)
                            @continue(blank($each->session_times_text) && $clubDays[$each->id] === [])
                            <div class="mt-5 border-t-2 border-line pt-4">
                                <h3 class="font-display text-[19px] leading-[24px] font-bold sm:text-[22px] sm:leading-7">{{ $each->name }}</h3>
                                @if ($clubDays[$each->id])
                                    <ol class="mt-3 grid grid-cols-7 gap-1" aria-label="Days {{ $each->name }} plays">
                                        @foreach ($week as $day)
                                            @php($on = in_array($day, $clubDays[$each->id]))
                                            <li @class(['rounded-md py-2 text-center font-bold', 'bg-court text-white' => $on, 'bg-white text-line-strong ring-1 ring-line' => ! $on])>
                                                {{ $day }}<span class="sr-only">{{ $on ? ': plays' : ': no session' }}</span>
                                            </li>
                                        @endforeach
                                    </ol>
                                @endif
                                @if ($each->session_times_text)
                                    <p class="mt-3 max-w-[40em] text-muted">{{ $each->session_times_text }}</p>
                                @endif
                            </div>
                        @endforeach
                        <p class="mt-4 flex flex-wrap gap-x-6 gap-y-1.5 text-muted">
                            <b class="text-navy">Venue hours</b>
                            @if ($venue->opening_hours_text)
                                <span class="text-navy">{{ $venue->opening_hours_text }}</span>
                            @else
                                <span>The venue hasn’t listed them yet. <a class="site-link" href="#tell-us">Know them? Add them</a></span>
                            @endif
                        </p>
                    </section>
                @endif

                {{-- Prices and booking --}}
                @if ($casual !== null || $hire || $free || $clubs->contains(fn (Club $c) => $c->membership_fee_cents !== null) || $venue->price_notes)
                    <section id="prices" class="scroll-mt-24" aria-labelledby="prices-h">
                        <h2 id="prices-h" class="venue-h2">Prices and booking</h2>
                        <div class="mt-5 grid border-t-2 border-navy sm:grid-cols-2">
                            @if ($club)
                                @php($feeClub = $casualClub ?? $club)
                                <div class="grid content-start gap-2 py-4 sm:py-5 sm:pr-6">
                                    <span class="font-bold">Play in a club session</span>
                                    <span class="font-display text-[30px] leading-[33px] font-bold sm:text-5xl sm:leading-[52px]">{{ $casual !== null ? $dollars($casual) : '–' }}<small class="ml-2 font-read text-base font-normal text-muted">{{ $casual !== null ? 'a session' : 'casual fee not listed' }}</small></span>
                                    <dl class="venue-kv">
                                        @if ($feeClub->membership_fee_cents !== null) <div><dt>{{ $feeClub->name }} membership</dt><dd>{{ $dollars($feeClub->membership_fee_cents) }} a year</dd></div> @endif
                                        @if ($feeClub->booking_method) <div><dt>Booking</dt><dd>{{ $feeClub->label('booking_method') }}</dd></div> @endif
                                    </dl>
                                    @if ($feeClub->membership_notes) <p class="text-sm text-muted">{{ $feeClub->membership_notes }}</p> @endif
                                </div>
                            @endif
                            <div @class(['grid content-start gap-2 py-4 sm:py-5', 'border-t border-line sm:border-t-0 sm:border-l sm:pl-6' => $club])>
                                <span class="font-bold">{{ $free ? 'Use the courts' : 'Hire a court' }}</span>
                                <span class="font-display text-[30px] leading-[33px] font-bold sm:text-5xl sm:leading-[52px]">{{ $free ? 'Free' : ($hire ?? '–') }}<small class="ml-2 font-read text-base font-normal text-muted">{{ $free ? 'to use' : ($hire ? 'an hour' : 'not listed yet') }}</small></span>
                                <dl class="venue-kv">
                                    <div><dt>Booking</dt><dd @class(['venue-unknown' => $venue->booking_required === null])>{{ $venue->booking_required === null ? 'Not confirmed' : ($venue->booking_required ? 'Required' : 'Not needed') }}</dd></div>
                                    <div><dt>Paddle hire</dt><dd @class(['venue-unknown' => $venue->paddle_hire === null])>{{ $yesNo($venue->paddle_hire) ?? 'Not confirmed' }}</dd></div>
                                </dl>
                            </div>
                        </div>
                        @if ($venue->price_notes) <p class="mt-2.5 text-muted">{{ $venue->price_notes }}</p> @endif
                    </section>
                @endif
            </div>

            {{-- The rail: what you need to go and play --}}
            <aside class="-order-1 mb-8 min-[1061px]:sticky min-[1061px]:top-24 min-[1061px]:order-none min-[1061px]:mb-0" aria-label="Plan your visit" x-ref="rail"
                x-init="'IntersectionObserver' in window && new IntersectionObserver(([e]) => bar = ! e.isIntersecting && e.boundingClientRect.top < 0).observe($el)">
                <div class="overflow-hidden rounded-xl border border-line bg-white">
                    <div class="grid gap-3 px-4 pt-[18px] pb-3.5 sm:gap-3.5 sm:px-[22px] sm:pt-[22px] sm:pb-[18px]">
                    @if ($next)
                        {{-- One-line php only from here down: Blade pairs a one-liner above with the next block's end and swallows what's between. --}}
                        @php($ns = $next->session)
                        @php($nsPrice = $ns->casual_cents ?? $ns->club?->casual_fee_cents)
                        @php($nsWhere = $settingOf($ns))
                        @php($nsLevels = $ns->levelKeys())
                        <span class="font-display text-[15px] font-semibold tracking-[.09em] text-muted uppercase">Next session here</span>
                        <span class="-mt-1.5 text-base font-bold sm:text-lg">{{ ['Today, ', 'Tomorrow, '][$next->day] ?? '' }}{{ $next->date->format('l j F') }}</span>
                        <span class="font-display text-[30px] leading-[33px] font-bold text-court tabular-nums sm:text-5xl sm:leading-[48px]">{{ ClubSession::clock($ns->startMinute()) }}<span class="ml-1.5 text-[24px] font-semibold text-muted sm:text-[28px]">to {{ ClubSession::clock($ns->endMinute()) }}</span></span>
                        <p>
                            {{ $ns->name ?: 'Club session' }}@if ($ns->club), run by <a class="site-link text-navy underline underline-offset-4" href="{{ route('explore.club', [$ns->club, ...$keep]) }}">{{ $ns->club->name }}</a>@endif.
                            @if ($nsWhere) {{ ClubSession::SETTINGS[$nsWhere] }}. @endif
                        </p>
                        <div class="grid gap-1.5" aria-label="Level range: {{ $ns->levelLabel() }}">
                            <div class="flex justify-between gap-2 font-bold">
                                <span>{{ $ns->suitsAll() ? 'All levels' : $ns->levelLabel() }}</span>
                                @if ($ns->dupr_min || $ns->dupr_max)
                                    <span class="text-sm font-normal text-muted">DUPR {{ $ns->dupr_min ? number_format($ns->dupr_min, 1) : '' }}{{ $ns->dupr_min && $ns->dupr_max ? ' to ' : ($ns->dupr_max ? 'up to ' : '+') }}{{ $ns->dupr_max ? rtrim(rtrim(number_format($ns->dupr_max, 2), '0'), '.') : '' }}</span>
                                @endif
                            </div>
                            <div class="grid h-2.5 grid-cols-5 gap-[3px]">
                                @foreach ($levelColours as $level => $colour)
                                    <i class="rounded-sm" style="background: {{ in_array($level, $nsLevels) ? $colour : 'var(--color-line)' }}"></i>
                                @endforeach
                            </div>
                            {{-- Where each level starts on the DUPR scale. --}}
                            <div class="grid grid-cols-5 text-sm text-muted tabular-nums"><span>New</span><span>2.0</span><span>3.0</span><span>3.5</span><span>4.25</span></div>
                        </div>
                        @if ($ns->capacity)
                            <p class="flex items-center gap-2.5"><x-icon name="users" class="size-5 text-court" /> <span>Up to <b>{{ $ns->capacity }}</b> players</span></p>
                        @endif
                        @if ($nsPrice !== null)
                            <div class="flex flex-wrap items-baseline gap-2.5 border-t border-line pt-3">
                                <b class="font-display text-[26px] leading-[29px] tabular-nums sm:text-[32px] sm:leading-9">{{ ClubSession::dollars($nsPrice) }}</b>
                                <span class="text-muted">casual{{ $ns->member_cents !== null ? ' · '.ClubSession::dollars($ns->member_cents).' for members' : '' }}</span>
                            </div>
                        @endif
                        @if ($book)
                            <a class="site-btn-ball min-h-14 w-full text-base sm:text-lg" href="{{ $book[0] }}">{{ $book[1] }}</a>
                        @elseif ($ns->club)
                            <a class="site-btn-primary min-h-12 w-full text-base sm:text-lg" href="{{ route('explore.club', [$ns->club, ...$keep]) }}">Contact the club</a>
                        @endif
                        <p class="text-center font-bold"><a class="site-link" href="#sessions">See all {{ $sessions->count() }} {{ str('session')->plural($sessions->count()) }} here</a></p>
                    @else
                        <span class="font-display text-[15px] font-semibold tracking-[.09em] text-muted uppercase">Play here</span>
                        @if ($casual !== null)
                            <span class="font-display text-[30px] leading-[33px] font-bold text-court sm:text-5xl sm:leading-[48px]">{{ $dollars($casual) }}<span class="ml-1.5 text-[24px] font-semibold text-muted sm:text-[28px]">a session</span></span>
                        @elseif ($hire || $free)
                            <span class="font-display text-[30px] leading-[33px] font-bold text-court sm:text-5xl sm:leading-[48px]">{{ $free ? 'Free' : $hire }}<span class="ml-1.5 text-[24px] font-semibold text-muted sm:text-[28px]">{{ $free ? 'to use' : 'an hour' }}</span></span>
                        @elseif ($venue->court_count)
                            <span class="font-display text-[30px] leading-[33px] font-bold text-court sm:text-5xl sm:leading-[48px]">{{ $venue->court_count }}<span class="ml-1.5 text-[24px] font-semibold text-muted sm:text-[28px]">{{ str('court')->plural($venue->court_count) }}</span></span>
                        @endif
                        <p>
                            {{ $setting ? $setting.' courts' : 'Pickleball courts' }}@if ($club), {{ $club->pivot->is_primary ? 'run by' : 'played by' }} <a class="site-link text-navy" href="{{ route('explore.club', [$club, ...$keep]) }}">{{ $club->name }}</a>@endif.
                        </p>

                        @if ($days)
                            <ol class="grid grid-cols-7 gap-1 text-center text-sm font-bold" aria-label="Days with sessions">
                                @foreach ($week as $day)
                                    <li @class(['rounded py-1', 'bg-court text-white' => in_array($day, $days), 'bg-surface text-line-strong' => ! in_array($day, $days)])>{{ mb_substr($day, 0, 2) }}<span class="sr-only">{{ in_array($day, $days) ? ', sessions' : ', none' }}</span></li>
                                @endforeach
                            </ol>
                        @endif

                        @if ($levelLabel)
                            <div class="grid gap-1.5" aria-label="Levels: {{ $levelLabel }}">
                                <div class="flex justify-between gap-2 font-bold"><span>{{ $levelLabel }}</span></div>
                                <div class="grid h-2.5 grid-cols-5 gap-[3px]">
                                    @foreach ($levelColours as $level => $colour)
                                        <i class="rounded-sm" style="background: {{ in_array($level, $levels) ? $colour : 'var(--color-line)' }}"></i>
                                    @endforeach
                                </div>
                                <div class="grid grid-cols-5 text-sm text-muted">@foreach (Club::LEVELS as $name) <span>{{ $name === 'Intermediate' ? 'Inter.' : $name }}</span> @endforeach</div>
                            </div>
                        @endif

                        @if ($book)
                            <a class="site-btn-ball min-h-14 w-full text-base sm:text-lg" href="{{ $book[0] }}">{{ $book[1] }}</a>
                        @elseif ($club)
                            <a class="site-btn-primary min-h-12 w-full text-base sm:text-lg" href="{{ route('explore.club', [$club, ...$keep]) }}">Contact the club</a>
                        @endif
                        @if ($days || $club?->session_times_text)
                            <p class="text-center font-bold"><a class="site-link" href="#sessions">When people play here</a></p>
                        @endif
                    @endif
                    </div>
                    @php($actions = array_filter(['dir' => $venue->mapUrl(), 'share' => true, 'call' => $phone, 'web' => $website]))
                    <div class="grid border-t border-line" style="grid-template-columns: repeat({{ count($actions) }}, minmax(0, 1fr))" role="group" aria-label="Venue actions">
                        @isset($actions['dir'])
                            <a href="{{ $actions['dir'] }}" target="_blank" rel="noopener" class="venue-action"><x-icon name="map-pin" class="size-6" />Directions</a>
                        @endisset
                        <button type="button" class="venue-action"
                            @click="navigator.share ? navigator.share({ title: @js($venue->name), url: @js($url) }).catch(() => {}) : navigator.clipboard.writeText(@js($url)).then(() => toast = 'Link copied. Paste it to share {{ $venue->name }}.')">
                            <svg viewBox="0 0 24 24" class="size-6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><path d="M8.6 13.5l6.8 4M15.4 6.5l-6.8 4"/></svg>Share
                        </button>
                        @isset($actions['call'])
                            <a href="tel:{{ preg_replace('/[^\d+]/', '', $phone) }}" class="venue-action"><x-icon name="phone" class="size-6" />Call</a>
                        @endisset
                        @isset($actions['web'])
                            <a href="{{ $website }}" target="_blank" rel="noopener" class="venue-action"><x-icon name="globe" class="size-6" />Website</a>
                        @endisset
                    </div>
                    <p class="min-h-5 px-3 pb-2.5 text-center text-sm text-muted" aria-live="polite" x-text="toast"></p>
                </div>
            </aside>
        </div>

        {{-- Phones: a Book bar once the rail scrolls away --}}
        @if ($book)
            <div class="fixed inset-x-0 bottom-0 z-20 flex items-center justify-between gap-3 bg-navy px-4 pt-2.5 pb-[calc(10px+env(safe-area-inset-bottom,0px))] text-white transition-transform duration-200 min-[1061px]:hidden"
                style="transform: translateY(110%)" :style="bar ? 'transform: none' : 'transform: translateY(110%)'" :aria-hidden="(! bar).toString()">
                <span><b class="font-display text-lg sm:text-xl">{{ $next ? (['Today', 'Tomorrow'][$next->day] ?? $next->date->format('D')).' '.ClubSession::clock($next->session->startMinute()) : $venue->name }}</b><br><span class="text-sm text-line">{{ ($nsPrice ?? null) !== null ? ClubSession::dollars($nsPrice).' casual' : ($casual !== null ? $dollars($casual).' casual' : ($hire ? $hire.' an hour' : ($setting ?? ''))) }}</span></span>
                <a class="site-btn-ball min-h-11 shrink-0" href="{{ $book[0] }}">{{ $book[1] }}</a>
            </div>
        @endif
    </div>
    </x-block>

    <x-block name="courts" label="The courts">
    {{-- The courts --}}
    <section class="border-t border-line bg-white py-8 sm:py-12" aria-labelledby="courts-h">
        <div class="site-wrap">
            <h2 id="courts-h" class="venue-h2">The courts</h2>
            <div class="mt-5 grid items-start gap-8 md:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)]">
                <div>
                    @php($surface = $venue->label('surface'))
                    @php($lines = $venue->label('court_lines'))
                    <svg viewBox="0 0 590 330" role="img" class="block h-auto w-full" aria-label="Plan of a regulation pickleball court, 13.41 by 6.10 metres, with a 2.13 metre kitchen each side of the net">
                        <rect x="58" y="50" width="442" height="223" rx="6" fill="#5DC293"/>
                        <rect x="78" y="70" width="402.3" height="183" fill="#1F4FA3"/>
                        <rect x="215.25" y="70" width="127.8" height="183" fill="#fff" opacity=".1"/>
                        <g stroke="#fff" stroke-width="3" fill="none"><rect x="78" y="70" width="402.3" height="183"/><line x1="215.25" y1="70" x2="215.25" y2="253"/><line x1="343.05" y1="70" x2="343.05" y2="253"/><line x1="78" y1="161.5" x2="215.25" y2="161.5"/><line x1="343.05" y1="161.5" x2="480.3" y2="161.5"/></g>
                        <line x1="279.15" y1="62" x2="279.15" y2="261" stroke="#0F1B2D" stroke-width="5"/>
                        <g font-family="Atkinson Hyperlegible,sans-serif" font-size="14" fill="#4A5872">
                            <line x1="78" y1="296" x2="480.3" y2="296" stroke="#6F81A0" stroke-width="1.5"/><line x1="78" y1="289" x2="78" y2="303" stroke="#6F81A0" stroke-width="1.5"/><line x1="480.3" y1="289" x2="480.3" y2="303" stroke="#6F81A0" stroke-width="1.5"/>
                            <text x="279" y="318" text-anchor="middle">13.41 m (44 ft)</text>
                            <line x1="512" y1="70" x2="512" y2="253" stroke="#6F81A0" stroke-width="1.5"/><line x1="505" y1="70" x2="519" y2="70" stroke="#6F81A0" stroke-width="1.5"/><line x1="505" y1="253" x2="519" y2="253" stroke="#6F81A0" stroke-width="1.5"/>
                            <text x="524" y="166">6.10 m</text>
                            <text x="279" y="40" text-anchor="middle" font-weight="700" fill="#0F1B2D">Kitchen: 2.13 m each side of the net</text>
                            <line x1="215.25" y1="46" x2="343.05" y2="46" stroke="#0F1B2D" stroke-width="1.5"/>
                            <line x1="140" y1="120" x2="22" y2="20" stroke="{{ $surface ? '#6F81A0' : '#B45309' }}" stroke-width="1.5" @if (! $surface) stroke-dasharray="4 3" @endif/><circle cx="140" cy="120" r="4" fill="{{ $surface ? '#6F81A0' : '#B45309' }}"/>
                            <text x="4" y="14" fill="{{ $surface ? '#0F1B2D' : '#B45309' }}" font-weight="700">Surface: {{ $surface ? mb_strtolower($surface) : 'not confirmed' }}</text>
                            <line x1="430" y1="70" x2="520" y2="20" stroke="{{ $lines ? '#6F81A0' : '#B45309' }}" stroke-width="1.5" @if (! $lines) stroke-dasharray="4 3" @endif/><circle cx="430" cy="70" r="4" fill="{{ $lines ? '#6F81A0' : '#B45309' }}"/>
                            <text x="586" y="14" fill="{{ $lines ? '#0F1B2D' : '#B45309' }}" font-weight="700" text-anchor="end">Lines: {{ $lines ? \Illuminate\Support\Str::before(mb_strtolower($lines), ' (') : 'not confirmed' }}</text>
                        </g>
                    </svg>
                    <p class="mt-1.5 text-sm text-muted">Every court is 13.41 by 6.10 m.@if (! $surface || ! $lines) Dashed orange lines are details the venue hasn’t confirmed.@endif</p>
                </div>
                <div>
                    <div class="flex items-baseline gap-3">
                        <b class="font-display text-[30px] leading-[33px] sm:text-5xl sm:leading-[52px]">{{ $venue->court_count ?? '?' }}</b>
                        <span class="text-muted">{{ $venue->court_count ? str('court')->plural($venue->court_count) : 'courts, number not confirmed' }}{{ $setting && $venue->court_count ? ', '.mb_strtolower($setting) : '' }}</span>
                    </div>
                    <dl class="venue-facts mt-3.5 border-t border-line">
                        @foreach ($facts as $label => $value)
                            <div><dt>{{ $label }}</dt><dd @class(['venue-unknown' => $value === null])>{{ $value ?? 'Not confirmed' }}</dd></div>
                        @endforeach
                    </dl>
                    @if (in_array(null, $facts, true))
                        <p class="mt-1.5 text-sm"><a class="site-link" href="#tell-us">Know this venue? Fill the gaps</a></p>
                    @endif
                </div>
            </div>
        </div>
    </section>
    </x-block>

    <x-block name="getting" label="Getting there">
    {{-- Getting there --}}
    <section id="getting" class="scroll-mt-24 border-t border-line py-8 sm:py-12" aria-labelledby="getting-h">
        <div class="site-wrap">
            <h2 id="getting-h" class="venue-h2">Getting there</h2>
            <div class="mt-5 grid items-start gap-7 md:grid-cols-[minmax(0,1.2fr)_minmax(0,1fr)]">
                @if ($venue->latitude !== null && $venue->longitude !== null)
                    {{-- Drawn by Leaflet once it scrolls into view, so it doesn't slow the page down. --}}
                    <div class="relative isolate h-[200px] overflow-hidden rounded-xl border border-line bg-[#e9edf3] sm:h-[300px]" x-data="venueMap(@js([[
                        'lat' => (float) $venue->latitude,
                        'lng' => (float) $venue->longitude,
                        'name' => $venue->name,
                        'suburb' => $venue->fullAddress(),
                        'url' => $venue->mapUrl() ?: $url,
                        'club' => $clubs->isNotEmpty(),
                        'action' => $venue->mapUrl() ? 'Directions' : null,
                        'external' => (bool) $venue->mapUrl(),
                    ]]), { zoom: 16 })">
                        <div x-ref="map" class="absolute inset-0 z-0" role="region" aria-label="Map of {{ $venue->name }}"></div>
                        <p x-show="! ready && ! failed" class="absolute inset-0 grid place-items-center text-muted">Loading map…</p>
                        <p x-show="failed" x-cloak class="absolute inset-0 grid place-items-center text-muted">The map couldn’t load.</p>
                    </div>
                @endif
                <div>
                    <p class="font-display text-[19px] leading-[24px] font-bold sm:text-[22px] sm:leading-7">
                        @if ($venue->street_address) {{ $venue->street_address }}<br> @endif
                        {{ collect([$venue->suburb, trim("{$venue->state} {$venue->postcode}")])->filter()->implode(' ') }}
                    </p>
                    <p class="sr-only">{{ $venue->fullAddress() }}</p>
                    @if ($venue->mapUrl())
                        <a class="site-btn-outline mt-3" href="{{ $venue->mapUrl() }}" target="_blank" rel="noopener">Get directions <x-icon name="external-link" class="size-4" /></a>
                    @endif
                    <dl class="venue-kv mt-3.5">
                        <div><dt>Parking</dt><dd @class(['venue-unknown' => $venue->parking === null])>{{ $yesNo($venue->parking) ?? 'Not confirmed' }}</dd></div>
                        @if ($phone)
                            <div><dt>Phone</dt><dd><a class="site-link" href="tel:{{ preg_replace('/[^\d+]/', '', $phone) }}">{{ $venue->phone ? '' : 'Club: ' }}{{ $phone }}</a></dd></div>
                        @endif
                        @if ($website)
                            <div><dt>Website</dt><dd class="min-w-0 break-all"><a class="site-link" href="{{ $website }}" target="_blank" rel="noopener">{{ $short($website) }}</a></dd></div>
                        @endif
                    </dl>
                    <x-site.area-trail :listing="$venue" :query="$keep" class="mt-3.5" />
                    <p class="mt-2.5 text-sm text-muted">
                        @if ($venue->checked_at) Checked {{ $venue->checked_at->format('j M Y') }} · @endif
                        <a class="site-link" href="#tell-us">Report a mistake</a>
                    </p>
                </div>
            </div>
            <x-site.claim-box :listing="$venue" kind="venue" class="mt-8 sm:mt-10" />
        </div>
    </section>
    </x-block>

    <x-block name="nearby" label="Nearby venues">
    {{-- Nearby --}}
    @if ($nearby->isNotEmpty())
        <section class="border-t border-line bg-white py-8 sm:py-12" aria-labelledby="nearby-h">
            <div class="site-wrap">
                <div class="flex flex-wrap items-baseline justify-between gap-3">
                    <h2 id="nearby-h" class="venue-h2 text-court">Other pickleball venues near {{ $place ?? $venue->name }}</h2>
                    @if ($area)
                        <a class="site-link" href="{{ ($area->parent() && $area->level() === 'suburb' ? $area->parent() : $area)->url($keep) }}">See all venues ›</a>
                    @endif
                </div>
                <div class="venue-near mt-5">
                    <p class="venue-near-from">From {{ $venue->name }}</p>
                    <div class="venue-near-line" style="--n: {{ $nearby->count() }}">
                        <span class="venue-near-home"></span>
                        @foreach ($nearby as $other)
                            <span class="venue-near-mark"><b>{{ number_format($other->distanceKm(), 1) }} km</b><i></i></span>
                        @endforeach
                    </div>
                    <div class="venue-near-cards" style="--n: {{ $nearby->count() }}">
                        @foreach ($nearby as $other)
                            <a class="venue-near-card" href="{{ route('explore.venue', [$other, ...$keep]) }}">
                                <span class="venue-near-art" aria-hidden="true">
                                    <svg viewBox="0 0 160 90" preserveAspectRatio="xMidYMid slice"><rect width="160" height="90" fill="#5DC293"/><rect x="18" y="14" width="124" height="62" rx="3" fill="#163B7A"/><g stroke="#fff" stroke-width="2"><line x1="80" y1="14" x2="80" y2="76"/><line x1="60" y1="14" x2="60" y2="76"/><line x1="100" y1="14" x2="100" y2="76"/><line x1="18" y1="45" x2="60" y2="45"/><line x1="100" y1="45" x2="142" y2="45"/></g></svg>
                                </span>
                                <span class="grid content-start gap-1.5 p-[18px]">
                                    <h3 class="font-display text-[19px] leading-[24px] font-bold sm:text-[22px] sm:leading-7">{{ $other->name }}</h3>
                                    <span class="text-muted">{{ collect([$other->suburb ? trim($other->suburb.' '.$other->postcode) : null, ['indoor' => 'Indoor', 'outdoor' => 'Outdoor', 'both' => 'Indoor and outdoor'][$other->indoor_outdoor] ?? null])->filter()->implode(' · ') }}</span>
                                    <span class="venue-near-km text-muted">{{ number_format($other->distanceKm(), 1) }} km away</span>
                                    @if ($other->listing_status !== 'claimed')
                                        <span class="flex items-center gap-1.5 font-bold text-[#b45309]"><svg viewBox="0 0 24 24" class="size-5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7.5v5.5M12 16.5v.5"/></svg>Not confirmed by the venue yet</span>
                                    @endif
                                    <span class="site-btn-outline mt-1.5 justify-self-start">View venue</span>
                                </span>
                            </a>
                        @endforeach
                    </div>
                </div>
            </div>
        </section>
    @endif
    </x-block>

    <x-block name="questions" label="Questions">
    {{-- Questions --}}
    @if ($faqs)
        <section class="py-8 sm:py-12" aria-labelledby="faq-h">
            <div class="site-wrap grid gap-4 lg:grid-cols-[minmax(0,4fr)_minmax(0,8fr)] lg:gap-12">
                <h2 id="faq-h" class="venue-h2">Questions about {{ $venue->name }}</h2>
                <div class="border-t-2 border-navy">
                    @foreach ($faqs as [$question, $answer])
                        <details class="group border-b border-line" @if ($loop->first) open @endif>
                            <summary class="flex cursor-pointer list-none justify-between gap-3 py-[18px] text-base leading-[25px] font-bold [&::-webkit-details-marker]:hidden sm:text-lg sm:leading-7">
                                {{ $question }}
                                <svg viewBox="0 0 24 24" class="size-6 flex-none text-court transition-transform group-open:rotate-180" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>
                            </summary>
                            <p class="max-w-[40em] pb-[18px] text-muted">{{ $answer }}</p>
                        </details>
                    @endforeach
                </div>
            </div>
        </section>
    @endif
    </x-block>

    <x-block name="tell-us" label="Report a mistake">
    {{-- Report a mistake --}}
    <section id="tell-us" class="scroll-mt-24 pb-8 sm:pb-12" aria-labelledby="tell-us-h">
        <div class="site-wrap">
            @if (session('report_sent'))
                <div class="rounded-xl bg-gum px-5 py-6 text-navy sm:px-8 sm:py-7" role="status">
                    <h2 id="tell-us-h" class="font-display text-[24px] leading-[29px] font-bold sm:text-[28px] sm:leading-[34px]">Thanks, we’ve got it.</h2>
                    <p class="mt-1.5">We check every message and fix the page once we’ve confirmed it.</p>
                </div>
            @else
                <details class="group rounded-xl bg-gum px-5 py-6 text-navy sm:px-8 sm:py-7" @if ($errors->any()) open @endif>
                    <summary class="flex cursor-pointer list-none flex-wrap items-center justify-between gap-x-8 gap-y-4 [&::-webkit-details-marker]:hidden">
                        <span>
                            <h2 id="tell-us-h" class="font-display text-[24px] leading-[29px] font-bold sm:text-[28px] sm:leading-[34px]">Spotted something wrong or missing?</h2>
                            <span class="mt-1.5 block">Tell us and we’ll fix it. It takes about a minute, and you don’t need an account.</span>
                        </span>
                        <span class="site-btn-primary group-open:hidden">Tell us about this venue</span>
                    </summary>
                    <form method="POST" action="{{ route('reports.store') }}" class="mt-5 grid gap-4 sm:grid-cols-2">
                        @csrf
                        <input type="hidden" name="kind" value="incorrect_details">
                        <input type="hidden" name="venue" value="{{ $venue->slug }}">
                        <div class="hidden" aria-hidden="true"><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
                        <div class="flex flex-col gap-1.5 sm:col-span-2">
                            <label for="details" class="font-bold">What should we change?</label>
                            <textarea id="details" name="details" rows="3" required class="site-field min-h-28 bg-white py-3" placeholder="What’s wrong or missing, and what it should say">{{ old('details') }}</textarea>
                            @error('details') <p class="font-bold text-[#8a1c12]">{{ $message }}</p> @enderror
                        </div>
                        <div class="flex flex-col gap-1.5">
                            <label for="report-name" class="font-bold">Your name <span class="font-normal">(optional)</span></label>
                            <input id="report-name" name="name" value="{{ old('name') }}" autocomplete="name" class="site-field bg-white">
                        </div>
                        <div class="flex flex-col gap-1.5">
                            <label for="report-email" class="font-bold">Email, if we can ask you about it <span class="font-normal">(optional)</span></label>
                            <input id="report-email" name="email" type="email" value="{{ old('email') }}" autocomplete="email" class="site-field bg-white">
                            @error('email') <p class="font-bold text-[#8a1c12]">{{ $message }}</p> @enderror
                        </div>
                        <div class="sm:col-span-2"><button class="site-btn-primary min-h-12">Send to the team</button></div>
                    </form>
                </details>
            @endif
        </div>
    </section>
    </x-block>

    <x-block name="states" label="Pickleball by state">
    {{-- Pickleball by state --}}
    @if ($states->isNotEmpty())
        <section class="border-t border-line bg-white py-7 sm:py-10" aria-labelledby="states-h">
            <div class="site-wrap flex flex-wrap items-baseline gap-x-6 gap-y-3 max-[1060px]:pb-16">
                <h2 id="states-h" class="mr-3 font-display text-[19px] leading-[24px] font-bold sm:text-[22px] sm:leading-7">Pickleball by state</h2>
                @foreach ($states as $state => $total)
                    <a href="{{ \App\Support\Area::make($state)->url($keep) }}" class="border-b-2 border-line font-bold text-navy no-underline hover:border-court">{{ $state }}<span class="ml-1 font-normal text-muted">{{ $total }}</span></a>
                @endforeach
            </div>
        </section>
    @endif
    </x-block>
</x-site>
