{{-- The five level bands, then a way in for people who've never played. --}}
@php
    // DUPR range and a line on what each band plays like.
    $bands = [
        'new' => ['Under 2.0', 'Never played, or a few hits. Come and try sessions, paddles provided.'],
        'beginner' => ['2.0 to 2.9', 'You know the rules and can keep a rally going.'],
        'intermediate' => ['3.0 to 3.49', 'You play the kitchen (the zone by the net) and mix soft and hard shots.'],
        'advanced' => ['3.5 to 4.24', 'Consistent drops and resets. Club ladders and tournaments.'],
        'open' => ['4.25 and above', 'Top club and tournament level.'],
    ];
@endphp

<section id="levels" class="scroll-mt-24 bg-white" aria-labelledby="levels-h">
    <div class="site-wrap py-8 sm:py-20">
        <x-home.heading id="levels-h" :eyebrow="page_text('home.levels_eyebrow')" :title="page_text('home.levels_title')" :intro="page_text('home.levels_intro')" />

        <ol class="mt-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-5 lg:gap-x-1">
            @foreach ($bands as $key => [$range, $about])
                <li class="flex flex-col gap-3">
                    <div @class([
                        'rounded-xl px-4 py-4 text-white lg:rounded-none lg:py-5',
                        'lg:rounded-l-xl' => $loop->first,
                        'lg:rounded-r-xl' => $loop->last,
                        "bg-level-{$key}",
                    ])>
                        <b class="block font-display text-xl leading-[23px] sm:text-2xl sm:leading-7">{{ \App\Models\Club::LEVELS[$key] }}</b>
                        <span>{{ $range }}</span>
                    </div>
                    <p class="leading-6 text-muted lg:pr-3"><b class="text-navy">{{ \App\Models\Club::LEVELS[$key] }}.</b> {{ $about }}</p>
                </li>
            @endforeach
        </ol>
        <p class="mt-6 text-muted">Ranges are DUPR ratings, the rating most Australian clubs use. No DUPR? Your club or the level quiz sets your band.</p>

        <div id="start-here" class="mt-8 scroll-mt-24 sm:mt-10 rounded-[20px] bg-gum-soft p-6 sm:p-8">
            <h3 class="font-display text-[24px] leading-[27px] font-bold sm:text-[28px] sm:leading-8">{{ page_text('home.start_title') }}</h3>
            <p class="mt-2 max-w-[640px] text-base leading-[25px] sm:text-lg sm:leading-7">{{ page_text('home.start_text') }}</p>
            <div class="mt-5 flex flex-wrap gap-3">
                <a href="{{ $beginnerGuide }}" class="site-btn-primary min-h-12 px-6">Start the beginner guide</a>
                <a href="{{ route('soon', 'find-my-level') }}" class="site-btn-outline min-h-12 px-6">Level quiz: join the waitlist</a>
            </div>
        </div>
    </div>
</section>
