{{--
    Australia as tiles: pick a state, see its busiest cities. Every state's city links are in
    the page (only hidden), so search engines can follow all of them.
--}}
@php
    // Where each tile sits on a 4 by 4 grid, roughly where the state is.
    $tiles = [
        'WA' => 'col-start-1 row-start-1 row-span-2',
        'NT' => 'col-start-2 row-start-1',
        'QLD' => 'col-start-3 col-span-2 row-start-1',
        'SA' => 'col-start-2 row-start-2',
        'NSW' => 'col-start-3 row-start-2',
        'ACT' => 'col-start-4 row-start-2',
        'VIC' => 'col-start-3 row-start-3',
        'TAS' => 'col-start-3 row-start-4',
    ];
    $short = ['ACT' => 'Canberra'];
    // Start on the state with the most venues.
    $first = $states->sortByDesc('venues')->first()?->code ?? 'NSW';
@endphp

<section id="locations" class="scroll-mt-24 bg-white" aria-labelledby="locations-h" x-data="{ state: @js($first) }">
    <div class="site-wrap grid gap-8 py-8 sm:gap-10 sm:py-20 lg:grid-cols-2 lg:gap-14">
        <div>
            <x-home.heading id="locations-h" :title="page_text('home.places_title')" :intro="page_text('home.places_intro')"
                :eyebrow="number_format($counts['venues']).' '.str('venue')->plural($counts['venues']).' and '.number_format($counts['clubs']).' '.str('club')->plural($counts['clubs']).' listed'" />

            <div class="mt-6 grid max-w-[520px] grid-cols-4 grid-rows-[repeat(4,minmax(76px,auto))] gap-2 sm:grid-rows-[repeat(4,96px)]" role="group" aria-label="Choose a state">
                @foreach ($tiles as $code => $place)
                    <button type="button" @click="state = @js($code)" :aria-pressed="(state === @js($code)).toString()"
                        class="{{ $place }} flex cursor-pointer flex-col justify-end rounded-xl border-2 border-line-strong bg-white p-2 text-left transition hover:border-court sm:p-3"
                        :class="state === @js($code) && 'border-court! bg-court! text-white'">
                        <b class="font-display text-xl leading-[23px] text-court sm:text-[28px] sm:leading-8" :class="state === @js($code) && 'text-ball!'">{{ $code }}</b>
                        <span class="text-xs leading-4 sm:text-sm sm:leading-5">{{ $short[$code] ?? $states[$code]->name }}</span>
                    </button>
                @endforeach
            </div>
        </div>

        <div class="lg:pt-6">
            @foreach ($states as $state)
                <div x-show="state === @js($state->code)" @if ($state->code !== $first) style="display: none" @endif>
                    <h3 class="font-display text-[24px] leading-[27px] font-bold sm:text-[28px] sm:leading-8">Pickleball in {{ $state->name }}</h3>
                    @if ($state->cities->isNotEmpty())
                        <ul class="mt-5 grid gap-3 sm:grid-cols-2">
                            @foreach ($state->cities as $city)
                                <li>
                                    <a href="{{ $city->area->url() }}" class="site-card flex min-h-14 items-center justify-between gap-3 px-4 py-3 font-bold text-court no-underline transition hover:shadow-[0_12px_32px_rgb(15_27_45/0.14)]">
                                        <span>
                                            Pickleball in {{ $city->area->name() }}
                                            <span class="block text-sm font-normal text-muted">{{ $city->venues }} {{ str('venue')->plural($city->venues) }}</span>
                                        </span>
                                        <x-icon name="chevron-right" class="size-5 shrink-0" />
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    @else
                        <p class="mt-4 text-base text-muted sm:text-lg">We don’t list a venue in {{ $state->name }} yet. Know one? Tell us on the state page.</p>
                    @endif
                    <a href="{{ $state->area->url() }}" class="site-link mt-5 inline-flex items-center gap-1.5">See all of {{ $state->name }} <x-icon name="arrow-right" class="size-4" /></a>
                </div>
            @endforeach
        </div>
    </div>
</section>
