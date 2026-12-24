@php
    use App\Models\Club;
    use App\Models\Paddle;
    use App\Support\Gear\PaddleFinder;

    $a = $finder->answers;
    $levelColours = ['new' => 'var(--color-level-new)', 'beginner' => 'var(--color-level-beginner)', 'intermediate' => 'var(--color-level-intermediate)', 'advanced' => 'var(--color-level-advanced)', 'open' => 'var(--color-level-open)'];
    $styleIcons = ['power' => 'zap', 'all_court' => 'scale', 'control' => 'map-pin'];
    $moreIcons = ['power' => 'zap', 'control' => 'map-pin', 'spin' => 'rotate-cw', 'hand_speed' => 'arrow-right', 'forgiveness' => 'shield'];
    $weightIcons = ['light' => 'minus', 'mid' => 'plus', 'heavy' => 'plus-plus'];
    // Paddle outlines for step 5: widebody is wide and short, elongated narrow and long.
    $shapeSizes = ['widebody' => 'h-11 w-8', 'hybrid' => 'h-12 w-7', 'elongated' => 'h-[52px] w-6'];
    $moreFilters = [
        'core' => ['Core thickness', collect(PaddleFinder::CORES)->map(fn ($core) => $core[0])->all(), 'Any'],
        'face' => ['Face material', Paddle::FACES, 'Any'],
        'grip' => ['Grip size', collect(PaddleFinder::GRIPS)->map(fn ($grip) => $grip[0])->all(), 'Any'],
        'handle' => ['Handle length', collect(PaddleFinder::HANDLES)->map(fn ($handle) => $handle[0])->all(), 'Any'],
        'core_type' => ['Core type', Paddle::CORE_TYPES, 'Any'],
        'brand' => ['Brand', $brandOptions->all(), 'Any brand'],
        'shop' => ['Buy from', ['brand-store' => 'Brand’s own store', ...$shopOptions->all()], 'Any Australian shop'],
    ];
    // Stays open when the page comes back with one of these already set.
    $moreOpen = collect(array_keys($moreFilters))->contains(fn ($key) => filled($a[$key])) || $a['also'];
    $card = 'rounded-2xl border border-line bg-white p-5 sm:p-6';
    $stepIcon = 'grid size-12 shrink-0 place-items-center rounded-full';
    $counts = $stats;
    // Always all four, even at 0, so the hero keeps its shape while the catalogue fills up.
    $stats = [
        ['value' => number_format($stats['paddles']), 'label' => 'Paddles reviewed', 'edge' => 'border-ball'],
        ['value' => number_format($stats['brands']), 'label' => 'Brands', 'edge' => 'border-gum'],
        ['value' => number_format($stats['shops']), 'label' => 'Retailers', 'edge' => 'border-white'],
        ['value' => number_format($stats['runs']), 'label' => 'Players matched', 'edge' => 'border-ball'],
    ];
    $crumbs = [['Home', route('home')], ['Gear', route('gear')]];
@endphp

