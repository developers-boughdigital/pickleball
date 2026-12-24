{{--
    Paddle Finder, first cut: three questions, and the kind of paddle to look for. The suggestions are
    worked out in app.js; the button takes the answers to the full Paddle Finder.
--}}
@php
    $questions = [
        'played' => ['How long have you played?', ['new' => 'Under a year', 'some' => '1 to 3 years', 'long' => '3 years or more']],
        'want' => ['What do you want more of?', ['control' => 'Control', 'power' => 'Power', 'both' => 'A bit of both']],
        'budget' => ['Your budget', ['low' => 'Under $150', 'mid' => '$150 to $250', 'high' => 'Over $250']],
    ];
@endphp

<section id="paddle-finder" class="scroll-mt-24 bg-white" aria-labelledby="paddle-finder-h" x-data="paddleFinder">
    <div class="site-wrap grid items-start gap-8 py-8 sm:gap-10 sm:py-20 lg:grid-cols-2 lg:gap-14">
        <div>
            <x-home.heading id="paddle-finder-h" eyebrow="Paddle Finder" :title="page_text('home.gear_title')" :intro="page_text('home.gear_intro')" />

            @foreach ($questions as $name => [$question, $answers])
                <fieldset class="mt-6">
                    <legend class="mb-3 font-bold">{{ $question }}</legend>
                    <div class="flex flex-wrap gap-2">
                        @foreach ($answers as $value => $label)
                            <label class="site-chip font-normal has-checked:border-court has-checked:bg-court-soft has-checked:font-bold has-checked:text-court-deep has-focus-visible:ring-2 has-focus-visible:ring-court/40">
                                <input type="radio" name="paddle-{{ $name }}" value="{{ $value }}" x-model="{{ $name }}" class="sr-only">
                                {{ $label }}
                            </label>
                        @endforeach
                    </div>
                </fieldset>
            @endforeach
        </div>

        <div class="rounded-[20px] bg-white p-5 shadow-[0_12px_32px_rgb(15_27_45/0.14)] sm:p-6" aria-live="polite">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h3 class="font-display text-[24px] leading-[27px] font-bold sm:text-[28px] sm:leading-8">Your top 3</h3>
                <span class="rounded-full bg-court-soft px-3 py-1 font-bold text-court-deep" x-text="summary"></span>
            </div>
            <ol class="mt-4 flex flex-col gap-3">
                <template x-for="(pick, i) in picks" :key="pick.badge">
                    <li class="flex items-center gap-4 rounded-xl border-2 p-3.5" :class="i === 0 ? 'border-court' : 'border-line'">
                        {{-- A paddle shape. --}}
                        <span class="relative h-16 w-11 shrink-0 rounded-[22px_22px_14px_14px] border-2 border-court bg-court-soft" aria-hidden="true">
                            <span class="absolute -bottom-3 left-1/2 h-4 w-2 -translate-x-1/2 rounded-b bg-court"></span>
                        </span>
                        <span class="min-w-0">
                            <span class="inline-block rounded-full px-2.5 py-0.5 text-sm font-bold" :class="i === 0 ? 'bg-gum text-navy' : 'bg-court-soft text-court-deep'" x-text="pick.badge"></span>
                            <b class="mt-1 block" x-text="pick.name"></b>
                            <span class="block text-muted" x-text="pick.detail"></span>
                        </span>
                    </li>
                </template>
            </ol>
            {{-- The same answers, sent to the full Paddle Finder for named paddles and prices. --}}
            <a href="{{ route('gear.results') }}" :href="'{{ route('gear.results') }}?' + finderQuery" class="site-btn-primary mt-4 min-h-12 w-full">See my top 3 paddles</a>
            <p class="mt-3 text-sm text-muted">These are the specs to look for. The Paddle Finder names paddles with Australian prices.</p>
        </div>
    </div>
</section>
