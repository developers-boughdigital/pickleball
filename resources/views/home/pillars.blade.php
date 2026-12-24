{{-- Play gets the big card; Learn, Gear and Clubs a row each. --}}
@php
    $rows = [
        ['Learn', 'book-open', page_text('home.learn_text'), route('explore.coaches'), [
            ['Coaches near you', route('explore.coaches')],
            ['Beginner guide', $beginnerGuide],
            ['Rules', route('soon', 'rules')],
        ]],
        ['Gear', 'ball', page_text('home.gear_text'), route('gear'), [
            ['Paddle Finder', route('gear')],
            ['Best paddles', route('gear.guides')],
        ]],
        ['Clubs', 'users', page_text('home.clubs_text'), route('explore.clubs'), [
            [number_format($counts['clubs']).' '.str('club')->plural($counts['clubs']), route('explore.clubs')],
            ['Club Night for volunteers', '#for-clubs'],
        ]],
    ];
@endphp

<section class="site-wrap py-8 sm:py-20" aria-labelledby="pillars-h">
    <x-home.heading id="pillars-h" :eyebrow="page_text('home.pillars_eyebrow')" :title="page_text('home.pillars_title')" :intro="page_text('home.pillars_intro')" />

    <div class="mt-8 grid gap-5 lg:grid-cols-[minmax(0,1.2fr)_minmax(0,1fr)] lg:gap-6">
        {{-- Play --}}
        <article class="site-card flex flex-col overflow-hidden rounded-[20px]">
            {{-- A doubles court from above, until there's a photo for it. --}}
            <div class="relative h-44 bg-court-soft sm:h-56" aria-hidden="true">
                <div class="absolute inset-x-[8%] inset-y-[14%] rounded-sm border-[3px] border-white">
                    <div class="absolute inset-y-0 left-1/2 border-l-[3px] border-white"></div>
                    <div class="absolute inset-x-0 top-1/2 border-t-[3px] border-dashed border-white/80"></div>
                    <div class="absolute inset-y-0 left-[35%] border-l-2 border-white/70"></div>
                    <div class="absolute inset-y-0 right-[35%] border-l-2 border-white/70"></div>
                </div>
                <span class="absolute top-[38%] left-[30%] size-4 rounded-full bg-ball shadow"></span>
            </div>
            <div class="flex flex-1 flex-col p-6 sm:p-8">
                <div class="flex items-center gap-4">
                    <span class="grid size-14 shrink-0 place-items-center rounded-xl bg-court text-white"><x-icon name="map-pin" class="size-6" /></span>
                    <div>
                        <h3 class="font-display text-[26px] leading-[29px] font-bold sm:text-[32px] sm:leading-9">Play</h3>
                        <p class="text-base sm:text-lg">{{ page_text('home.play_text') }}</p>
                    </div>
                </div>
                <div class="mt-5 mb-6 flex flex-wrap gap-2">
                    <a href="#this-week" class="site-chip">This week near you</a>
                    <a href="{{ route('explore.venues') }}" class="site-chip">Venues</a>
                    <a href="{{ route('calendar') }}" class="site-chip">Calendar</a>
                    <a href="{{ route('explore.clubs', ['come_and_try' => 1]) }}" class="site-chip">Come and try</a>
                </div>
                <div class="mt-auto flex flex-wrap items-center justify-between gap-4 border-t border-line pt-5">
                    <span class="text-muted">{{ number_format($counts['venues']) }} {{ str('venue')->plural($counts['venues']) }} across Australia</span>
                    <a href="{{ route('play') }}" class="site-btn-primary min-h-12 px-6">{{ page_text('home.search_button') }}</a>
                </div>
            </div>
        </article>

        {{-- Learn, Gear, Clubs --}}
        <ul class="site-card flex flex-col divide-y divide-line overflow-hidden rounded-[20px]">
            @foreach ($rows as [$name, $icon, $line, $href, $links])
                <li class="group relative flex flex-1 items-center gap-4 p-6 transition hover:bg-surface sm:p-7">
                    <span class="grid size-14 shrink-0 place-items-center self-start rounded-xl bg-court-soft text-court"><x-icon :name="$icon" class="size-6" /></span>
                    <div class="min-w-0 flex-1">
                        <h3 class="font-display text-[24px] leading-[27px] font-bold text-court sm:text-[28px] sm:leading-8">
                            {{-- The heading link covers the row; the small links sit above it. --}}
                            <a href="{{ $href }}" class="text-court no-underline after:absolute after:inset-0">{{ $name }}</a>
                        </h3>
                        <p class="text-court">{{ $line }}</p>
                        <p class="mt-1.5 flex flex-wrap gap-x-3 gap-y-1 text-muted">
                            @foreach ($links as [$label, $url])
                                <a href="{{ $url }}" class="relative z-10 text-muted no-underline hover:text-court hover:underline">{{ $label }}</a>
                                {{-- No dots on phones, where the links wrap and a dot would end a line. --}}
                                @unless ($loop->last) <span class="hidden sm:inline" aria-hidden="true">•</span> @endunless
                            @endforeach
                        </p>
                    </div>
                    <x-icon name="chevron-right" class="size-5 shrink-0 text-court transition group-hover:translate-x-0.5" />
                </li>
            @endforeach
        </ul>
    </div>
</section>
