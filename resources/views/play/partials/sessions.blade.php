{{-- Rendered on every visit, not cached, because it says "Today". Colour only ever means a level. --}}
@php
    use App\Models\Club;
    use App\Models\ClubSession;

    $keep = $drafts ? ['drafts' => 1] : [];
    $rows = $upcoming->where('past', false)->values();
    // The home page search can ask for a level and "today" or "this weekend".
    $startLevel = array_key_exists((string) request('level'), Club::LEVELS) ? request('level') : 'any';
    $when = match (request('when')) {
        'today' => 'today',
        'weekend' => 'this weekend',
        default => null,
    };
    if ($when) {
        $rows = $rows->filter(fn ($row) => $when === 'today' ? $row->day === 0 : $row->day < 7 && $row->date->isWeekend())->values();
    }
    $levelColours = ['new' => '#0E7C86', 'beginner' => '#2E7D32', 'intermediate' => '#1F4FA3', 'advanced' => '#6A3FB5', 'open' => '#9E2A2B'];
    // The session's own setting, else the venue's when it's only one or the other.
    $settingOf = fn (ClubSession $s) => $s->setting ?? (in_array($s->venue?->indoor_outdoor, ['indoor', 'outdoor']) ? $s->venue->indoor_outdoor : null);
    $dayLabel = fn ($row) => match ($row->day) { 0 => 'Today', 1 => 'Tomorrow', default => $row->date->format('D') };
    // A session with no levels picked hasn't told us: say so rather than claim "all levels".
    $picked = fn (ClubSession $s) => array_values(array_intersect(array_keys(Club::LEVELS), $s->levels ?? []));
    // Week chart: 6am to 10pm.
    [$from, $to] = [360, 1320];
    $at = fn (int $minute) => max(0, min(100, ($minute - $from) / ($to - $from) * 100));
    $nowMinute = $now->hour * 60 + $now->minute;
@endphp

