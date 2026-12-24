@php
    use App\Http\Controllers\CalendarController;
    use App\Models\Club;
    use App\Models\ClubSession;
    use App\Models\Venue;
    use Illuminate\Support\Str;

    $place = $area->level() === 'australia' ? null : $area->name();
    $slugs = fn ($at) => array_filter(['state' => $at->state ? strtolower($at->state) : null, 'city' => $at->city ? Str::slug($at->city) : null]);
    // The filters stay in every link, so moving between days and views keeps them.
    $kept = array_filter([
        'level' => $filters['level'],
        'setting' => $filters['setting'],
        'price' => $filters['price'],
        'beginners' => $filters['beginners'] ? 1 : null,
    ], fn ($value) => $value !== null);
    $url = fn (array $changes = [], $at = null) => route('calendar', [...$slugs($at ?? $area), ...array_filter([...$kept, ...$changes], fn ($value) => $value !== null)]);
    $listUrl = fn (array $changes = []) => $url($changes);
    $monthUrl = fn ($month = null) => $url(['view' => 'month', 'month' => $month?->format('Y-m')]);

    $title = page_text('calendar.title').($place ? ' in '.$place : '');
    $canonical = route('calendar', $slugs($area));
    $crumbs = [['Home', route('home')], ['Calendar', route('calendar')]];
    foreach (array_slice($area->trail(), 1) as $step) {
        $crumbs[] = [$step->name(), route('calendar', $slugs($step))];
    }
    $settingOf = fn (ClubSession $s) => $s->setting ?? (in_array($s->venue?->indoor_outdoor, ['indoor', 'outdoor']) ? $s->venue->indoor_outdoor : null);
    $picked = fn (ClubSession $s) => array_values(array_intersect(array_keys(Club::LEVELS), $s->levels ?? []));
    $dayName = fn ($date) => match (true) {
        $date->isSameDay($today) => 'Today',
        $date->isSameDay($today->addDay()) => 'Tomorrow',
        default => $date->format('l'),
    };
    $select = 'min-h-11 w-full min-w-0 cursor-pointer sm:w-auto rounded-full border-2 border-line-strong bg-white pr-9 pl-3 font-bold sm:pl-4';
@endphp

