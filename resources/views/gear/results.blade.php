@php
    use App\Models\Club;
    use App\Models\Paddle;
    use App\Models\Venue;

    $pick = $top->first();
    $state = $finder->answers['state'];
    $crumbs = [['Home', route('home')], ['Gear', route('gear')], ['Paddle Finder', route('gear')], ['Your top 3', route('gear.results')]];
    $levelTone = ['new' => 'bg-level-new', 'beginner' => 'bg-level-beginner', 'intermediate' => 'bg-level-intermediate', 'advanced' => 'bg-level-advanced', 'open' => 'bg-level-open'];
    $scoreIcons = ['power' => 'zap', 'control' => 'map-pin', 'spin' => 'rotate-cw', 'hand_speed' => 'arrow-right', 'forgiveness' => 'shield'];
@endphp

{{-- Every search is different, so results are never indexed. --}}
<x-site title="Your top 3 paddles" description="Your top 3 pickleball paddles from the Paddle Finder, with scores and Australian prices." :noindex="true" :breadcrumbs="$crumbs" layout="gear-results">
    <x-block name="pick" label="Heading and our pick" live="the paddles that match each search">
    <section class="bg-[linear-gradient(to_bottom,var(--color-court)_0,var(--color-court)_280px,transparent_280px)] pb-6">
        <div class="site-wrap pt-8">
            <nav aria-label="Breadcrumb" class="flex flex-wrap gap-1.5 font-bold text-white">
                @foreach (array_slice($crumbs, 0, -1) as [$label, $href])
                    <a href="{{ $href }}" class="text-white underline underline-offset-2 hover:text-ball">{{ $label }}</a><span aria-hidden="true">›</span>
                @endforeach
                <span>Your top 3</span>
            </nav>
            <h1 class="mt-4 font-display text-[32px] leading-[35px] font-bold text-white sm:text-[56px] sm:leading-[60px]">{{ $top->isEmpty() ? 'Your paddle matches' : 'Your top '.min(3, $top->count()).' '.str('paddle')->plural(min(3, $top->count())) }}</h1>
            <div class="mt-4 flex flex-wrap items-center gap-2 text-white">
                @if ($finder->heard())
                    <b>What we heard:</b>
                    @foreach ($finder->heard() as $chip)
                        <span @class(['rounded-full px-3 py-1 font-bold', 'bg-level-beginner text-white' => $loop->first && $finder->answers['level'], 'bg-white text-navy' => ! ($loop->first && $finder->answers['level'])])>{{ $chip }}</span>
                    @endforeach
                @else
                    <b>You didn’t tell us much, so these are the best all-rounders.</b>
                @endif
                <a href="{{ route('gear', $finder->query()) }}#finder-steps" class="ml-1 font-bold text-white underline underline-offset-2 hover:text-ball">Change my answers</a>
            </div>

            @if ($pick)
                @php
                    $p = $pick->paddle;
                    $others = $p->rankedPrices()->reject(fn ($price) => $price->is($pick->price))->take(1);
                    $topFor = $finder->topFor($p);
                @endphp
                <article class="mt-6 grid overflow-hidden rounded-2xl bg-white shadow-[0_12px_32px_rgb(15_27_45/0.15)] lg:grid-cols-[380px_minmax(0,1fr)]" aria-labelledby="pick-h">
                    <div class="relative bg-gum p-4">
                        <span class="absolute top-6 left-6 z-10 rounded-full bg-ball px-3.5 py-1 font-bold text-navy">Our pick for you</span>
                        <div class="grid h-full min-h-72 place-items-center rounded-xl bg-court-soft p-6 pt-14">
                            <x-gear.image :paddle="$p" class="h-72 w-full max-w-[230px]">Paddle image<br>{{ $p->fullName() }}</x-gear.image>
                        </div>
                    </div>
                    <div class="flex min-w-0 flex-col gap-5 p-5 sm:p-8">
                        <div class="flex items-start justify-between gap-4">
                            <div class="min-w-0">
                                <p class="font-bold tracking-wide text-muted uppercase">{{ $p->brand->name }}</p>
                                <h2 id="pick-h" class="font-display text-[28px] leading-[31px] font-bold sm:text-[44px] sm:leading-[48px]">{{ $p->fullName() }}</h2>
                            </div>
                            <p class="shrink-0 rounded-xl bg-navy px-4 py-2 text-center text-white"><b class="block font-display text-[26px] leading-[29px] text-ball sm:text-[32px] sm:leading-9">{{ $pick->match }}%</b>match</p>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            @foreach ($p->levelKeys() as $key)
                                <span class="rounded-full {{ $levelTone[$key] }} px-3 py-1 font-bold text-white">{{ Club::LEVELS[$key] }}</span>
                            @endforeach
                            <span class="text-muted">{{ $p->specLine() }}</span>
                        </div>
                        <p class="text-base leading-[28px] sm:text-lg sm:leading-8">{{ $finder->why($p, $pick->price) }}</p>

                        <ul class="grid grid-cols-2 gap-3 sm:grid-cols-5">
                            @foreach (Paddle::SCORES as $key => [, $short])
                                @php($on = $key === $topFor)
                                <li @class(['relative flex flex-col items-center rounded-xl px-2 pt-5 pb-3 text-center', 'bg-court text-white' => $on, 'bg-court-soft text-navy' => ! $on])>
                                    @if ($on) <span class="absolute -top-3 rounded-full bg-ball px-2.5 text-sm font-bold whitespace-nowrap text-navy">Top for you</span> @endif
                                    <span @class(['grid size-10 place-items-center rounded-full bg-white', 'text-court'])><x-icon :name="$scoreIcons[$key]" class="size-5" /></span>
                                    <b class="mt-2 font-display text-[24px] leading-[27px] sm:text-[28px] sm:leading-8">{{ Paddle::score($p->scores()[$key]) }}</b>
                                    <span class="font-bold">{{ $short }}</span>
                                </li>
                            @endforeach
                        </ul>

                        <div class="grid items-center gap-4 border-t border-line pt-5 sm:grid-cols-[auto_minmax(0,1fr)] sm:gap-6">
                            <div>
                                <p class="text-muted">Best price today</p>
                                <b class="font-display text-[30px] leading-[33px] sm:text-[40px] sm:leading-[44px]">{{ Paddle::dollars($pick->price?->price_cents ?? $p->rrp_cents) ?? 'Not listed' }}</b>
                                @if ($p->rrp_cents) <p class="text-muted">RRP {{ Paddle::dollars($p->rrp_cents) }} · inc GST</p> @endif
                            </div>
                            <div class="flex flex-col gap-2.5">
                                @if ($pick->price)
                                    <a href="{{ $pick->price->url }}" target="_blank" rel="sponsored noopener" class="flex min-h-14 items-center justify-between gap-3 rounded-xl border-2 border-[#e0a800] bg-ball px-6 font-bold text-navy no-underline hover:brightness-95">
                                        <span class="text-base sm:text-lg">Buy now at {{ $pick->price->shop->name }}</span><span class="whitespace-nowrap">{{ Paddle::dollars($pick->price->price_cents) }} ›</span>
                                    </a>
                                @endif
                                @foreach ($others as $price)
                                    <a href="{{ $price->url }}" target="_blank" rel="sponsored noopener" class="flex min-h-12 items-center justify-between gap-3 rounded-xl bg-court px-6 font-bold text-white no-underline hover:bg-court-deep">
                                        <span>Or buy at {{ $price->shop->name }}</span><span class="whitespace-nowrap">{{ Paddle::dollars($price->price_cents) }} ›</span>
                                    </a>
                                @endforeach
                            </div>
                        </div>
                        <a href="{{ $p->url() }}" class="site-link self-start underline underline-offset-2">Read the full {{ $p->fullName() }} review ›</a>
                    </div>
                </article>
            @else
                <div class="site-card mt-6 px-6 py-12 text-center">
                    <p class="site-h3">No paddles match all of that yet.</p>
                    <p class="mx-auto mt-2 max-w-[560px] text-muted">Try a bigger budget or fewer filters. We add paddles as we check their specs and Australian prices.</p>
                    <a href="{{ route('gear', $finder->query()) }}#finder-steps" class="site-btn-primary mt-5 min-h-12">Change my answers</a>
                </div>
            @endif
        </div>
    </section>
    </x-block>

    @if ($top->count() > 1)
        <x-block name="compare" label="Our pick against the next two" live="the paddles that match each search">
        <section class="site-wrap flex flex-col gap-5 py-8 sm:py-10">
            <div>
                <x-gear.heading title="Our pick against the next {{ $top->count() === 2 ? 'one' : 'two' }}" />
                <p class="mt-2 text-muted">Scores are out of 10 and come from each paddle’s specs. <a href="{{ route('gear.scoring') }}" class="site-link underline underline-offset-2">How we score</a></p>
            </div>
            @include('gear.partials.compare', ['rows' => $top])
        </section>
        </x-block>
    @endif

    @if ($next->isNotEmpty())
        <section class="site-wrap flex flex-col gap-4 pb-6" aria-labelledby="next-h">
            <h2 id="next-h" class="site-h2">The next {{ $next->count() }}</h2>
            <ol class="grid gap-3 sm:grid-cols-2 lg:grid-cols-5" start="4">
                @foreach ($next as $row)
                    <li class="rounded-xl border border-line bg-white p-4">
                        <span class="font-bold text-court">{{ $row->match }}% match</span>
                        <a href="{{ $row->paddle->url() }}" class="mt-1 block font-display text-lg font-bold text-navy no-underline hover:text-court sm:text-xl">{{ $row->paddle->fullName() }}</a>
                        <span class="text-muted">{{ Paddle::dollars($row->price?->price_cents ?? $row->paddle->rrp_cents) ?? 'Price not listed' }}</span>
                    </li>
                @endforeach
            </ol>
        </section>
    @endif

    <x-block name="next-steps" label="Not quite right and try before you buy">
    <section class="site-wrap grid gap-5 pt-4 pb-10 sm:pb-14 md:grid-cols-2">
        <div class="rounded-2xl bg-ball-soft p-7">
            <h2 class="font-display text-[26px] leading-[29px] font-bold sm:text-[32px] sm:leading-9">Not quite right?</h2>
            <p class="mt-2 text-muted">See the next 5 matches, or change one thing and run it again.</p>
            <div class="mt-5 flex flex-wrap gap-2.5">
                @foreach ($tweaks as $label => $query)
                    <a href="{{ route('gear.results', $query) }}" @class(['inline-flex min-h-12 items-center rounded-xl border-2 border-navy px-4 font-bold no-underline', 'bg-navy text-white hover:bg-court-deep' => $loop->first, 'bg-white text-navy hover:bg-court-soft' => ! $loop->first])>{{ $label }}</a>
                @endforeach
                <a href="{{ route('gear', $finder->query()) }}#finder-steps" class="inline-flex min-h-12 items-center rounded-xl border-2 border-navy bg-white px-4 font-bold text-navy no-underline hover:bg-court-soft">Change my answers</a>
            </div>
        </div>
        <div class="rounded-2xl bg-gum-soft p-7">
            <h2 class="font-display text-[26px] leading-[29px] font-bold sm:text-[32px] sm:leading-9">Try before you buy{{ $state ? ' in '.Venue::STATE_NAMES[$state] : '' }}</h2>
            <p class="mt-2 text-muted">Most clubs have spare paddles to try. Ask to hit with one at a social session first.</p>
            <a href="{{ route('explore.clubs', array_filter(['state' => $state])) }}" class="site-link mt-4 inline-block underline underline-offset-2">Find a club near you ›</a>
        </div>
    </section>
    </x-block>

    <x-block name="banner" label="Got your paddle banner">
    <x-gear.banner title="Got your paddle?" text="Find a game near you this week. Sessions, clubs and courts across Australia." button="Find a game" :href="route('calendar', $state ? ['state' => strtolower($state)] : [])"
        :link="$pick ? 'Rate your new paddle' : null" :link-href="$pick ? $pick->paddle->url().'#reviews' : null" />
    </x-block>
</x-site>