<section id="sessions" class="flex scroll-mt-24 flex-col gap-3" aria-labelledby="sessions-h"
    x-data="{ tab: 'next', level: @js($startLevel), rows: @js($rows->map(fn ($row) => $row->session->levelKeys())->all()),
        fits(levels) { return this.level === 'any' || levels.includes(this.level) },
        get visible() { return this.rows.map((levels, i) => [levels, i]).filter(([levels]) => this.fits(levels)).slice(0, 6).map(([, i]) => i) } }">
    <h2 id="sessions-h" class="area-h2">Sessions {{ $when ?? 'this week' }} in {{ $place }}</h2>
    @if ($when)
        <a class="site-link self-start" href="{{ request()->fullUrlWithoutQuery('when') }}#sessions">Show every day this week</a>
    @endif

    <div class="flex flex-col gap-2">
        <b>Show sessions for</b>
        <div class="grid grid-cols-3 items-end gap-x-1.5 gap-y-2.5 sm:grid-cols-[auto_repeat(5,minmax(0,1fr))]" role="group" aria-label="Level">
            @foreach (['any' => ['Any level', '#0F1B2D'], ...collect(Club::LEVELS)->mapWithKeys(fn ($name, $key) => [$key => [$name, $levelColours[$key]]])->all()] as $key => [$name, $colour])
                <button type="button" class="flex min-h-11 flex-col justify-end gap-1.5 text-left {{ $key === 'any' ? 'pr-3' : 'pr-2' }}" style="--c: {{ $colour }}"
                    @click="level = @js($key)" :aria-pressed="(level === @js($key)).toString()">
                    <span class="block rounded-sm bg-(--c) transition-all" :class="level === @js($key) ? 'h-4 opacity-100' : 'h-2.5 opacity-25'"></span>
                    <span class="font-bold" :class="level === @js($key) && 'text-(--c)'">{{ $name }}</span>
                </button>
            @endforeach
        </div>
    </div>

    <div class="flex flex-wrap items-end justify-between gap-2 border-b-2 border-line">
        <div role="tablist" aria-label="Session view" class="flex">
            @foreach (['next' => 'Next sessions', 'week' => 'Week at a glance'] as $key => $label)
                <button type="button" role="tab" id="tab-{{ $key }}" aria-controls="panel-{{ $key }}" @click="tab = @js($key)" :aria-selected="(tab === @js($key)).toString()"
                    class="-mb-0.5 mr-4 border-b-4 py-2.5 pr-0 font-display text-base leading-[25px] font-bold sm:pr-4 sm:text-[22px] sm:leading-7"
                    :class="tab === @js($key) ? 'border-court text-court' : 'border-transparent text-muted'">{{ $label }}</button>
            @endforeach
        </div>
        <a class="site-link pb-2.5" href="{{ route('explore.clubs', [...$area->query(), ...$keep]) }}">All clubs in {{ $place }}</a>
    </div>

    {{-- Next sessions: the first is shaded --}}
    <div id="panel-next" role="tabpanel" aria-labelledby="tab-next" x-show="tab === 'next'">
        @foreach ($rows as $i => $row)
            @php($s = $row->session)
            @php($where = $settingOf($s))
            @php($price = $s->casual_cents ?? $s->club?->casual_fee_cents)
            @php($link = $s->bookingUrl($row->date))
            <div class="grid grid-cols-[48px_minmax(0,1fr)_auto] items-center gap-3 rounded-md border-b border-line px-2 py-3 sm:grid-cols-[72px_minmax(0,1fr)_auto_auto] sm:gap-4"
                x-show="visible.includes({{ $i }})" :class="visible[0] === {{ $i }} && 'bg-gum-soft'">
                <div class="text-center leading-none">
                    <b class="block font-display text-[24px] leading-[27px] tabular-nums sm:text-[32px] sm:leading-9">{{ $row->date->day }}</b>
                    <span class="text-sm font-bold text-muted sm:text-base">{{ $dayLabel($row) }}</span>
                </div>
                <div class="min-w-0">
                    <b class="font-display text-[19px] leading-[24px] tabular-nums sm:text-[22px] sm:leading-7">{{ $s->timeRange() }}</b>
                    <div class="text-muted">{{ collect([$s->club?->name, $s->venue?->name, $where ? ClubSession::SETTINGS[$where] : null])->filter()->implode(' · ') }}</div>
                    <div class="mt-1.5 flex flex-wrap gap-1.5">
                        @forelse ($picked($s) as $key)
                            <x-site.level :level="$key" class="min-h-7 px-2.5 text-sm" />
                        @empty
                            <span class="text-muted">Levels not listed yet</span>
                        @endforelse
                        @if ($price !== null) <span class="font-bold sm:hidden">{{ ClubSession::dollars($price) }}</span> @endif
                    </div>
                </div>
                <span class="hidden flex-col items-end sm:flex">
                    @if ($price !== null)
                        <b class="font-display text-[24px] leading-[27px] tabular-nums sm:text-[28px] sm:leading-8">{{ ClubSession::dollars($price) }}</b>
                        @if ($s->member_cents !== null) <span class="whitespace-nowrap text-muted">members {{ ClubSession::dollars($s->member_cents) }}</span> @endif
                    @else
                        <span class="max-w-[90px] text-right text-muted">Price not listed</span>
                    @endif
                </span>
                <div>
                    @if ($link)
                        <a class="site-btn-primary min-h-11 px-3.5" href="{{ $link }}">Book</a>
                    @elseif ($s->club)
                        <a class="site-btn-outline min-h-11 px-3.5" href="{{ route('explore.club', [$s->club, ...$keep]) }}">Details</a>
                    @endif
                </div>
            </div>
        @endforeach
        <p class="py-5 text-muted" x-show="visible.length === 0" x-cloak>
            No sessions at this level here {{ $when ?? 'in the next two weeks' }}. Try another level, or <a class="site-link" href="#areas">see nearby areas</a>.
        </p>
    </div>

    {{-- Week at a glance: seven days, 6am to 10pm, a Now line on today --}}
    <div id="panel-week" role="tabpanel" aria-labelledby="tab-week" x-show="tab === 'week'" x-cloak>
        <div class="grid grid-cols-[56px_minmax(0,1fr)] sm:grid-cols-[76px_minmax(0,1fr)]">
            <span></span>
            <div class="flex justify-between border-b-2 border-line-strong pb-1 text-muted"><span>6am</span><span>10am</span><span>2pm</span><span>6pm</span><span>10pm</span></div>
            @foreach (range(0, 6) as $day)
                @php($date = $now->startOfDay()->addDays($day))
                <div @class(['flex flex-col justify-center border-b border-line py-1', 'bg-ball-soft' => $day === 0])>
                    <b>{{ $day === 0 ? 'Today' : $date->format('D') }}</b><span class="text-muted">{{ $date->format('j M') }}</span>
                </div>
                <div @class(['relative h-[50px] border-b border-line', 'bg-ball-soft' => $day === 0, 'bg-[repeating-linear-gradient(90deg,transparent_0_calc(12.5%_-_1px),#eef2f7_calc(12.5%_-_1px)_12.5%)]' => $day !== 0])>
                    @foreach ($upcoming->where('day', $day) as $row)
                        @php($where = $settingOf($row->session))
                        <span @class(['absolute top-[7px] bottom-[7px] flex items-center overflow-hidden rounded-md bg-white px-1 text-[13px] leading-4 font-bold whitespace-nowrap text-navy ring-2 ring-navy ring-inset sm:px-2 sm:text-sm', 'opacity-35' => $row->past])
                            style="left: {{ $at($row->session->startMinute()) }}%; width: {{ $at($row->session->endMinute()) - $at($row->session->startMinute()) }}%"
                            x-show="fits(@js($row->session->levelKeys()))"
                            title="{{ $row->session->timeRange() }}{{ $row->session->club ? ', '.$row->session->club->name : '' }}{{ $row->session->venue ? ' at '.$row->session->venue->name : '' }}">{{ ClubSession::clock($row->session->startMinute()) }}{{ $where === 'outdoor' ? ' · Outdoor' : '' }}</span>
                    @endforeach
                    @if ($day === 0 && $nowMinute > $from && $nowMinute < $to)
                        <span class="absolute inset-y-0 border-l-2 border-dashed border-navy" style="left: {{ $at($nowMinute) }}%"><span class="sr-only">Now</span></span>
                    @endif
                </div>
            @endforeach
            <span></span>
            <p class="pt-2 text-muted">Times are start times. Hover or tap a block for the club and venue. Colour is kept for levels only.</p>
        </div>
    </div>
</section>
