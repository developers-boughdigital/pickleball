{{-- Who we are, and a search by place, level and day. The court map beside it shows real sessions. --}}
@php
    use App\Models\Club;
    use App\Models\ClubSession;
@endphp

<section class="site-wrap grid items-center gap-8 pt-8 pb-8 sm:gap-10 sm:pt-12 sm:pb-12 lg:grid-cols-[minmax(0,1.05fr)_minmax(0,1fr)] lg:gap-14 lg:pt-14 lg:pb-16">
    <div class="min-w-0">
        <p class="font-bold text-gum-text">{{ page_text('home.eyebrow') }}</p>
        <h1 class="mt-3 font-display text-[36px] leading-[36px] font-bold text-court sm:text-[64px] sm:leading-[64px] lg:text-[72px] lg:leading-[72px]">{{ page_text('home.title') }}</h1>
        <p class="mt-5 font-display text-base font-bold tracking-[0.14em] text-court uppercase sm:text-xl sm:tracking-[0.18em]">{{ page_text('home.tagline') }}</p>

        <form method="GET" action="{{ route('play.find') }}" x-data="nearMe" class="mt-8 rounded-[20px] bg-white p-5 shadow-[0_12px_32px_rgb(15_27_45/0.12)] sm:p-6">
            {{-- Filled in by "Use my location". --}}
            <input type="hidden" name="lat" x-ref="lat" disabled>
            <input type="hidden" name="lng" x-ref="lng" disabled>

            <div class="grid gap-4 sm:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)_minmax(0,1fr)] sm:gap-3">
                <div class="flex flex-col gap-1.5">
                    <label for="home-where" class="font-bold">Where</label>
                    <div class="relative">
                        <x-icon name="map-pin" class="pointer-events-none absolute top-1/2 left-3.5 size-5 -translate-y-1/2 text-court" />
                        <input id="home-where" name="q" type="search" placeholder="Suburb or postcode" autocomplete="address-level2" class="site-field pl-10 text-base">
                    </div>
                </div>
                <div class="flex flex-col gap-1.5">
                    <label for="home-level" class="font-bold">Your level</label>
                    <select id="home-level" name="level" class="site-field pr-10 pl-3 text-base">
                        <option value="">Not sure yet</option>
                        @foreach (Club::LEVELS as $key => $name)
                            <option value="{{ $key }}">{{ $name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="flex flex-col gap-1.5">
                    <label for="home-when" class="font-bold">When</label>
                    <select id="home-when" name="when" class="site-field pr-10 pl-3 text-base">
                        <option value="">This week</option>
                        <option value="today">Today</option>
                        <option value="weekend">This weekend</option>
                    </select>
                </div>
            </div>

            <button class="site-btn-ball mt-4 min-h-14 w-full text-base sm:text-lg">
                <x-icon name="search" class="size-5" /> {{ page_text('home.search_button') }}
            </button>

            <div class="mt-4 flex flex-wrap items-center justify-between gap-x-6 gap-y-3">
                <a href="#start-here" class="site-link inline-flex items-center gap-1.5">Never played? Start here <x-icon name="arrow-right" class="size-4" /></a>
                <button type="button" @click="locate()" :disabled="locating" class="site-link inline-flex cursor-pointer items-center gap-1.5 disabled:cursor-progress">
                    <x-icon name="map-pin" class="size-4" />
                    <span x-text="locating ? 'Finding you…' : 'Use my location'">Use my location</span>
                </button>
            </div>
            <p x-show="problem" x-text="problem" x-cloak class="mt-3 text-[#b42318]"></p>
        </form>
    </div>

    {{-- Courts from above, with the next few sessions pinned on them. Decoration apart from the cards. --}}
    <div class="relative h-[300px] overflow-hidden rounded-[24px] bg-[#e2e9f5] sm:h-[420px] lg:h-[540px]
        bg-[linear-gradient(to_right,rgb(255_255_255/0.9)_2px,transparent_2px),linear-gradient(to_bottom,rgb(255_255_255/0.9)_2px,transparent_2px)] bg-size-[96px_96px]">
        <div aria-hidden="true">
            <div class="absolute top-[6%] left-[6%] h-[36%] w-[36%] rounded-2xl bg-gum-soft"></div>
            <div class="absolute bottom-[10%] left-[60%] h-[32%] w-[32%] rounded-2xl bg-gum-soft"></div>
            @foreach ([['top-[13%] left-[12%]'], ['top-[23%] left-[24%]'], ['top-[22%] right-[6%]'], ['bottom-[15%] right-[8%]']] as [$spot])
                <div class="absolute {{ $spot }} grid h-[11%] w-[17%] grid-cols-3 gap-0.5 rounded-sm border-2 border-white bg-white">
                    <span class="bg-court"></span><span class="bg-court"></span><span class="bg-court"></span>
                </div>
            @endforeach
        </div>

        @foreach ($pins as $i => $row)
            @php($s = $row->session)
            @php($price = ClubSession::dollars($s->casual_cents ?? $s->club?->casual_fee_cents))
            {{-- On phones only the first card fits. --}}
            <a href="{{ $s->bookingUrl($row->date) }}" @class([
                'group absolute z-10 w-[230px] rounded-xl bg-white p-3.5 text-navy no-underline shadow-[0_8px_24px_rgb(15_27_45/0.16)] transition hover:-translate-y-0.5',
                ['top-[30%] left-[5%] sm:top-[8%] sm:left-[44%]', 'top-[42%] left-[4%] hidden sm:block', 'bottom-[9%] right-[3%] hidden sm:block'][$i],
            ])>
                <span class="flex flex-wrap items-center justify-between gap-x-2 gap-y-1">
                    <b class="font-display text-[19px] leading-[24px] whitespace-nowrap sm:text-[22px] sm:leading-7">{{ $row->day === 0 ? 'Today' : $row->date->format('D') }} {{ ClubSession::clock($s->startMinute()) }}</b>
                    <x-home.session-level :session="$s" />
                </span>
                <span class="mt-1 block truncate font-bold group-hover:text-court">{{ $s->name ?: $s->club?->name }}</span>
                <span class="mt-1 flex items-center justify-between gap-2 text-muted">
                    <span class="truncate">{{ $s->venue?->suburb ?: $s->venue?->name }}</span>
                    @if ($price) <span class="rounded-md bg-ball-soft px-2 py-0.5 font-bold text-[#8a5a00]">{{ $price }}</span> @endif
                </span>
                <span class="absolute -bottom-3 left-6 size-5 rounded-full border-[3px] border-navy bg-ball" aria-hidden="true"></span>
            </a>
        @endforeach
    </div>
</section>
