@php
    use App\Support\Seo\Schema;

    $url = $article->url();
    $category = $article->category;
    $crumbs = array_values(array_filter([
        ['Home', route('home')],
        ['Learn', route('learn')],
        ['Guides', route('university')],
        $category?->parent && $category->isOn() ? [$category->parent->name, $category->parent->url()] : null,
        $category?->isOn() ? [$category->name, $category->url()] : null,
        [$article->title, $url],
    ]));
    $description = $article->meta_description ?: $article->key_answer ?: $article->excerpt ?: str(\App\Support\Articles\Shortcodes::plainText((string) $article->body))->limit(155);
    $faq = collect($article->faq ?? [])->filter(fn ($item) => filled($item['question'] ?? null) && filled($item['answer'] ?? null))->values();
    $sources = collect($article->sources ?? [])->filter(fn ($item) => filled($item['title'] ?? null))->values();
    $schema = array_filter([
        Schema::article($article, $url, $description),
        $faq->isNotEmpty() ? Schema::faq($faq->map(fn ($item) => [$item['question'], $item['answer']])) : null,
    ]);
    $published = $article->published_at ?? $article->updated_at;
@endphp

<x-site :title="$article->meta_title ?: $article->title" :description="$description" :canonical="$url" :noindex="$preview"
    :image="$article->shareImageUrl()" :breadcrumbs="$crumbs" :schema="$schema" page-type="WebPage" layout="article">
    <x-block name="preview" label="Preview notice (editors only)">
    @if ($preview)
        <p class="bg-navy px-4 py-2 text-center font-bold text-white">
            Preview: {{ match (true) {
                $article->status === 'scheduled' && $article->published_at !== null => 'goes live '.$article->published_at->format('j M Y, g:i a'),
                $article->launch_batch => 'goes live with the launch batch',
                default => 'this article isn’t published',
            } }}. Only signed-in editors can see it.
        </p>
    @endif
    </x-block>

    <x-block name="article" label="The article">
    <article>
        <header class="border-b border-line bg-white">
            <div class="site-wrap max-w-[1100px] pt-6 pb-8">
                <nav aria-label="Breadcrumb" class="flex flex-wrap gap-2 text-muted">
                    @foreach (array_slice($crumbs, 0, -1) as [$label, $link])
                        <a href="{{ $link }}" class="site-link font-normal">{{ $label }}</a>@unless ($loop->last)<span aria-hidden="true">›</span>@endunless
                    @endforeach
                </nav>
                <h1 class="mt-4 max-w-[820px] font-display text-[28px] leading-[33px] font-bold sm:text-5xl sm:leading-[54px]">{{ $article->title }}</h1>
                <p class="mt-4 flex flex-wrap items-center gap-x-3 gap-y-2 text-muted">
                    @if ($article->levelLabel())
                        <span class="site-tag text-white" style="background: {{ $article->levelColour() }}">{{ $article->levelLabel() }}</span>
                    @endif
                    @if ($article->author) <span>By <span class="font-bold text-navy">{{ $article->author->name }}</span></span> @endif
                    <span><time datetime="{{ $published->toW3cString() }}">{{ $published->format('j F Y') }}</time></span>
                    @if ($article->content_updated_at && $article->content_updated_at->isAfter($published->copy()->addDay()))
                        <span>Updated <time datetime="{{ $article->content_updated_at->toW3cString() }}">{{ $article->content_updated_at->format('j F Y') }}</time></span>
                    @endif
                    <span>{{ $article->readingMinutes() }} min read</span>
                </p>
            </div>
        </header>

        <div class="site-wrap max-w-[1100px] py-8 pb-8 sm:pb-12 lg:grid lg:grid-cols-[minmax(0,1fr)_260px] lg:gap-12">
            <div class="min-w-0 max-w-[760px]">
                @if ($article->imageUrl())
                    <figure class="mb-8">
                        <img src="{{ $article->imageUrl() }}" alt="{{ $article->featured_image_alt }}" class="aspect-video w-full rounded-[20px] object-cover">
                        {{-- Openly licensed photos must credit the photographer and licence. --}}
                        @if ($article->featured_image_credit)
                            <figcaption class="mt-2 text-sm text-muted">{{ $article->featured_image_credit }}</figcaption>
                        @endif
                    </figure>
                @endif

                @if ($article->key_answer)
                    <section class="mb-8 rounded-[20px] border-l-8 border-court bg-court-soft p-6" aria-label="The short answer">
                        <p class="text-base leading-[25px] text-court-deep sm:text-lg sm:leading-7">{{ $article->key_answer }}</p>
                    </section>
                @endif

                @if (count($contents) > 2)
                    <details class="mb-8 rounded-xl border border-line bg-white p-4 lg:hidden">
                        <summary class="cursor-pointer font-bold">In this article</summary>
                        <ol class="mt-3 list-decimal space-y-1 pl-6">
                            @foreach ($contents as $item)
                                <li><a href="#{{ $item['id'] }}" class="site-link font-normal">{{ $item['text'] }}</a></li>
                            @endforeach
                        </ol>
                    </details>
                @endif

                {{-- The body was cleaned to a short list of safe tags when it was saved. --}}
                <div class="article-body site-prose">{!! $body !!}</div>

                @if ($faq->isNotEmpty())
                    <section class="mt-8 sm:mt-12" aria-labelledby="faq-heading">
                        <h2 id="faq-heading" class="site-h2">Frequently asked questions</h2>
                        <div class="mt-4 space-y-3">
                            @foreach ($faq as $item)
                                <details class="group rounded-xl bg-white p-5 shadow-[0_1px_2px_rgb(15_27_45/0.08)]" @if ($loop->first) open @endif>
                                    <summary class="flex cursor-pointer list-none items-center justify-between gap-4 font-bold">
                                        {{ $item['question'] }}
                                        <span class="grid size-8 shrink-0 place-items-center rounded-full border-2 border-court text-court group-open:rotate-45" aria-hidden="true">+</span>
                                    </summary>
                                    <p class="mt-3 text-base leading-[25px] sm:text-lg sm:leading-7">{{ $item['answer'] }}</p>
                                </details>
                            @endforeach
                        </div>
                    </section>
                @endif

                @if ($sources->isNotEmpty())
                    <section class="mt-8 sm:mt-12 border-t border-line pt-6" aria-labelledby="sources-heading">
                        <h2 id="sources-heading" class="site-h3">Sources</h2>
                        <ol class="mt-3 list-decimal space-y-1 pl-6 text-muted">
                            @foreach ($sources as $source)
                                <li>
                                    @if (filled($source['url'] ?? null) && preg_match('~^https?://~', $source['url']))
                                        <a href="{{ $source['url'] }}" target="_blank" rel="noopener" class="site-link font-normal">{{ $source['title'] }}</a>
                                    @else
                                        {{ $source['title'] }}
                                    @endif
                                </li>
                            @endforeach
                        </ol>
                    </section>
                @endif
            </div>

            @if (count($contents) > 2)
                <aside class="hidden lg:block">
                    <nav aria-label="In this article" class="sticky top-6 rounded-xl border border-line bg-white p-5">
                        <p class="font-bold">In this article</p>
                        <ol class="mt-3 space-y-2 text-[15px] leading-6">
                            @foreach ($contents as $item)
                                <li><a href="#{{ $item['id'] }}" class="text-muted no-underline hover:text-court">{{ $item['text'] }}</a></li>
                            @endforeach
                        </ol>
                    </nav>
                </aside>
            @endif
        </div>
    </article>
    </x-block>

    <x-block name="related" label="Keep reading">
    @if ($related->isNotEmpty())
        <section class="site-wrap max-w-[1100px] pb-8 sm:pb-12">
            <h2 class="site-h2">Keep reading</h2>
            <div class="mt-4 grid grid-cols-[repeat(auto-fill,minmax(min(280px,100%),1fr))] gap-6">
                @foreach ($related as $other)
                    <a href="{{ $other->url() }}" class="site-card flex flex-col gap-2 p-6 text-navy no-underline transition hover:shadow-[0_12px_32px_rgb(15_27_45/0.14)]">
                        <span class="site-h3 text-court">{{ $other->title }}</span>
                        @if ($other->excerpt ?: $other->key_answer) <span class="line-clamp-2 text-muted">{{ $other->excerpt ?: $other->key_answer }}</span> @endif
                    </a>
                @endforeach
            </div>
        </section>
    @endif
    </x-block>

    <x-block name="find" label="Find a game band">
    <section class="site-wrap max-w-[1100px] pb-10 sm:pb-16">
        <div class="flex flex-wrap items-center justify-between gap-6 rounded-[20px] bg-navy p-8 text-white">
            <p class="font-display text-2xl leading-[29px] font-bold sm:text-3xl sm:leading-9">Find a game near you</p>
            <a href="{{ route('play') }}" class="site-btn-ball min-h-14 px-6 text-base sm:text-lg">Search by suburb or postcode</a>
        </div>
    </section>
    </x-block>
</x-site>
