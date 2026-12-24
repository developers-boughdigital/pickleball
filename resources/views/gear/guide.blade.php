@php
    use App\Models\Club;
    use App\Models\Paddle;

    $crumbs = [['Home', route('home')], ['Gear', route('gear')], ['Best paddles', route('gear.guides')], [$guide->short_title, $guide->url()]];
    $levelTone = ['new' => 'bg-level-new', 'beginner' => 'bg-level-beginner', 'intermediate' => 'bg-level-intermediate', 'advanced' => 'bg-level-advanced', 'open' => 'bg-level-open'];
    $paragraphs = fn (?string $text) => array_filter(preg_split('/\R{2,}/', trim((string) $text)));
    $quick = $items->take(4);
    $faqs = $guide->faqs ?? [];
    $schema = [
        array_filter([
            '@type' => 'Article',
            'headline' => $guide->title,
            'description' => $guide->standfirst,
            'datePublished' => $guide->published_at?->toIso8601String(),
            'dateModified' => $guide->updated_at->toIso8601String(),
            'author' => ['@type' => 'Organization', 'name' => 'The Dink Circle gear team'],
        ]),
        [
            '@type' => 'ItemList',
            'itemListElement' => $items->map(fn ($item, $i) => ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $item->paddle->fullName(), 'url' => $item->paddle->url()])->all(),
        ],
    ];
    if ($faqs) {
        $schema[] = [
            '@type' => 'FAQPage',
            'mainEntity' => collect($faqs)->map(fn ($faq) => ['@type' => 'Question', 'name' => $faq['question'], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $faq['answer']]])->all(),
        ];
    }
@endphp

