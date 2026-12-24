@php
    use App\Models\Club;
    use App\Models\Paddle;
    use App\Models\PaddleReview;
    use App\Models\Venue;
    use App\Support\Gear\PaddleFinder;

    $name = $paddle->fullName();
    $best = $prices->first();
    $crumbs = [['Home', route('home')], ['Gear', route('gear')], ['Paddles', route('gear.paddles')], [$paddle->brand->name, route('gear.paddles', ['brand' => $paddle->brand->slug])], [$paddle->name, $paddle->url()]];
    $levelTone = ['new' => 'bg-level-new', 'beginner' => 'bg-level-beginner', 'intermediate' => 'bg-level-intermediate', 'advanced' => 'bg-level-advanced', 'open' => 'bg-level-open'];
    $gallery = array_map(asset(...), array_values(array_filter([$paddle->image, ...($paddle->gallery ?? [])])));
    $paragraphs = fn (?string $text) => array_filter(preg_split('/\R{2,}/', trim((string) $text)));
    $specs = array_filter([
        'Weight' => $paddle->weight_g ? "{$paddle->weight_g} g (".number_format($paddle->weight_g / 28.35, 1).' oz)'.($paddle->weight_tolerance_g ? ", ±{$paddle->weight_tolerance_g} g" : '') : null,
        'Core' => $paddle->core_mm ? Paddle::number($paddle->core_mm).' mm '.($paddle->core_detail ?: (Paddle::CORE_TYPES[$paddle->core_type] ?? 'core')) : null,
        'Face' => $paddle->face_detail ?: (Paddle::FACES[$paddle->face] ?? null),
        'Shape' => Paddle::SHAPES[$paddle->shape][0] ?? null,
        'Length × width' => $paddle->length_in && $paddle->width_in ? Paddle::number($paddle->length_in).'" × '.Paddle::number($paddle->width_in).'"' : null,
        'Handle length' => $paddle->handle_in ? Paddle::number($paddle->handle_in).'"' : null,
        'Grip size' => $paddle->grip_in ? Paddle::number($paddle->grip_in).'"' : null,
        'Swing weight' => $paddle->swing_weight,
        'Twist weight' => Paddle::number($paddle->twist_weight),
        'Approval' => $paddle->approvals ?: ($paddle->usap_approved ? 'USA Pickleball approved' : null),
        'Cover' => $paddle->cover_included === null ? null : ($paddle->cover_included ? 'Included' : 'Not included'),
    ], fn ($value) => $value !== null && $value !== '');
    $schema = [array_filter([
        '@type' => 'Product',
        'name' => $name,
        'brand' => ['@type' => 'Brand', 'name' => $paddle->brand->name],
        'description' => $paddle->intro,
        'image' => $paddle->image ? asset($paddle->image) : null,
        'offers' => $prices->isEmpty() ? null : [
            '@type' => 'AggregateOffer',
            'priceCurrency' => 'AUD',
            'lowPrice' => number_format($prices->min('price_cents') / 100, 2, '.', ''),
            'highPrice' => number_format($prices->max('price_cents') / 100, 2, '.', ''),
            'offerCount' => $prices->count(),
        ],
    ])];
    if ($paddle->faqs) {
        $schema[] = [
            '@type' => 'FAQPage',
            'mainEntity' => collect($paddle->faqs)->map(fn ($faq) => ['@type' => 'Question', 'name' => $faq['question'], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $faq['answer']]])->all(),
        ];
    }
@endphp