<x-site :title="$title"
    :description="'Pickleball sessions'.($place ? ' in '.$place : ' across Australia').' day by day: times, levels, prices and where to book, filtered by area and level.'"
    :canonical="$canonical" :noindex="request()->query() !== []" page-type="CollectionPage" :breadcrumbs="$crumbs" layout="calendar">
    <x-block name="search" label="Heading and filters" live="the filters">
    <form method="GET" action="{{ route('calendar') }}" x-data @change="$el.requestSubmit()">
        @if ($filters['view'] === 'month')
            <input type="hidden" name="view" value="month">
            @if ($filters['month']) <input type="hidden" name="month" value="{{ $filters['month']->format('Y-m') }}"> @endif
        @else
            @if ($filters['when']) <input type="hidden" name="when" value="{{ $filters['when'] }}"> @endif
            @if ($filters['from']) <input type="hidden" name="from" value="{{ $filters['from']->toDateString() }}"> @endif
        @endif

        <section class="border-b border-line bg-white">
            <div class="site-wrap pt-6 pb-8">
                <nav aria-label="Breadcrumb" class="flex flex-wrap gap-2 text-muted">
                    @foreach ($crumbs as $i => [$label, $href])
                        @if ($loop->last)
                            <span class="font-bold text-navy">{{ $label }}</span>
                        @else
                            <a href="{{ $href }}" class="site-link font-normal">{{ $label }}</a><span aria-hidden="true">›</span>
                        @endif
                    @endforeach
                </nav>

                <h1 class="mt-5 font-display text-[30px] leading-[33px] font-bold sm:text-5xl sm:leading-[52px]">{{ $title }}</h1>
                <p class="mt-3 max-w-[620px] text-base leading-[25px] text-muted sm:text-lg sm:leading-7">{{ page_text('calendar.intro') }}</p>

                <div class="mt-6 flex flex-wrap gap-2" role="radiogroup" aria-label="State">
                    @foreach (['' => 'All states', ...array_combine(Venue::STATES, Venue::STATES)] as $value => $label)
                        <label class="site-chip has-checked:border-court has-checked:bg-court-soft has-checked:text-court-deep has-focus-visible:ring-2 has-focus-visible:ring-court">
                            <input type="radio" name="state" value="{{ $value }}" @checked((string) $area->state === (string) $value) class="sr-only"
                                @change="$refs.city && ($refs.city.value = '')">
                            {{ $label }}
                        </label>
                    @endforeach
                </div>

                <div class="mt-3 grid grid-cols-2 items-center gap-2 sm:flex sm:flex-wrap">
                    @if ($area->state)
                        <select name="city" x-ref="city" aria-label="City" class="{{ $select }} col-span-2">
                            <option value="">All of {{ Venue::STATE_NAMES[$area->state] }}</option>
                            @foreach ($cities as $city)
                                <option value="{{ $city }}" @selected($area->city === $city)>{{ $city }}</option>
                            @endforeach
                        </select>
                    @endif
                    <select name="level" aria-label="Level" class="{{ $select }}">
                        <option value="">Any level</option>
                        @foreach (Club::LEVELS as $value => $label)
                            <option value="{{ $value }}" @selected($filters['level'] === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <select name="setting" aria-label="Indoor or outdoor" class="{{ $select }}">
                        <option value="">Any court</option>
                        <option value="indoor" @selected($filters['setting'] === 'indoor')>Indoor</option>
                        <option value="outdoor" @selected($filters['setting'] === 'outdoor')>Outdoor</option>
                    </select>
                    <select name="price" aria-label="Price" class="{{ $select }}">
                        <option value="">Any price</option>
                        @foreach (CalendarController::PRICES as $value => $label)
                            <option value="{{ $value }}" @selected($filters['price'] === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <label class="site-chip justify-center has-checked:border-gum-text has-checked:bg-gum-soft has-checked:text-gum-text">
                        <input type="checkbox" name="beginners" value="1" @checked($filters['beginners']) class="size-5 accent-gum-text">
                        <span class="sm:hidden">Beginners</span><span class="hidden sm:inline">Beginner friendly</span>
                    </label>
                    <noscript><button class="site-btn-primary min-h-11">Show sessions</button></noscript>
                    @if ($kept || $area->state)
                        <a href="{{ route('calendar') }}" class="site-link col-span-2 inline-flex min-h-11 items-center sm:ml-auto">Clear all</a>
                    @endif
                </div>
            </div>
        </section>
    </form>
    </x-block>

    <x-block name="results" label="Sessions" live="the sessions, which change as clubs update them">
    <div class="site-wrap py-8">
        <div class="flex flex-wrap items-end justify-between gap-3 border-b-2 border-line">
            <nav class="flex" aria-label="Calendar view">
                @foreach (['list' => ['Day by day', $listUrl()], 'month' => ['Month', $monthUrl()]] as $key => [$label, $href])
                    <a href="{{ $href }}" @if ($filters['view'] === $key) aria-current="page" @endif
                        @class(['-mb-0.5 mr-4 border-b-4 py-2.5 pr-0 font-display text-base leading-7 font-bold no-underline sm:pr-4 sm:text-[22px]',
                            'border-court text-court' => $filters['view'] === $key, 'border-transparent text-muted hover:text-navy' => $filters['view'] !== $key])>{{ $label }}</a>
                @endforeach
            </nav>
            <p class="pb-2.5 text-muted">
                {{ number_format($total) }} weekly {{ Str::plural('session', $total) }}{{ $place ? ' in '.$place : '' }}{{ $kept ? ' match your filters' : '' }}
            </p>
        </div>

        @if ($total === 0)
            <div class="site-card mt-6 px-6 py-12 text-center">
                <x-icon name="calendar" class="mx-auto size-10 text-line-strong" />
                <p class="mx-auto mt-3 max-w-[520px] text-base text-muted sm:text-lg">{{ page_text('calendar.empty') }}</p>
                <div class="mt-5 flex flex-wrap justify-center gap-3">
                    @if ($kept) <a href="{{ route('calendar', $slugs($area)) }}" class="site-btn-outline min-h-11">Clear the filters</a> @endif
                    <a href="{{ route('explore.clubs', $area->query()) }}" class="site-btn-primary min-h-11">Find clubs{{ $place ? ' in '.$place : '' }}</a>
                </div>
            </div>
        @elseif ($filters['view'] === 'month')
            {{-- Month: each day counts its sessions and opens that week's list --}}
            <div class="mt-6 flex items-center justify-between gap-3">
                <h2 class="site-h2">{{ $month->format('F Y') }}</h2>
                <div class="flex gap-2">
                    @if ($previous) <a href="{{ $monthUrl($previous) }}" class="site-btn-outline min-h-11 px-3.5"><span aria-hidden="true">‹</span> {{ $previous->format('M') }}</a> @endif
                    @if ($next) <a href="{{ $monthUrl($next) }}" class="site-btn-outline min-h-11 px-3.5">{{ $next->format('M') }} <span aria-hidden="true">›</span></a> @endif
                </div>
            </div>
            <table class="mt-4 w-full table-fixed border-collapse">
                <thead>
                    <tr>
                        @foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $weekday)
                            <th scope="col" class="pb-2 text-left font-bold text-muted">{{ $weekday }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($weeks as $week)
                        <tr>
                            @foreach ($week as $cell)
                                <td @class(['h-20 border border-line p-0 align-top sm:h-24', 'bg-white' => $cell->inMonth, 'bg-surface' => ! $cell->inMonth])>
                                    @if ($cell->count)
                                        <a href="{{ $listUrl(['from' => $cell->date->toDateString()]) }}"
                                            @class(['flex h-full flex-col justify-between p-1.5 no-underline hover:bg-court-soft sm:p-2', 'ring-2 ring-court ring-inset' => $cell->date->isSameDay($today)])
                                            aria-label="{{ $cell->date->format('l j F') }}: {{ $cell->count }} {{ Str::plural('session', $cell->count) }}">
                                            <b @class(['tabular-nums', 'text-court' => $cell->date->isSameDay($today), 'text-navy' => ! $cell->date->isSameDay($today)])>{{ $cell->date->day }}</b>
                                            <span class="self-start rounded-md bg-court px-1.5 text-sm font-bold text-white tabular-nums sm:px-2">
                                                {{ $cell->count }}<span class="hidden sm:inline"> {{ Str::plural('session', $cell->count) }}</span>
                                            </span>
                                        </a>
                                    @else
                                        <span @class(['block p-1.5 tabular-nums sm:p-2', 'text-line-strong' => $cell->count === null || ! $cell->inMonth, 'text-muted' => $cell->count === 0 && $cell->inMonth])>{{ $cell->date->day }}</span>
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <p class="mt-3 text-muted">Choose a day to see its sessions.</p>
        @else
            {{-- Day by day --}}
            @php
                $nextMonday = $today->next(\Carbon\CarbonInterface::MONDAY);
                $quick = [
                    'Today' => [$listUrl(['when' => 'today']), $filters['when'] === 'today'],
                    'This weekend' => [$listUrl(['when' => 'weekend']), $filters['when'] === 'weekend'],
                    'Next 7 days' => [$listUrl(), ! $filters['when'] && ! $filters['from']],
                    'Next week' => [$listUrl(['from' => $nextMonday->toDateString()]), ! $filters['when'] && $filters['from']?->isSameDay($nextMonday)],
                ];
                $end = $days->last()->date;
            @endphp
            <div class="mt-6 flex flex-wrap items-center justify-between gap-3">
                <nav class="flex flex-wrap gap-2" aria-label="Dates">
                    @foreach ($quick as $label => [$href, $on])
                        <a href="{{ $href }}" @class(['site-chip', 'site-chip-on' => $on]) @if ($on) aria-current="true" @endif>{{ $label }}</a>
                    @endforeach
                </nav>
                <div class="flex items-center gap-2">
                    @if ($previous) <a href="{{ $listUrl(['from' => $previous->isSameDay($today) ? null : $previous->toDateString()]) }}" class="site-btn-outline min-h-11 px-3.5" aria-label="Earlier week"><span aria-hidden="true">‹</span></a> @endif
                    <b class="tabular-nums">{{ $start->format('D j M') }}{{ $end->isSameDay($start) ? '' : ' to '.$end->format('D j M') }}</b>
                    @if ($next) <a href="{{ $listUrl(['from' => $next->toDateString()]) }}" class="site-btn-outline min-h-11 px-3.5" aria-label="Later week"><span aria-hidden="true">›</span></a> @endif
                </div>
            </div>

            <div class="mt-6 flex flex-col gap-8">
                @foreach ($days as $day)
                    <section aria-labelledby="day-{{ $day->date->toDateString() }}">
                        <h2 id="day-{{ $day->date->toDateString() }}" class="flex flex-wrap items-baseline gap-x-3 border-b-2 border-line-strong pb-2">
                            <span class="font-display text-xl font-bold sm:text-[28px]">{{ $dayName($day->date) }}</span>
                            <span class="text-base text-muted sm:text-lg">{{ $day->date->isSameDay($today) || $day->date->isSameDay($today->addDay()) ? $day->date->format('l j F') : $day->date->format('j F') }}</span>
                            <span class="ml-auto text-muted">{{ $day->rows->isEmpty() ? 'Nothing listed' : $day->rows->count().' '.Str::plural('session', $day->rows->count()) }}</span>
                        </h2>

                        @if ($day->rows->isNotEmpty())
                            <ul>
                                @foreach ($day->rows as $row)
                                    @php
                                        $s = $row->session;
                                        $where = $settingOf($s);
                                        $price = $s->casual_cents ?? $s->club?->casual_fee_cents;
                                        $link = $s->bookingUrl($row->date);
                                    @endphp
                                    <li class="grid grid-cols-[64px_minmax(0,1fr)] gap-x-3 gap-y-3 border-b border-line py-4 sm:grid-cols-[96px_minmax(0,1fr)_auto_auto] sm:items-center sm:gap-x-5">
                                        <div class="leading-tight">
                                            <b class="block font-display text-lg tabular-nums sm:text-2xl">{{ ClubSession::clock($s->startMinute()) }}</b>
                                            <span class="text-muted tabular-nums">to {{ ClubSession::clock($s->endMinute()) }}</span>
                                        </div>
                                        <div class="min-w-0">
                                            <h3 class="font-display text-lg leading-[25px] font-semibold sm:text-xl sm:leading-7">
                                                @if ($s->club)
                                                    <a href="{{ route('explore.club', $s->club) }}" class="text-navy hover:text-court">{{ $s->name ?: $s->club->name }}</a>
                                                @else
                                                    {{ $s->name ?: 'Club session' }}
                                                @endif
                                            </h3>
                                            <p class="text-muted">
                                                {{ collect([$s->name ? $s->club?->name : null, $s->venue?->name, $s->venue?->suburb !== $s->venue?->name ? $s->venue?->suburb : null])->filter()->implode(' · ') }}
                                            </p>
                                            <div class="mt-1.5 flex flex-wrap gap-1.5">
                                                @forelse ($picked($s) as $key)
                                                    <x-site.level :level="$key" class="min-h-7 px-2.5 text-sm" />
                                                @empty
                                                    <span class="text-muted">Levels not listed</span>
                                                @endforelse
                                                @if ($where) <span class="site-tag min-h-7 border-2 border-line px-2.5 text-sm">{{ ucfirst($where) }}</span> @endif
                                                @if (CalendarController::beginnerFriendly($s)) <span class="site-tag min-h-7 bg-gum-soft px-2.5 text-sm text-gum-text">Beginner friendly</span> @endif
                                            </div>
                                        </div>
                                        <div class="col-start-2 sm:col-start-auto sm:text-right">
                                            @if ($price !== null)
                                                <b class="font-display text-lg tabular-nums sm:text-2xl">{{ $price === 0 ? 'Free' : ClubSession::dollars($price) }}</b>
                                                @if ($s->member_cents !== null) <span class="block text-muted">members {{ ClubSession::dollars($s->member_cents) }}</span> @endif
                                            @else
                                                <span class="text-muted">Price not listed</span>
                                            @endif
                                        </div>
                                        <div class="col-start-2 sm:col-start-auto">
                                            @if ($link)
                                                <a class="site-btn-primary min-h-11 px-3.5" href="{{ $link }}">Book</a>
                                            @elseif ($s->club)
                                                <a class="site-btn-outline min-h-11 px-3.5" href="{{ route('explore.club', $s->club) }}">Details</a>
                                            @endif
                                        </div>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </section>
                @endforeach
            </div>

            <p class="mt-6 text-muted">Sessions are listed by clubs as weekly times. Check with the club before public holidays.</p>
        @endif
    </div>
    </x-block>

    <x-block name="clubs" label="Box for clubs">
    <div class="site-wrap pb-10 sm:pb-16">
        <div class="site-card flex flex-wrap items-center justify-between gap-5 p-6 sm:p-8">
            <div class="max-w-[620px]">
                <h2 class="site-h3">{{ page_text('calendar.clubs_title') }}</h2>
                <p class="mt-2 text-muted">{{ page_text('calendar.clubs_text') }}</p>
            </div>
            <a href="{{ route('explore.clubs') }}" class="site-btn-primary min-h-12 px-6">Find your club</a>
        </div>
    </div>
    </x-block>
</x-site>