<x-site :title="page_text('gear.title')" description="Which pickleball paddle should you buy? Tell us how you play and get your top 3 paddles, scored the same way and with Australian prices."
    :canonical="route('gear')" :breadcrumbs="$crumbs" :faqs-in-page="true" layout="gear">
    <form method="GET" action="{{ route('gear.results') }}" x-data="gearFinder(@js(route('gear.count')), @js($matching), @js($finder->heard()))" @change="refresh()" @input.debounce.600ms="$event.target.name === 'q' && refresh()">
        <x-block name="hero" label="Heading and describe your game" live="the Paddle Finder form">
        <section class="bg-court text-white">
            <div class="site-wrap grid items-start gap-8 pt-8 pb-10 sm:pb-14 lg:grid-cols-[minmax(0,1.65fr)_minmax(0,1fr)] lg:gap-12">
                <div class="min-w-0">
                    <nav aria-label="Breadcrumb" class="flex flex-wrap gap-1.5 font-bold">
                        <a href="{{ route('home') }}" class="text-white underline underline-offset-2 hover:text-ball">Home</a><span aria-hidden="true">›</span>
                        <span aria-current="page">Gear</span>
                    </nav>
                    <h1 class="mt-5 font-display text-[32px] leading-[35px] font-bold sm:text-[60px] sm:leading-[64px]">{{ page_text('gear.title') }}</h1>
                    <p class="mt-3 font-display text-[19px] leading-[24px] font-semibold sm:text-2xl sm:leading-7">{{ page_text('gear.subtitle') }}</p>
                    <div class="mt-4 flex flex-wrap gap-2">
                        <span class="rounded-full bg-white px-3.5 py-1 font-bold text-navy">Free, no sign-up</span>
                        <span class="rounded-full border-2 border-white px-3.5 py-1 font-bold">Independent rankings</span>
                    </div>

                    <div class="mt-6 rounded-2xl bg-white p-5 text-navy shadow-[0_12px_32px_rgb(15_27_45/0.25)] sm:p-6">
                        <label for="q" class="font-display text-xl leading-[23px] font-bold sm:text-2xl sm:leading-7">{{ page_text('gear.describe_title') }}</label>
                        <textarea id="q" name="q" rows="6" maxlength="1000" placeholder="{{ page_text('gear.describe_placeholder') }}"
                            class="site-field mt-3 min-h-40 resize-y py-3 leading-7">{{ $a['q'] }}</textarea>
                        <p class="mt-2 text-muted">{{ page_text('gear.describe_hint') }}</p>
                        <div class="mt-4 flex flex-wrap items-center gap-x-6 gap-y-3">
                            <button class="site-btn-ball min-h-14 px-7 text-base sm:text-lg">Find my top 3 paddles</button>
                            <a href="#finder-steps" class="site-link underline underline-offset-2">or pick filters below <span aria-hidden="true">↓</span></a>
                        </div>
                    </div>
                </div>

                <dl class="grid grid-cols-2 gap-3 lg:mt-24">
                    @foreach ($stats as $stat)
                        <div class="flex flex-col-reverse rounded-xl border-t-4 {{ $stat['edge'] }} bg-court-deep p-4 sm:p-5">
                            <dt class="font-bold">{{ $stat['label'] }}</dt>
                            <dd class="font-display text-[30px] leading-[33px] font-bold tabular-nums sm:text-[44px] sm:leading-[48px]">{{ $stat['value'] }}</dd>
                        </div>
                    @endforeach
                </dl>
            </div>
        </section>
        </x-block>

        <x-block name="steps" label="Paddle Finder steps" live="the Paddle Finder form">
        <section id="finder-steps" class="site-wrap scroll-mt-24 py-8 sm:py-16" aria-labelledby="finder-steps-h">
            <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
                <x-gear.heading id="finder-steps-h" title="Or choose what matters to you" />
                <p class="max-w-[420px] text-muted">Pick as many as you like. Leave a step blank if you don’t mind. The count at the bottom updates as you go.</p>
            </div>
            <div class="flex flex-col gap-5">
                {{-- Step 1: level --}}
                <fieldset class="{{ $card }}">
                    <legend class="sr-only">Step 1: Your level</legend>
                    <div class="flex items-center gap-4" aria-hidden="true">
                        <span class="{{ $stepIcon }} bg-court-soft text-court"><x-icon name="chart-column" class="size-5" /></span>
                        <div><p class="font-bold text-muted">Step 1</p><p class="font-display text-xl font-bold sm:text-2xl">Your level</p></div>
                    </div>
                    <div class="mt-5 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
                        @foreach (Club::LEVELS as $key => $name)
                            <label class="group flex min-h-16 cursor-pointer items-center gap-3 rounded-xl border-2 border-line-strong/50 bg-white px-4 py-3 transition hover:border-(--c) has-checked:border-(--c) has-checked:bg-(--c) has-checked:text-white has-focus-visible:ring-2 has-focus-visible:ring-court"
                                style="--c: {{ $levelColours[$key] }}" @pointerdown="arm($el.querySelector('input'))">
                                <input type="radio" name="level" value="{{ $key }}" @checked($a['level'] === $key) class="sr-only" @click="clear($el)">
                                <span class="size-4 shrink-0 rounded-full bg-(--c) group-has-checked:bg-white"></span>
                                <span><b class="block">{{ $name }}</b><span class="text-sm opacity-80">DUPR {{ PaddleFinder::LEVEL_DUPR[$key] }}</span></span>
                            </label>
                        @endforeach
                    </div>
                    <p class="mt-4 text-muted">Bands match DUPR ratings. Not sure? <a href="{{ route('soon', 'find-my-level') }}" class="site-link underline underline-offset-2">Take the 2-minute level quiz</a></p>
                </fieldset>

                <div class="grid gap-5 lg:grid-cols-2">
                    {{-- Step 2: style --}}
                    <fieldset class="{{ $card }}">
                        <legend class="sr-only">Step 2: How you like to play</legend>
                        <div class="flex items-center gap-4" aria-hidden="true">
                            <span class="{{ $stepIcon }} bg-gum-soft text-gum-text"><x-icon name="target" class="size-5" /></span>
                            <div><p class="font-bold text-muted">Step 2</p><p class="font-display text-xl font-bold sm:text-2xl">How you like to play</p></div>
                        </div>
                        <div class="mt-5 grid gap-3 sm:grid-cols-3">
                            @foreach (PaddleFinder::STYLES as $key => [$name, $note])
                                <label class="relative flex cursor-pointer flex-col items-start gap-1 rounded-xl border-2 border-line-strong/50 p-4 transition hover:border-court has-checked:border-court has-checked:bg-court-soft has-focus-visible:ring-2 has-focus-visible:ring-court"
                                    @pointerdown="arm($el.querySelector('input'))">
                                    <input type="radio" name="style" value="{{ $key }}" @checked($a['style'] === $key) class="peer sr-only" @click="clear($el)">
                                    <span class="mb-2 grid size-10 place-items-center rounded-full bg-court-soft text-court peer-checked:bg-court peer-checked:text-white"><x-icon :name="$styleIcons[$key]" class="size-5" /></span>
                                    <b>{{ $name }}</b>
                                    <span class="text-sm text-muted">{{ $note }}</span>
                                    <span class="absolute top-3 right-3 hidden size-7 place-items-center rounded-full bg-court text-white peer-checked:grid"><x-icon name="check" class="size-4" /></span>
                                </label>
                            @endforeach
                        </div>
                    </fieldset>

                    {{-- Step 3: budget --}}
                    <fieldset class="rounded-2xl border border-ball/60 bg-ball-soft p-5 sm:p-6">
                        <legend class="sr-only">Step 3: Your budget</legend>
                        <div class="flex items-center gap-4" aria-hidden="true">
                            <span class="{{ $stepIcon }} bg-ball text-navy"><x-icon name="dollar-sign" class="size-5" /></span>
                            <div><p class="font-bold text-muted">Step 3</p><p class="font-display text-xl font-bold sm:text-2xl">Your budget</p><p class="text-muted">AUD, inc GST</p></div>
                        </div>
                        <div class="mt-5 flex flex-wrap gap-2.5">
                            @foreach (PaddleFinder::BUDGETS as $key => [$label])
                                <label class="inline-flex min-h-12 cursor-pointer items-center gap-2 rounded-full border-2 border-line-strong bg-white px-5 font-bold transition hover:border-navy has-checked:border-navy has-checked:bg-navy has-checked:text-white has-focus-visible:ring-2 has-focus-visible:ring-court"
                                    @pointerdown="arm($el.querySelector('input'))">
                                    <input type="radio" name="budget" value="{{ $key }}" @checked($a['budget'] === $key && $a['max'] === null) class="peer sr-only" @click="clear($el)">
                                    {{ $label }} <x-icon name="check" class="hidden size-4 peer-checked:block" />
                                </label>
                            @endforeach
                        </div>
                        {{-- A budget from the description ("$250") comes along until a button is picked. --}}
                        @if ($a['max'] !== null && ! request()->filled('budget'))
                            <input type="hidden" name="max" value="{{ $a['max'] }}">
                        @endif
                        <input type="hidden" name="sale" value="0">
                        <label class="mt-5 inline-flex cursor-pointer items-center gap-3 font-bold">
                            <input type="checkbox" name="sale" value="1" @checked($a['sale']) class="size-6 accent-court">
                            Count sale prices
                        </label>
                    </fieldset>
                </div>

                <div class="grid gap-5 lg:grid-cols-2">
                    {{-- Step 4: more of --}}
                    <fieldset class="{{ $card }}">
                        <legend class="sr-only">Step 4: What you want more of. Pick up to two.</legend>
                        <div class="flex items-center gap-4" aria-hidden="true">
                            <span class="{{ $stepIcon }} bg-[#efe8fb] text-level-advanced"><x-icon name="star" class="size-5" /></span>
                            <div><p class="font-bold text-muted">Step 4</p><p class="font-display text-xl font-bold sm:text-2xl">What you want more of</p><p class="text-muted">Pick up to two. These count most in your match score.</p></div>
                        </div>
                        <div class="mt-5 flex flex-wrap gap-2.5">
                            @foreach (PaddleFinder::MORE as $key => [$label])
                                <label class="inline-flex min-h-12 cursor-pointer items-center gap-2 rounded-full border-2 border-line-strong bg-white px-5 font-bold transition hover:border-gum-text has-checked:border-gum has-checked:bg-gum has-disabled:cursor-not-allowed has-disabled:opacity-50 has-focus-visible:ring-2 has-focus-visible:ring-court">
                                    <input type="checkbox" name="more[]" value="{{ $key }}" @checked(in_array($key, $a['more'], true)) class="peer sr-only">
                                    <x-icon :name="$moreIcons[$key]" class="size-4" /> {{ $label }} <x-icon name="check" class="hidden size-4 peer-checked:block" />
                                </label>
                            @endforeach
                        </div>
                    </fieldset>

                    {{-- Step 5: shape --}}
                    <fieldset class="{{ $card }}">
                        <legend class="sr-only">Step 5: Paddle shape</legend>
                        <div class="flex items-center gap-4" aria-hidden="true">
                            <span class="{{ $stepIcon }} bg-court-soft text-court">
                                <span class="relative h-5 w-3.5 rounded-[7px_7px_5px_5px] border-2 border-current"><span class="absolute -bottom-1.5 left-1/2 h-1.5 w-1 -translate-x-1/2 bg-current"></span></span>
                            </span>
                            <div><p class="font-bold text-muted">Step 5</p><p class="font-display text-xl font-bold sm:text-2xl">Paddle shape</p></div>
                        </div>
                        <div class="mt-5 grid grid-cols-3 gap-3">
                            @foreach (Paddle::SHAPES as $key => [$name, $note])
                                <label class="flex cursor-pointer flex-col items-center gap-1 rounded-xl border-2 border-line-strong/50 p-3 text-center transition hover:border-court has-checked:border-court has-checked:bg-court-soft has-focus-visible:ring-2 has-focus-visible:ring-court sm:p-4"
                                    @pointerdown="arm($el.querySelector('input'))">
                                    <input type="radio" name="shape" value="{{ $key }}" @checked($a['shape'] === $key) class="sr-only" @click="clear($el)">
                                    <span class="mb-2 grid size-16 place-items-center rounded-lg bg-court-soft" aria-hidden="true">
                                        <span class="relative {{ $shapeSizes[$key] }} -mt-2 rounded-[10px_10px_8px_8px] border-[3px] border-court bg-white"><span class="absolute -bottom-3 left-1/2 h-3 w-1.5 -translate-x-1/2 rounded-b bg-court"></span></span>
                                    </span>
                                    <b>{{ $name }}</b>
                                    <span class="text-sm text-muted">{{ $note }}</span>
                                </label>
                            @endforeach
                        </div>
                    </fieldset>
                </div>

                {{-- Step 6: weight --}}
                <fieldset class="{{ $card }}">
                    <legend class="sr-only">Step 6: Weight</legend>
                    <div class="flex items-center gap-4" aria-hidden="true">
                        <span class="{{ $stepIcon }} bg-gum-soft text-gum-text"><x-icon name="weight" class="size-5" /></span>
                        <div><p class="font-bold text-muted">Step 6</p><p class="font-display text-xl font-bold sm:text-2xl">Weight</p></div>
                    </div>
                    <div class="mt-5 grid gap-3 sm:grid-cols-3">
                        @foreach (Paddle::WEIGHTS as $key => [$name, , , $note])
                            <label class="flex cursor-pointer flex-col items-start gap-1 rounded-xl border-2 border-line-strong/50 p-4 transition hover:border-court has-checked:border-court has-checked:bg-court-soft has-focus-visible:ring-2 has-focus-visible:ring-court"
                                @pointerdown="arm($el.querySelector('input'))">
                                <input type="radio" name="weight" value="{{ $key }}" @checked($a['weight'] === $key) class="sr-only" @click="clear($el)">
                                <span class="mb-2 grid size-10 place-items-center rounded-full bg-court-soft text-court"><x-icon :name="$weightIcons[$key]" class="size-5" /></span>
                                <b>{{ $name }}</b>
                                <span class="text-sm text-muted">{{ $note }}</span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>

                {{-- More filters --}}
                <details class="group rounded-2xl border-2 border-court bg-court-soft" @if ($moreOpen) open @endif>
                    <summary class="flex min-h-16 cursor-pointer list-none flex-wrap items-center justify-between gap-2 px-5 py-3 sm:px-6 [&::-webkit-details-marker]:hidden">
                        <span class="font-display text-xl font-bold text-court sm:text-2xl">More filters ({{ count($moreFilters) + 1 }})</span>
                        <span class="font-bold text-court">Core, face, grip, handle, brand, shop and more <span class="group-open:hidden">+</span><span class="hidden group-open:inline">−</span></span>
                    </summary>
                    <div class="grid gap-4 border-t border-court/20 bg-white p-5 sm:grid-cols-2 sm:p-6 lg:grid-cols-4">
                        @foreach ($moreFilters as $name => [$label, $options, $any])
                            <label class="flex flex-col gap-1.5">
                                <span class="font-bold">{{ $label }}</span>
                                <select name="{{ $name }}" class="min-h-12 cursor-pointer rounded-lg border-2 border-line-strong bg-white pr-10 pl-3 font-bold">
                                    <option value="">{{ $any }}</option>
                                    @foreach ($options as $value => $text)
                                        <option value="{{ $value }}" @selected((string) $a[$name] === (string) $value)>{{ $text }}</option>
                                    @endforeach
                                </select>
                            </label>
                        @endforeach
                        <fieldset class="flex flex-col gap-2 sm:col-span-2 lg:col-span-4">
                            <legend class="mb-1.5 font-bold">Also</legend>
                            <div class="flex flex-wrap gap-2">
                                @foreach (PaddleFinder::ALSO as $key => $label)
                                    <label class="site-chip font-normal has-checked:border-gum-text has-checked:bg-gum-soft has-checked:font-bold has-checked:text-gum-text">
                                        <input type="checkbox" name="also[]" value="{{ $key }}" @checked(in_array($key, $a['also'], true)) class="size-5 accent-gum-text">
                                        {{ $label }}
                                    </label>
                                @endforeach
                            </div>
                        </fieldset>
                    </div>
                </details>

                {{-- The match bar stays in view while the steps are picked. --}}
                <div class="sticky bottom-3 z-20 flex flex-wrap items-center justify-between gap-4 rounded-xl bg-navy py-3.5 pr-4 pl-5 text-white shadow-[0_12px_32px_rgb(15_27_45/0.25)] sm:pl-7" aria-live="polite">
                    <div class="flex min-w-0 flex-wrap items-center gap-x-5 gap-y-2">
                        <p><b class="font-display text-[28px] leading-[31px] text-ball tabular-nums sm:text-[36px] sm:leading-10" x-text="count">{{ $matching }}</b> <span class="text-base sm:text-lg" x-text="count === 1 ? 'paddle matches' : 'paddles match'">{{ $matching === 1 ? 'paddle matches' : 'paddles match' }}</span></p>
                        <div class="hidden flex-wrap gap-1.5 md:flex">
                            <template x-for="(chip, i) in heard.slice(0, 6)" :key="chip">
                                <span class="rounded-full px-2.5 py-0.5" :class="@js(array_values(Club::LEVELS)).some((name) => chip.startsWith(name + ' ')) ? 'bg-level-beginner font-bold' : 'border border-line-strong'" x-text="chip"></span>
                            </template>
                        </div>
                    </div>
                    <button class="site-btn-ball min-h-14 px-7 text-base max-sm:w-full sm:text-lg">Show my top 3 <span aria-hidden="true">→</span></button>
                </div>
            </div>
        </section>
        </x-block>
    </form>

    <x-block name="how" label="How the Paddle Finder works">
    <section class="bg-surface">
        <div class="site-wrap flex flex-col gap-7 py-8 sm:py-16">
            <x-gear.heading title="How the Paddle Finder works" />
            <div class="grid gap-5 md:grid-cols-3">
                @foreach ([
                    ['align-left', 'bg-court-soft text-court', '1. Every paddle sold here', $counts['paddles']
                        ? 'We list '.number_format($counts['paddles']).' '.str('paddle')->plural($counts['paddles']).' from '.$counts['brands'].' '.str('brand')->plural($counts['brands']).' that you can buy from Australian shops and brand stores, with specs and today’s prices.'
                        : 'We list paddles you can buy from Australian shops and brand stores, with specs and today’s prices.', null],
                    ['chart-column', 'bg-gum-soft text-gum-text', '2. Scored the same way', 'Weight, core, face and shape give every paddle a score out of 10 for power, control, spin, hand speed and forgiveness.', null],
                    ['user', 'bg-ball-soft text-navy', '3. Matched to you', 'Your level, style and budget decide which three come out on top.', ['How we score paddles', route('gear.scoring')]],
                ] as [$icon, $tone, $title, $text, $link])
                    <div class="rounded-2xl border border-line bg-white p-6">
                        <span class="grid size-14 place-items-center rounded-full {{ $tone }}"><x-icon :name="$icon" class="size-6" /></span>
                        <h3 class="mt-5 font-display text-xl font-bold sm:text-2xl">{{ $title }}</h3>
                        <p class="mt-2 text-muted">{{ $text }}
                            @if ($link) <a href="{{ $link[1] }}" class="site-link underline underline-offset-2">{{ $link[0] }}</a> @endif
                        </p>
                    </div>
                @endforeach
            </div>
        </div>
    </section>
    </x-block>

    <x-block name="trust" label="Why trust the Paddle Finder">
    <section class="bg-navy text-white">
        <div class="site-wrap grid items-center gap-8 py-8 sm:py-14 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.4fr)]">
            <div>
                <h2 class="font-display text-[28px] leading-[31px] font-bold sm:text-[40px] sm:leading-[44px]">{{ page_text('gear.trust_title') }}</h2>
                <p class="mt-3 text-base text-[#c9d3e3] sm:text-lg">{{ page_text('gear.trust_text') }}</p>
            </div>
            <ul class="grid overflow-hidden rounded-xl border border-[#2a3a55] sm:grid-cols-2">
                @foreach ([
                    ['shield', 'Independent', 'Commission never changes a ranking or a score.'],
                    ['scale', 'Same rules for all', 'One scoring formula for every paddle.'],
                    ['dollar-sign', 'Australian prices', 'In AUD with GST, from shops that ship here.'],
                    ['chart-column', 'Real DUPR bands', 'Levels match DUPR, not a made-up rating.'],
                ] as [$icon, $title, $text])
                    <li class="flex gap-4 border-[#2a3a55] p-5 max-sm:border-b sm:[&:nth-child(-n+2)]:border-b sm:[&:nth-child(odd)]:border-r">
                        <span class="grid size-11 shrink-0 place-items-center rounded-full bg-gum text-navy"><x-icon :name="$icon" class="size-5" /></span>
                        <span><b class="block text-base sm:text-lg">{{ $title }}</b><span class="text-[#c9d3e3]">{{ $text }}</span></span>
                    </li>
                @endforeach
            </ul>
        </div>
    </section>
    </x-block>

    @if ($brands->isNotEmpty())
        <x-block name="brands" label="Brands and shops">
        <section class="site-wrap flex flex-col gap-8 py-8 sm:gap-12 sm:py-16">
            <div class="flex flex-col gap-6">
                <div class="flex flex-wrap items-end justify-between gap-3">
                    <x-gear.heading title="Brands in the Paddle Finder" />
                    <a href="{{ route('gear.brands') }}" class="site-link underline underline-offset-2">See all {{ $brands->count() }} {{ str('brand')->plural($brands->count()) }} ›</a>
                </div>
                <ul class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
                    @foreach ($brands->sortByDesc('paddles_count')->take(18) as $brand)
                        <li>
                            <a href="{{ route('gear.paddles', ['brand' => $brand->slug]) }}" class="flex min-h-24 flex-col items-center justify-center rounded-xl border border-line bg-white p-3 text-center text-navy no-underline transition hover:border-court hover:shadow-md">
                                <b class="font-display text-lg sm:text-xl">{{ $brand->name }}</b>
                                <span class="text-muted">{{ $brand->paddles_count }} {{ str('paddle')->plural($brand->paddles_count) }}</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            </div>

            @if ($shops->isNotEmpty())
                <div class="flex flex-col gap-6">
                    <div class="flex flex-wrap items-end justify-between gap-3">
                        <x-gear.heading title="Where we check prices" intro="Australian shops and brands’ own stores. When a brand sells the exact paddle itself, we show that link first on a tie." />
                        <a href="{{ route('gear.brands') }}#shops" class="site-link underline underline-offset-2">See all shops ›</a>
                    </div>
                    <ul class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
                        @foreach ($shops->take(12) as $shop)
                            <li class="flex min-h-24 flex-col items-center justify-center rounded-xl border border-line bg-white p-3 text-center">
                                <b class="font-display text-lg leading-[22px] sm:text-xl sm:leading-6">{{ $shop->name }}</b>
                                <span class="text-muted">{{ $shop->kind() }}</span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </section>
        </x-block>
    @endif

    @php($faqs = \App\Models\Faq::forPath(request()->path()))
    @if ($faqs)
        <x-block name="faqs" label="Paddle Finder questions" live="questions from Content > FAQs">
        <section class="bg-court-soft">
            <div class="mx-auto flex max-w-[860px] flex-col gap-3 px-4 py-8 sm:px-6 sm:py-16">
                <div class="mb-3 flex flex-col items-center text-center">
                    <x-gear.heading title="Paddle Finder questions" intro="What players ask us most." class="items-center" />
                </div>
                @foreach ($faqs as $item)
                    <details class="group rounded-xl border border-line bg-white open:border-t-4 open:border-t-navy" @if ($loop->first) open @endif>
                        <summary class="flex min-h-16 cursor-pointer list-none items-center justify-between gap-4 px-5 py-3 text-base font-bold [&::-webkit-details-marker]:hidden sm:text-lg">
                            {{ $item['question'] }}
                            <span class="grid size-9 shrink-0 place-items-center rounded-full border-2 border-court text-court group-open:bg-court group-open:text-white" aria-hidden="true">
                                <span class="group-open:hidden">+</span><span class="hidden group-open:inline">−</span>
                            </span>
                        </summary>
                        <div class="px-5 pb-5">
                            @foreach (preg_split('/\R{2,}/', trim($item['answer'])) as $paragraph)
                                <p class="mt-2 first:mt-0">{!! nl2br(e($paragraph)) !!}</p>
                            @endforeach
                        </div>
                    </details>
                @endforeach
            </div>
        </section>
        </x-block>
    @endif

    <x-block name="sell" label="Banner for brands and shops">
    <x-gear.banner :title="page_text('gear.sell_title')" :text="page_text('gear.sell_text')" button="List your paddles" :href="route('contact')"
        link="Brand or shop? Claim your page" :link-href="route('contact')" />
    </x-block>
</x-site>