<x-site :title="$name.' review'" :description="$paddle->intro ? \Illuminate\Support\Str::limit($paddle->intro, 155) : $name.' review: scores, specs and Australian prices.'"
    :canonical="$paddle->url()" :noindex="$preview" :breadcrumbs="$crumbs" :schema="$schema" page-type="ItemPage" layout="paddle">
    <div class="bg-surface" x-data="compareList(@js(['slug' => $paddle->slug, 'name' => $name]))">
        @if ($preview)
            <p class="bg-ball-soft px-4 py-3 text-center ring-1 ring-ball"><strong>Draft preview.</strong> Only the gear team can see this page until it’s published.</p>
        @endif
        @if (session('gear_status'))
            <p class="bg-gum-soft px-4 py-3 text-center font-bold text-gum-text" role="status">{{ session('gear_status') }}</p>
        @endif

        <x-block name="top" label="Paddle summary" live="this paddle’s details and prices">
        <div class="site-wrap pt-6 pb-8">
            <nav aria-label="Breadcrumb" class="flex flex-wrap gap-1.5 text-muted">
                @foreach ($crumbs as [$label, $href])
                    @if ($loop->last) <span>{{ $label }}</span>
                    @else <a href="{{ $href }}" class="text-court underline underline-offset-2 hover:text-court-deep">{{ $label }}</a><span aria-hidden="true">›</span> @endif
                @endforeach
            </nav>

            <article class="mt-6 grid overflow-hidden rounded-2xl bg-white shadow-[0_12px_32px_rgb(15_27_45/0.10)] lg:grid-cols-[440px_minmax(0,1fr)]" aria-labelledby="paddle-h">
                <div class="flex flex-col items-center gap-4 bg-court-soft p-6 sm:p-8" x-data="{ shown: @js($gallery[0] ?? null) }">
                    @if ($gallery)
                        <img :src="shown" src="{{ $gallery[0] }}" alt="{{ $name }}" class="h-[400px] w-full max-w-[280px] object-contain">
                        @if (count($gallery) > 1)
                            <div class="flex flex-wrap justify-center gap-2">
                                @foreach ($gallery as $path)
                                    <button type="button" @click="shown = @js($path)" class="size-14 overflow-hidden rounded-lg border-2 bg-white" :class="shown === @js($path) ? 'border-court' : 'border-white'" aria-label="Show photo {{ $loop->iteration }}">
                                        <img src="{{ $path }}" alt="" class="size-full object-contain">
                                    </button>
                                @endforeach
                            </div>
                        @endif
                    @else
                        <x-gear.image :paddle="$paddle" class="h-[400px] w-full max-w-[280px]">Main paddle image<br>{{ $name }}</x-gear.image>
                    @endif
                    @if ($paddle->colours)
                        <p class="text-center text-muted">{{ $paddle->colours }}</p>
                    @endif
                </div>

                <div class="flex min-w-0 flex-col gap-5 p-5 sm:p-8">
                    <p class="font-bold text-muted">{{ $paddle->brand->name }}{{ $paddle->brand->origin ? ' · '.$paddle->brand->origin : '' }}</p>
                    <h1 id="paddle-h" class="-mt-3 font-display text-[30px] leading-[33px] font-bold sm:text-5xl sm:leading-[52px]">{{ $name }} review</h1>
                    <div class="flex flex-wrap gap-2">
                        @foreach ($paddle->levelKeys() as $key)
                            <span class="rounded-full {{ $levelTone[$key] }} px-3 py-1 font-bold text-white">{{ Club::LEVELS[$key] }} {{ PaddleFinder::LEVEL_DUPR[$key] }}</span>
                        @endforeach
                        @foreach (array_keys($paddle->topScores(2)) as $key)
                            <span class="rounded-full bg-gum-soft px-3 py-1 font-bold text-gum-text">{{ Paddle::SCORES[$key][1] }}</span>
                        @endforeach
                    </div>
                    @if ($paddle->intro) <p class="text-base leading-[28px] sm:text-lg sm:leading-8">{{ $paddle->intro }}</p> @endif

                    @if ($paddle->pros || $paddle->cons)
                        <div class="grid gap-5 rounded-xl bg-surface p-5 sm:grid-cols-2">
                            @foreach (['Good' => [$paddle->pros, 'text-gum-text'], 'Not so good' => [$paddle->cons, 'text-[#b42318]']] as $heading => [$items, $tone])
                                @if ($items)
                                    <div>
                                        <h2 class="font-bold {{ $tone }}">{{ $heading }}</h2>
                                        <ul class="mt-2 list-disc space-y-1 pl-5">@foreach ($items as $item) <li>{{ $item }}</li> @endforeach</ul>
                                    </div>
                                @endif
                            @endforeach
                        </div>
                    @endif

                    <div class="flex flex-wrap items-center gap-x-6 gap-y-4">
                        <div>
                            <p class="text-muted">From</p>
                            <b class="font-display text-[30px] leading-[33px] sm:text-[40px] sm:leading-[44px]">{{ Paddle::dollars($paddle->fromCents()) ?? 'Price not listed' }}</b>
                            @if ($paddle->rrp_cents) <p class="text-muted">RRP {{ Paddle::dollars($paddle->rrp_cents) }} inc GST</p> @endif
                        </div>
                        @if ($prices->isNotEmpty())
                            <a href="#prices" class="site-btn-ball min-h-14 px-6 text-base sm:text-lg">Compare {{ $prices->count() }} {{ str('price')->plural($prices->count()) }}</a>
                        @endif
                        <button type="button" @click="toggle()" :disabled="full" class="site-btn-outline min-h-14 border-court px-6 text-base disabled:opacity-50 sm:text-lg"
                            x-text="picked ? 'Added to compare ✓' : 'Add to compare'">Add to compare</button>
                    </div>
                    <p class="text-muted">
                        Written by The Dink Circle gear team · Updated {{ $paddle->updated_at->format('j M Y') }} · Based on brand specs, not a lab test.
                        <a href="{{ route('gear.scoring') }}" class="text-court underline underline-offset-2">How we review</a>
                    </p>
                </div>
            </article>
        </div>
        </x-block>

        <x-block name="details" label="Scores, review, specs, prices and questions" live="this paddle’s details and prices">
        <div class="mx-auto flex max-w-[920px] flex-col gap-8 px-4 pb-10 sm:pb-14 sm:px-6">
            <section class="site-card p-6" aria-labelledby="scores-h">
                <h2 id="scores-h" class="font-display text-[26px] leading-[29px] font-bold sm:text-[32px] sm:leading-9">Scores</h2>
                <dl class="mt-4 flex flex-col gap-3">
                    @foreach (Paddle::SCORES as $key => [$label])
                        @php($score = $paddle->scores()[$key])
                        <div class="grid grid-cols-[150px_minmax(0,1fr)_40px] items-center gap-4">
                            <dt class="font-bold">{{ $label }}</dt>
                            <dd class="h-3 overflow-hidden rounded-full bg-court-soft" aria-hidden="true"><span class="block h-full rounded-full bg-court" style="width: {{ ($score ?? 0) * 10 }}%"></span></dd>
                            <dd class="tabular-nums">{{ Paddle::score($score) }}</dd>
                        </div>
                    @endforeach
                </dl>
                <p class="mt-4 text-muted">Out of 10, worked out from weight, core, face, shape and swing weight, the same way for every paddle. <a href="{{ route('gear.scoring') }}" class="text-court underline underline-offset-2">How we score</a></p>
            </section>

            @if ($paddle->good_for || $paddle->look_elsewhere)
                <section class="rounded-xl bg-gum-soft p-6" aria-labelledby="who-h">
                    <h2 id="who-h" class="font-display text-[26px] leading-[29px] font-bold sm:text-[32px] sm:leading-9">Who it’s for</h2>
                    <div class="mt-4 grid gap-6 sm:grid-cols-2">
                        @foreach (['Great for you if' => $paddle->good_for, 'Look elsewhere if' => $paddle->look_elsewhere] as $heading => $items)
                            @if ($items)
                                <div>
                                    <h3 class="font-display text-xl font-bold sm:text-2xl">{{ $heading }}</h3>
                                    <ul class="mt-2 list-disc space-y-1 pl-5">@foreach ($items as $item) <li>{{ $item }}</li> @endforeach</ul>
                                </div>
                            @endif
                        @endforeach
                    </div>
                </section>
            @endif

            @if ($paddle->review)
                <section class="site-card p-6" aria-labelledby="review-h">
                    <h2 id="review-h" class="font-display text-[26px] leading-[29px] font-bold sm:text-[32px] sm:leading-9">Our review</h2>
                    @foreach ($paragraphs($paddle->review) as $paragraph)
                        <p class="mt-4 text-base leading-[28px] sm:text-lg sm:leading-8">{!! nl2br(e($paragraph)) !!}</p>
                    @endforeach
                </section>
            @endif

            @if ($paddle->who_uses)
                <section class="site-card p-6" aria-labelledby="uses-h">
                    <h2 id="uses-h" class="font-display text-[26px] leading-[29px] font-bold sm:text-[32px] sm:leading-9">Who uses the {{ $paddle->name }}</h2>
                    @foreach ($paragraphs($paddle->who_uses) as $paragraph)
                        <p class="mt-4 text-base leading-[28px] sm:text-lg sm:leading-8">{!! nl2br(e($paragraph)) !!}</p>
                    @endforeach
                </section>
            @endif

            @if ($specs)
                <section class="site-card p-6" aria-labelledby="specs-h">
                    <h2 id="specs-h" class="font-display text-[26px] leading-[29px] font-bold sm:text-[32px] sm:leading-9">Specs</h2>
                    <table class="mt-4 w-full">
                        <tbody>
                            @foreach ($specs as $label => $value)
                                <tr class="border-b border-line">
                                    <th scope="row" class="w-1/2 px-3 py-3 text-left font-bold text-muted">{{ $label }}</th>
                                    <td class="px-3 py-3">{{ $value }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </section>
            @endif

            <section id="prices" class="site-card scroll-mt-24 p-6" aria-labelledby="prices-h">
                <h2 id="prices-h" class="font-display text-[26px] leading-[29px] font-bold sm:text-[32px] sm:leading-9">Where to buy in Australia</h2>
                @if ($prices->isEmpty())
                    <p class="mt-3 text-muted">We haven’t found an Australian shop selling it yet.</p>
                @else
                    <p class="mt-2 text-muted">Cheapest first.{{ $prices->max('checked_at') ? ' Prices checked '.$prices->max('checked_at')->format('j M Y').', inc GST.' : ' Prices inc GST.' }}</p>
                    <ul class="mt-4 flex flex-col gap-3">
                        @foreach ($prices as $price)
                            @php($own = $price->isBrandStore())
                            <li @class(['flex flex-wrap items-center justify-between gap-4 rounded-xl border-2 px-4 py-3.5', 'border-court bg-court-soft' => $own, 'border-line' => ! $own])>
                                <div class="min-w-0">
                                    <p class="flex flex-wrap items-center gap-2 text-base font-bold sm:text-lg">{{ $price->shop->name }}
                                        @if ($own) <span class="rounded-full bg-court px-2.5 py-0.5 text-sm text-white">Brand’s own store</span> @endif
                                    </p>
                                    <p class="text-muted">
                                        @if ($own)
                                            <span class="font-bold text-gum-text">✓ Exact paddle page{{ $price->shop->location ? ' · ships from '.$price->shop->location : '' }}</span>
                                        @else
                                            Australian shop{{ $price->in_stock ? ' · in stock' : ' · check stock' }}
                                        @endif
                                        @if ($price->on_sale) · <b class="text-[#a64b00]">On sale</b> @endif
                                        @if ($price->shop->promo()) · <span class="rounded bg-gum-soft px-1.5 font-bold text-gum-text">{{ $price->shop->promo() }}</span> @endif
                                    </p>
                                </div>
                                <div class="flex items-center gap-4">
                                    <b class="font-display text-[24px] sm:text-[28px]">{{ Paddle::dollars($price->price_cents) }}</b>
                                    <a href="{{ $price->url }}" target="_blank" rel="sponsored noopener" @class(['min-h-12', 'site-btn-primary' => $own, 'site-btn-outline border-court' => ! $own])>{{ $own ? 'Buy from '.$paddle->brand->name : 'Go to shop' }}</a>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
                <p class="mt-4 text-muted">{{ page_text('gear.disclosure') }}</p>
            </section>

            <section id="questions" class="site-card scroll-mt-24 p-6" aria-labelledby="qa-h">
                <h2 id="qa-h" class="font-display text-[26px] leading-[29px] font-bold sm:text-[32px] sm:leading-9">Questions and answers</h2>
                @foreach ([...($paddle->faqs ?? []), ...$paddle->questions->map(fn ($q) => ['question' => $q->question, 'answer' => $q->answer])->all()] as $item)
                    <details class="border-b border-line py-4" @if ($loop->first) open @endif>
                        <summary class="cursor-pointer text-base font-bold sm:text-lg">{{ $item['question'] }}</summary>
                        <p class="mt-3">{{ $item['answer'] }}</p>
                    </details>
                @endforeach
                @auth
                    <form method="POST" action="{{ route('gear.paddle.ask', $paddle) }}" class="mt-5">
                        @csrf
                        <label for="question" class="font-bold">Ask a question about this paddle</label>
                        <div class="mt-2 flex flex-wrap gap-3">
                            <input id="question" name="question" value="{{ old('question') }}" required minlength="8" maxlength="500" placeholder="Ask about the grip, weight, feel or sizing" class="site-field min-h-12 flex-1 text-base">
                            <button class="site-btn-outline min-h-12 border-court">Send</button>
                        </div>
                        @error('question') <p class="mt-1 text-[#b42318]">{{ $message }}</p> @enderror
                        <p class="mt-2 text-muted">Answered by our team. Your question shows here with its answer.</p>
                    </form>
                @else
                    <p class="mt-5 text-muted"><a href="{{ route('login') }}" class="text-court underline underline-offset-2">Sign in</a> to ask a question about this paddle. Our team answers, and the answer shows here.</p>
                @endauth
            </section>

            <section id="reviews" class="site-card scroll-mt-24 p-6" aria-labelledby="reviews-h" x-data="{ writing: @js($errors->review->any()) }">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2 id="reviews-h" class="font-display text-[26px] leading-[29px] font-bold sm:text-[32px] sm:leading-9">Player reviews</h2>
                    <button type="button" @click="writing = true; $nextTick(() => $refs.level?.focus())" class="site-btn-outline min-h-12 border-court">Write a review</button>
                </div>
                @forelse ($paddle->reviews as $review)
                    <article class="mt-4 border-b border-line pb-4">
                        <p class="text-base sm:text-lg" aria-label="{{ $review->rating }} out of 5"><span class="text-[#e0a800]">{{ str_repeat('★', $review->rating) }}</span><span class="text-line">{{ str_repeat('★', 5 - $review->rating) }}</span></p>
                        <p class="text-muted">{{ Club::LEVELS[$review->level] ?? '' }} · used {{ \Illuminate\Support\Str::lower(PaddleReview::USED_FOR[$review->used_for] ?? '') }} · {{ $review->state }} · {{ $review->created_at->format('M Y') }}</p>
                        <p class="mt-2">{!! nl2br(e($review->body)) !!}</p>
                    </article>
                @empty
                    <p class="mt-4 rounded-xl border-2 border-dashed border-line px-5 py-6 text-center text-muted">
                        No player reviews yet. Played with the {{ $paddle->name }}? Tell other Australian players what you think.<br>
                        Each review shows the player’s level band, how long they’ve used it, and state.
                    </p>
                @endforelse

                <div x-show="writing" x-cloak id="write-review" class="mt-5 rounded-xl bg-surface p-5">
                    @auth
                        <form method="POST" action="{{ route('gear.paddle.review', $paddle) }}" class="grid gap-4 sm:grid-cols-2">
                            @csrf
                            @foreach (['level' => ['Your level', Club::LEVELS], 'used_for' => ['How long you’ve used it', PaddleReview::USED_FOR], 'state' => ['Your state', array_combine(Venue::STATES, Venue::STATES)]] as $field => [$label, $options])
                                <label class="flex flex-col gap-1.5 font-bold">{{ $label }}
                                    <select name="{{ $field }}" @if ($field === 'level') x-ref="level" @endif required class="site-field min-h-12 text-base">
                                        <option value="">Choose</option>
                                        @foreach ($options as $value => $text) <option value="{{ $value }}" @selected(old($field) === $value)>{{ $text }}</option> @endforeach
                                    </select>
                                    @error($field, 'review') <span class="font-normal text-[#b42318]">{{ $message }}</span> @enderror
                                </label>
                            @endforeach
                            <fieldset class="flex flex-col gap-1.5">
                                <legend class="mb-1.5 font-bold">Your rating</legend>
                                <div class="flex gap-2">
                                    @foreach (range(1, 5) as $stars)
                                        <label class="site-chip px-3 has-checked:border-court has-checked:bg-court-soft"><input type="radio" name="rating" value="{{ $stars }}" @checked((int) old('rating') === $stars) required class="sr-only">{{ $stars }} ★</label>
                                    @endforeach
                                </div>
                            </fieldset>
                            <label class="flex flex-col gap-1.5 font-bold sm:col-span-2">What’s it like to play with?
                                <textarea name="body" rows="5" required minlength="30" maxlength="3000" class="site-field py-3 text-base font-normal">{{ old('body') }}</textarea>
                                @error('body', 'review') <span class="font-normal text-[#b42318]">{{ $message }}</span> @enderror
                            </label>
                            <div class="flex flex-wrap items-center gap-3 sm:col-span-2">
                                <button class="site-btn-primary min-h-12">Send my review</button>
                                <span class="text-muted">Our team checks each review before it shows.</span>
                            </div>
                        </form>
                    @else
                        <p><a href="{{ route('login') }}" class="text-court underline underline-offset-2">Sign in</a> to write a review. It takes about two minutes.</p>
                    @endauth
                </div>
            </section>

            @if ($similar->isNotEmpty())
                <section class="site-card p-6" aria-labelledby="similar-h">
                    <h2 id="similar-h" class="font-display text-[26px] leading-[29px] font-bold sm:text-[32px] sm:leading-9">Similar paddles</h2>
                    <ul class="mt-4 grid gap-4 sm:grid-cols-3">
                        @foreach ($similar as $other)
                            @php($top = collect($other->topScores(1)))
                            <li class="rounded-xl border border-line p-4">
                                <x-gear.image :paddle="$other" class="h-32 w-full">&nbsp;</x-gear.image>
                                <a href="{{ $other->url() }}" class="mt-3 block font-bold text-navy no-underline hover:text-court">{{ $other->fullName() }}</a>
                                <p class="mt-1">{{ Paddle::dollars($other->fromCents()) ?? 'Price not listed' }}@if ($top->isNotEmpty()) · {{ Paddle::SCORES[$top->keys()->first()][0] }} {{ Paddle::score($top->first()) }}@endif</p>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif
        </div>
        </x-block>

        {{-- Picked for comparing: shows once there are two or more. --}}
        <div x-show="list.length > 1" x-cloak class="fixed inset-x-3 bottom-3 z-30 mx-auto flex max-w-[640px] flex-wrap items-center justify-between gap-3 rounded-xl bg-navy px-5 py-3 text-white shadow-[0_12px_32px_rgb(15_27_45/0.3)]">
            <span><b x-text="list.length"></b> paddles picked to compare</span>
            <span class="flex items-center gap-3">
                <button type="button" @click="forget()" class="font-bold text-white underline underline-offset-2">Clear</button>
                <a :href="url" class="site-btn-ball min-h-11">Compare <span aria-hidden="true">→</span></a>
            </span>
        </div>
    </div>

    <x-block name="banner" label="Write a review banner">
    <x-gear.banner :title="'Played with the '.$paddle->name.'?'" text="Tell other Australian players what you think. It takes about two minutes." button="Write a review" href="#write-review"
        link="Not sure it’s for you? Use the Paddle Finder" :link-href="route('gear')" />
    </x-block>
</x-site>
