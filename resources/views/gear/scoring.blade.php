@php
    use App\Support\Gear\Scoring;

    $crumbs = [['Home', route('home')], ['Gear', route('gear')], ['How we score paddles', route('gear.scoring')]];
    $measures = [
        ['zap', 'Power', 'How much pace the paddle gives you on drives and serves without a big swing.'],
        ['target', 'Control and touch', 'How easily you can take pace off the ball for dinks, drops and resets.'],
        ['rotate-cw', 'Spin', 'How much grip the face has on the ball, for topspin drives and slice.'],
        ['arrow-right', 'Hand speed', 'How quickly the paddle moves in fast exchanges at the kitchen line.'],
        ['shield', 'Forgiving', 'How well it plays when you don’t hit the middle, and how kind it is on your arm.'],
    ];
@endphp

<x-site title="How we score paddles" description="How The Dink Circle scores every pickleball paddle out of 10 for power, control, spin, hand speed and forgiveness."
    :canonical="route('gear.scoring')" :breadcrumbs="$crumbs" layout="paddle-guide">
    <div class="bg-surface">
        <article class="mx-auto flex max-w-[860px] flex-col gap-8 px-4 pt-8 pb-10 sm:pb-14 sm:px-6">
            <header>
                <nav aria-label="Breadcrumb" class="flex flex-wrap gap-1.5 text-muted">
                    <a href="{{ route('gear') }}" class="text-court underline underline-offset-2 hover:text-court-deep">Gear</a><span aria-hidden="true">›</span><span>How we score paddles</span>
                </nav>
                <h1 class="mt-6 font-display text-[32px] leading-[35px] font-bold sm:text-[44px] sm:leading-[48px]">How we score paddles</h1>
                <p class="mt-3 text-lg leading-[29px] text-muted sm:text-xl sm:leading-8">Every paddle gets five scores out of 10, worked out from its specs the same way, so you can compare any two fairly.</p>
            </header>

            <section class="site-card p-6" aria-labelledby="measures-h">
                <h2 id="measures-h" class="font-display text-[26px] leading-[29px] font-bold sm:text-[32px] sm:leading-9">The five scores</h2>
                <dl class="mt-4 flex flex-col gap-4">
                    @foreach ($measures as [$icon, $name, $text])
                        <div class="flex gap-4">
                            <span class="grid size-11 shrink-0 place-items-center rounded-full bg-court-soft text-court"><x-icon :name="$icon" class="size-5" /></span>
                            <div>
                                <dt class="font-bold">{{ $name }}</dt>
                                <dd class="text-muted">{{ $text }}</dd>
                            </div>
                        </div>
                    @endforeach
                </dl>
            </section>

            <section class="rounded-2xl bg-court-soft p-6" aria-labelledby="rules-h">
                <h2 id="rules-h" class="font-display text-[26px] leading-[29px] font-bold sm:text-[32px] sm:leading-9">How the specs move each score</h2>
                <ol class="mt-4 list-decimal space-y-2 pl-6 text-base sm:text-lg">
                    @foreach (Scoring::RULES as $rule)
                        <li>{{ $rule }}</li>
                    @endforeach
                </ol>
            </section>

            <section aria-labelledby="limits-h">
                <h2 id="limits-h" class="font-display text-[26px] leading-[29px] font-bold sm:text-[32px] sm:leading-9">What the scores can’t tell you</h2>
                <p class="mt-3 text-base leading-[28px] sm:text-lg sm:leading-8">Scores come from the brand’s published specs, not a lab. Two paddles with the same numbers can still feel different in your hand, so when our team has played a paddle, the review says so and the scores may be adjusted. Prices come from Australian shops and brand stores, include GST, and are checked by hand.</p>
                <p class="mt-3 text-base leading-[28px] sm:text-lg sm:leading-8">{{ page_text('gear.disclosure') }}</p>
            </section>
        </article>
    </div>

    <x-gear.banner title="Ready to try it?" text="Tell us how you play and get your own top 3 in 30 seconds." button="Use the Paddle Finder" :href="route('gear')"
        link="See all paddle reviews" :link-href="route('gear.paddles')" />
</x-site>
