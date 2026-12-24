{{-- The next seven days of sessions. The level chips filter in place. --}}
@php
    use App\Models\Club;
    use App\Models\ClubSession;
@endphp

<section id="this-week" class="site-wrap scroll-mt-24 pb-8 sm:pb-20" aria-labelledby="this-week-h"
    x-data="{ level: 'all', levels: @js($week->map(fn ($row) => $row->session->levelKeys())->all()),
        shows(i) { return this.level === 'all' || this.levels[i].includes(this.level) },
        get count() { return this.levels.filter((_, i) => this.shows(i)).length } }">
    <x-home.heading id="this-week-h" :title="page_text('home.week_title')"
        :eyebrow="$week->isNotEmpty() ? $today->format('D j M').' to '.$today->addDays(6)->format('D j M') : null" />

    @if ($week->isEmpty())
        <div class="site-card mt-6 flex flex-wrap items-center justify-between gap-4 p-6">
            <p class="max-w-[620px] text-base text-muted sm:text-lg">{{ page_text('home.week_empty') }}</p>
            <a href="{{ route('play') }}" class="site-btn-primary">Find clubs near you</a>
        </div>
    @else
        <div class="-mx-4 mt-6 flex gap-2 overflow-x-auto px-4 pb-1 sm:mx-0 sm:flex-wrap sm:px-0" role="group" aria-label="Show sessions for">
            @foreach (['all' => 'All levels', ...Club::LEVELS] as $key => $name)
                <button type="button" class="site-chip shrink-0 font-normal" :class="level === @js($key) && 'site-chip-on font-bold'"
                    @click="level = @js($key)" :aria-pressed="(level === @js($key)).toString()">{{ $name }}</button>
            @endforeach
        </div>

        <ul class="mt-6 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($week as $i => $row)
                @php
                    $s = $row->session;
                    $price = ClubSession::dollars($s->casual_cents ?? $s->club?->casual_fee_cents);
                @endphp
                <li x-show="shows({{ $i }})" class="site-card group relative flex flex-col p-5 transition hover:shadow-[0_12px_32px_rgb(15_27_45/0.14)]">
                    <div class="flex items-start justify-between gap-3">
                        <span class="font-bold text-muted">{{ match ($row->day) { 0 => 'Today', 1 => 'Tomorrow', default => $row->date->format('D j M') } }}</span>
                        <x-home.session-level :session="$s" />
                    </div>
                    <b class="mt-1 font-display text-[26px] leading-[29px] text-court sm:text-[32px] sm:leading-9">{{ ClubSession::clock($s->startMinute()) }}</b>
                    <h3 class="mt-1 font-display text-xl leading-[23px] font-semibold text-court sm:text-2xl sm:leading-7">
                        {{-- The whole card opens the session's booking page. --}}
                        <a href="{{ $s->bookingUrl($row->date) }}" class="text-court no-underline after:absolute after:inset-0 group-hover:underline">{{ $s->name ?: 'Club session' }}</a>
                    </h3>
                    <ul class="mt-3 mb-4 flex flex-col gap-1.5 text-muted">
                        <li class="flex items-center gap-2"><x-icon name="users" class="size-4 shrink-0" /> <span class="truncate">{{ $s->club?->name }}</span></li>
                        <li class="flex items-center gap-2"><x-icon name="map-pin" class="size-4 shrink-0" /> <span class="truncate">{{ collect([$s->venue?->name, $s->venue?->suburb])->filter()->unique()->implode(', ') }}</span></li>
                    </ul>
                    <div class="mt-auto flex flex-wrap items-center justify-between gap-2 border-t border-line pt-3">
                        <b class="text-court">{{ $price ?? 'Price not listed' }}{{ $s->club?->equipment_provided ? ', paddles provided' : '' }}</b>
                        @if ($s->capacity)
                            <span class="rounded-md bg-ball-soft px-2 py-0.5 font-bold text-[#8a5a00]">Up to {{ $s->capacity }} players</span>
                        @endif
                    </div>
                </li>
            @endforeach
        </ul>
        <p x-show="count === 0" x-cloak class="site-card mt-6 p-6 text-base text-muted sm:text-lg">Nothing at this level this week. Try another level, or see every club near you.</p>

        <div class="mt-8 flex justify-center">
            <a href="{{ route('calendar') }}" class="site-btn-outline min-h-12 px-6">See the full calendar</a>
        </div>
    @endif
</section>