<x-site :title="$guide->title" :description="$guide->standfirst" :canonical="$guide->url()" :noindex="$preview"
    :breadcrumbs="$crumbs" :schema="$schema" page-type="Article" layout="paddle-guide">
    @if ($preview)
        <p class="bg-ball-soft px-4 py-3 text-center ring-1 ring-ball"><strong>Draft preview.</strong> Only the gear team can see this guide until it’s published.</p>
    @endif

    <div class="bg-surface">
        <x-block name="article" label="Guide" live="this guide’s paddles, prices and write-ups">
        <article class="mx-auto flex max-w-[860px] flex-col gap-8 px-4 pt-8 pb-10 sm:pb-14 sm:px-6">
            <header>
                <nav aria-label="Breadcrumb" class="flex flex-wrap gap-1.5 text-muted">
                    @foreach (array_slice($crumbs, 1) as [$label, $href])
                        @if ($loop->last) <span>{{ $label }}</span>
                        @else <a href="{{ $href }}" class="text-court underline underline-offset-2 hover:text-court-deep">{{ $label }}</a><span aria-hidden="true">›</span> @endif
                    @endforeach
                </nav>
                <h1 class="mt-8 font-display text-[30px] leading-[33px] font-bold sm:text-[52px] sm:leading-[56px]">{{ $guide->title }}</h1>
                @if ($guide->standfirst) <p class="mt-3 text-lg leading-[29px] text-muted sm:text-xl sm:leading-8">{{ $guide->standfirst }}</p> @endif
                <p class="mt-4 text-muted">The Dink Circle gear team · Updated {{ $guide->updated_at->format('j M Y') }} · {{ $guide->readingMinutes() }} min read</p>
            </header>

            @if ($quick->isNotEmpty())
                <section class="site-card overflow-x-auto p-6" aria-labelledby="quick-h">
                    <h2 id="quick-h" class="font-bold">Quick picks</h2>
                    <table class="mt-3 w-full min-w-[440px] text-left">
                        <thead>
                            <tr class="border-b border-line"><th class="px-3 py-3">Paddle</th><th class="px-3 py-3">Best for</th><th class="px-3 py-3">From</th></tr>
                        </thead>
                        <tbody>
                            @foreach ($quick as $item)
                                <tr class="border-b border-line">
                                    <td class="px-3 py-3"><a href="#pick-{{ $loop->iteration }}" class="text-court underline underline-offset-2">{{ $item->paddle->fullName() }}</a></td>
                                    <td class="px-3 py-3">{{ \Illuminate\Support\Str::ucfirst($item->label) }}</td>
                                    <td class="px-3 py-3 tabular-nums">{{ Paddle::dollars($item->paddle->fromCents()) ?? '–' }}</td>
                                </tr>
                            @endforeach
                            @if ($items->count() > $quick->count())
                                <tr class="border-b border-line"><td colspan="3" class="px-3 py-3"><a href="#pick-{{ $quick->count() + 1 }}" class="text-navy no-underline hover:text-court">+ {{ $items->count() - $quick->count() }} more</a></td></tr>
                            @endif
                        </tbody>
                    </table>
                </section>
            @endif

            @foreach ($paragraphs($guide->intro) as $paragraph)
                <p class="-mt-3 text-base leading-[28px] first:mt-0 sm:text-lg sm:leading-8">{!! nl2br(e($paragraph)) !!}</p>
            @endforeach

            <section class="rounded-2xl bg-court-soft p-6" aria-labelledby="method-h">
                <h2 id="method-h" class="font-display text-[26px] leading-[29px] font-bold sm:text-[32px] sm:leading-9">How we picked and scored these</h2>
                @foreach ($paragraphs($guide->method ?: 'Every paddle gets a score out of 10 for power, control and touch, spin, hand speed and forgiveness, worked out from its weight, core, face, shape and swing weight. We only list paddles sold by Australian shops.') as $paragraph)
                    <p class="mt-3">{!! nl2br(e($paragraph)) !!}</p>
                @endforeach
                <a href="{{ route('gear.scoring') }}" class="mt-3 inline-block font-bold text-court underline underline-offset-2">Read the full scoring method ›</a>
            </section>

            @foreach ($items as $item)
                @php($p = $item->paddle)
                <section id="pick-{{ $loop->iteration }}" class="scroll-mt-24" aria-labelledby="pick-{{ $loop->iteration }}-h">
                    <h2 id="pick-{{ $loop->iteration }}-h" class="font-display text-[24px] leading-[29px] font-bold sm:text-[30px] sm:leading-9">{{ $loop->iteration }}. {{ $p->fullName() }}{{ $item->label ? ': '.$item->label : '' }}</h2>
                    <div class="mt-4 grid overflow-hidden rounded-2xl bg-white shadow-[0_12px_32px_rgb(15_27_45/0.10)] sm:grid-cols-[220px_minmax(0,1fr)]">
                        <div class="relative grid place-items-center bg-court-soft p-6">
                            <span class="absolute top-3 left-3 grid size-11 place-items-center rounded-full bg-navy font-display text-lg font-bold text-white sm:text-xl">{{ $loop->iteration }}</span>
                            <x-gear.image :paddle="$p" class="h-52 w-full max-w-[124px]">Paddle image</x-gear.image>
                        </div>
                        <div class="flex min-w-0 flex-col gap-3 p-5 sm:p-6">
                            <div class="flex flex-wrap items-start justify-between gap-3">
                                <div>
                                    <p class="font-bold text-muted">{{ $p->brand->name }}</p>
                                    <h3 class="font-display text-[24px] leading-[27px] font-bold sm:text-[28px] sm:leading-8">{{ $p->fullName() }}</h3>
                                </div>
                                <p class="text-right">
                                    <b class="block font-display text-[24px] leading-[27px] sm:text-[28px] sm:leading-8">{{ Paddle::dollars($p->fromCents()) ?? 'Price not listed' }}</b>
                                    @if ($p->rrp_cents && $p->rrp_cents !== $p->fromCents()) <span class="text-muted">RRP {{ Paddle::dollars($p->rrp_cents) }}</span> @endif
                                </p>
                            </div>
                            <div class="flex flex-wrap items-center gap-2">
                                @foreach ($p->levelKeys() as $key)
                                    <span class="rounded-full {{ $levelTone[$key] }} px-2.5 py-0.5 font-bold text-white">{{ Club::LEVELS[$key] }}</span>
                                @endforeach
                                <span class="text-muted">{{ $p->specLine(false) }}</span>
                            </div>
                            <dl class="grid grid-cols-3 gap-2">
                                @foreach ($p->topScores(3) as $key => $score)
                                    <div class="rounded-lg bg-surface px-2 py-2.5 text-center">
                                        <dt>{{ Paddle::SCORES[$key][1] }}</dt>
                                        <dd class="font-display text-xl font-bold sm:text-2xl">{{ Paddle::score($score) }}</dd>
                                    </div>
                                @endforeach
                            </dl>
                            <a href="{{ $p->url() }}" class="site-btn-primary mt-1 min-h-12 self-start">See more details</a>
                        </div>
                    </div>
                    @foreach ($paragraphs($item->writeup) as $paragraph)
                        <p class="mt-4 text-base leading-[28px] sm:text-lg sm:leading-8">{!! nl2br(e($paragraph)) !!}</p>
                    @endforeach
                </section>
            @endforeach

            @if ($guide->closing)
                <section aria-labelledby="closing-h">
                    <h2 id="closing-h" class="font-display text-[26px] leading-[29px] font-bold sm:text-[32px] sm:leading-9">{{ $guide->closing_title ?: 'Buying tips' }}</h2>
                    @foreach ($paragraphs($guide->closing) as $paragraph)
                        <p class="mt-3 text-base leading-[28px] sm:text-lg sm:leading-8">{!! nl2br(e($paragraph)) !!}</p>
                    @endforeach
                </section>
            @endif

            @if ($faqs)
                <section aria-labelledby="guide-faq-h">
                    <h2 id="guide-faq-h" class="font-display text-[26px] leading-[29px] font-bold sm:text-[32px] sm:leading-9">Questions</h2>
                    @foreach ($faqs as $faq)
                        <details class="border-b border-line py-4">
                            <summary class="cursor-pointer text-base font-bold sm:text-lg">{{ $faq['question'] }}</summary>
                            <p class="mt-3">{{ $faq['answer'] }}</p>
                        </details>
                    @endforeach
                </section>
            @endif

            <p class="text-muted">{{ page_text('gear.disclosure') }}</p>
        </article>
        </x-block>
    </div>

    <x-block name="banner" label="Still deciding banner">
    <x-gear.banner title="Still deciding?" text="Tell us how you play and get your own top 3 in 30 seconds." button="Use the Paddle Finder" :href="route('gear')"
        link="See all paddle reviews" :link-href="route('gear.paddles')" />
    </x-block>
</x-site>
