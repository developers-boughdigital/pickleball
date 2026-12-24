{{-- Every guide (/university/articles) and each category page (/university/{category}). The section is set in System Settings. --}}
@php
    use App\Http\Controllers\UniversityController;
    use App\Models\Article;

    $heading = match (true) {
        (bool) $category => $category->name,
        (bool) $tag => 'Articles on '.$tag->name,
        (bool) $search => 'Articles matching “'.$search.'”',
        (bool) $level => Article::LEVELS[$level][0].' articles',
        default => page_text('university.title'),
    };
    $intro = $category ? ($category->intro ?: $category->description) : page_text('university.intro');
    $crumbs = array_values(array_filter([
        ['Home', route('home')],
        ['Learn', route('learn')],
        ['Guides', route('university')],
        $category?->parent && $category->isOn() ? [$category->parent->name, $category->parent->url()] : null,
        $category?->isOn() ? [$category->name, $category->url()] : null,
    ]));
    $page = $articles->currentPage() > 1 ? ', page '.$articles->currentPage() : '';
    $filtered = $category || $tag || $search || $level;
@endphp

<x-site :title="($category?->meta_title ?: $heading).$page" :description="$category?->meta_description ?: $intro"
    :canonical="($category ? $category->url() : route('university')).($articles->currentPage() > 1 ? '?page='.$articles->currentPage() : '')"
    :noindex="(bool) ($tag || $search || $level)" :breadcrumbs="$crumbs" layout="articles">
    <x-block name="intro" label="Heading, topics and search">
    <section class="site-wrap pt-8 pb-8 sm:pt-10 sm:pb-12">
        <nav aria-label="Breadcrumb" class="flex flex-wrap gap-2 text-sm text-muted">
            @foreach (array_slice($crumbs, 0, -1) as [$label, $url])
                <a href="{{ $url }}" class="site-link font-normal">{{ $label }}</a><span aria-hidden="true">/</span>
            @endforeach
            <span class="font-bold text-navy" aria-current="page">{{ last($crumbs)[0] }}</span>
        </nav>

        <div class="mt-4 flex flex-col gap-6 lg:flex-row lg:items-end lg:justify-between">
            <div class="max-w-[680px]">
                <h1 class="font-display text-[28px] leading-[33px] font-bold sm:text-[44px] sm:leading-[50px]">{{ $heading }}</h1>
                <p class="mt-3 text-base leading-[25px] text-muted sm:text-lg sm:leading-7">{{ $intro }}</p>
            </div>
            @unless ($category)
                <form method="GET" action="{{ route('university') }}" class="flex w-full gap-3 lg:max-w-[420px]" role="search">
                    <label for="university-q" class="sr-only">Search the University</label>
                    <input id="university-q" name="q" type="search" value="{{ $search }}" placeholder="Search articles" class="site-field min-w-0 flex-1">
                    <button class="site-btn-primary min-h-14 px-6">Search</button>
                </form>
            @endunless
        </div>

        @if ($categories->isNotEmpty())
            <x-site.topic-rail class="mt-6" label="Categories" :items="[
                ['All topics', route('university'), ! $category],
                ...$categories->map(fn ($option) => [$option->name, $option->url(), $category && ($category->is($option) || $category->parent_id === $option->id)]),
            ]" />
        @endif

        @if ($category)
            {{-- Quieter than the topics above: small pills, each with its level's colour. --}}
            <nav aria-label="Filter by level" class="mt-4 flex flex-wrap items-center gap-1.5">
                <span class="mr-1 text-sm font-bold text-muted">Level</span>
                @foreach (['' => ['Any', null], ...Article::LEVELS] as $key => [$label, $colour])
                    <a href="{{ $category->url() }}{{ $key ? '?level='.$key : '' }}" @if ($key) rel="nofollow" @endif
                        @if ((string) $level === (string) $key) aria-current="page" @endif @class([
                            'inline-flex h-8 items-center gap-1.5 rounded-full px-3 text-sm font-semibold no-underline transition',
                            'bg-court-soft text-court-deep ring-1 ring-court' => (string) $level === (string) $key,
                            'text-navy hover:bg-white hover:ring-1 hover:ring-line' => (string) $level !== (string) $key,
                        ])>
                        @if ($colour) <span class="size-2 rounded-full" style="background: {{ $colour }}" aria-hidden="true"></span> @endif
                        {{ $label }}
                    </a>
                @endforeach
            </nav>
        @endif
    </section>
    </x-block>

    <x-block name="featured" label="Featured article">
    @if ($featured)
        <section class="site-wrap pb-10 sm:pb-20" aria-labelledby="featured-title">
            <article class="group relative grid gap-6 lg:grid-cols-[minmax(0,7fr)_minmax(0,5fr)] lg:gap-14">
                {{-- The image links too, but the title is the link screen readers get. --}}
                <a href="{{ $featured->url() }}" tabindex="-1" aria-hidden="true" class="relative block self-start overflow-hidden rounded-xl bg-court-soft">
                    @if ($featured->imageUrl())
                        <img src="{{ $featured->imageUrl() }}" alt="" class="aspect-[3/2] w-full object-cover transition duration-300 group-hover:scale-[1.02]">
                    @else
                        <span class="block aspect-[3/2] w-full"></span>
                    @endif
                    @if ($featured->category?->isOn())
                        <span class="absolute top-4 left-4 rounded-full bg-white/90 px-3 py-1 text-xs font-bold tracking-wide text-navy uppercase">{{ $featured->category->name }}</span>
                    @endif
                </a>

                <div class="flex flex-col lg:py-2">
                    <p class="flex items-center gap-2 text-sm font-bold tracking-wide text-muted uppercase">
                        <span class="size-2 rounded-full bg-court" aria-hidden="true"></span> Featured
                    </p>
                    <h2 id="featured-title" class="mt-3 font-display text-[24px] leading-[31px] font-bold sm:text-[36px] sm:leading-[44px]">
                        <a href="{{ $featured->url() }}" class="text-navy no-underline group-hover:text-court">{{ $featured->title }}</a>
                    </h2>
                    @if ($featured->excerpt ?: $featured->key_answer)
                        <p class="mt-4 line-clamp-4 text-base leading-[25px] text-muted sm:text-lg sm:leading-7">{{ $featured->excerpt ?: $featured->key_answer }}</p>
                    @endif
                    <p class="mt-4 flex flex-wrap items-center gap-x-4 gap-y-2 text-sm text-muted">
                        <span class="inline-flex items-center gap-1.5"><x-icon name="clock" class="size-4" /> {{ $featured->readingMinutes() }} min read</span>
                        <span class="inline-flex items-center gap-1.5"><x-icon name="calendar" class="size-4" /> <time datetime="{{ $featured->published_at->toDateString() }}">{{ $featured->published_at->format('j M Y') }}</time></span>
                        @if ($featured->levelLabel()) <span class="site-tag min-h-6 px-2 text-xs text-white" style="background: {{ $featured->levelColour() }}">{{ $featured->levelLabel() }}</span> @endif
                    </p>

                    @if ($points)
                        <ol class="mt-6 border-t border-line">
                            @foreach ($points as $i => $point)
                                <li class="border-b border-line">
                                    <a href="{{ $featured->url() }}#{{ $point['id'] }}" class="flex gap-4 py-4 text-navy no-underline hover:text-court">
                                        <span class="font-display font-bold text-court tabular-nums">{{ sprintf('%02d', $i + 1) }}</span>
                                        <span>{{ $point['text'] }}</span>
                                    </a>
                                </li>
                            @endforeach
                        </ol>
                    @endif
                </div>
            </article>
        </section>
    @endif
    </x-block>

    <x-block name="latest" label="Latest articles">
    @if ($articles->isNotEmpty() || ! $featured)
        <section class="site-wrap pb-10 sm:pb-20" aria-labelledby="latest-title">
            <div class="flex flex-wrap items-end justify-between gap-4">
                <h2 id="latest-title" class="font-display text-[24px] leading-[29px] font-bold sm:text-[40px] sm:leading-[46px]">{{ $search ? 'Results' : ($featured ? 'Latest articles' : 'Articles') }}</h2>

                @if ($articles->total() > 1)
                    <form method="GET" action="{{ url()->current() }}" class="flex items-center gap-2">
                        @foreach (['q' => $search, 'tag' => $tag?->slug, 'level' => $level] as $name => $value)
                            @if ($value) <input type="hidden" name="{{ $name }}" value="{{ $value }}"> @endif
                        @endforeach
                        <label for="article-sort" class="sr-only">Sort articles</label>
                        <span class="relative">
                            <select id="article-sort" name="sort" x-data x-on:change="$el.form.requestSubmit()"
                                class="min-h-11 cursor-pointer appearance-none rounded-full border-2 border-line-strong bg-white pr-10 pl-4 text-sm font-bold tracking-wide text-navy uppercase hover:border-court focus:border-court focus:ring-2 focus:ring-court/30 focus:outline-none">
                                @foreach (UniversityController::SORTS as $key => $label)
                                    <option value="{{ $key }}" @selected($sort === $key)>{{ $label }}</option>
                                @endforeach
                            </select>
                            <x-icon name="chevron-down" class="pointer-events-none absolute top-1/2 right-3.5 size-4 -translate-y-1/2 text-navy" />
                        </span>
                        <noscript><button class="site-btn-outline">Sort</button></noscript>
                    </form>
                @endif
            </div>

            <div id="article-grid" class="mt-8 grid gap-x-6 gap-y-8 sm:grid-cols-2 sm:gap-y-12 lg:grid-cols-3">
                @forelse ($articles as $article)
                    @include('university.partials.card')
                @empty
                    <p class="site-card col-span-full p-8 text-center text-muted">
                        {{ $filtered ? 'Nothing here yet.' : 'Our first guides are being written. Check back soon.' }}
                    </p>
                @endforelse
            </div>

            @if ($articles->hasPages())
                <div id="article-more" class="mt-8 sm:mt-12 flex flex-col items-center gap-4 text-center" x-data="loadMore">
                    <p class="text-sm text-muted" x-ref="count">Showing {{ $shown }} of {{ $total }} articles</p>
                    <div class="flex flex-wrap justify-center gap-3">
                        @unless ($articles->onFirstPage())
                            <a href="{{ $articles->previousPageUrl() }}" class="site-btn-outline">Newer articles</a>
                        @endunless
                        @if ($articles->hasMorePages())
                            <a href="{{ $articles->nextPageUrl() }}" class="site-btn-outline" x-ref="next" x-on:click.prevent="more" :aria-busy="loading">
                                <span x-text="loading ? 'Loading...' : 'Load more'">Load more</span>
                                <x-icon name="chevron-down" class="size-4" />
                            </a>
                        @endif
                    </div>
                </div>
            @endif
        </section>
    @endif
    </x-block>

    <x-block name="more" label="More to read">
    @if ($more['articles']->isNotEmpty())
        <section class="border-t border-line bg-white py-8 sm:py-20" aria-labelledby="more-title">
            <div class="site-wrap">
                <div class="flex flex-col gap-5 sm:flex-row sm:items-end sm:justify-between">
                    <div class="max-w-[640px]">
                        <p class="flex items-center gap-2 text-sm font-bold tracking-wide text-muted uppercase">
                            <span class="size-2 rounded-full bg-court" aria-hidden="true"></span> {{ $more['beginners'] ? 'Start here' : 'Keep reading' }}
                        </p>
                        <h2 id="more-title" class="mt-3 font-display text-[24px] leading-[29px] font-bold sm:text-[40px] sm:leading-[46px]">{{ $more['beginners'] ? 'New to pickleball?' : 'More from the University' }}</h2>
                        <p class="mt-3 text-base leading-[25px] text-muted sm:text-lg sm:leading-7">
                            {{ $more['beginners'] ? 'Guides for your first games: the rules, the court and what to bring.' : 'Guides on the rules, courts, technique and gear.' }}
                        </p>
                    </div>
                    <a href="{{ $more['beginners'] ? route('university', ['level' => 'beginner']) : route('university') }}" class="site-btn-outline shrink-0 self-start sm:self-auto">
                        {{ $more['beginners'] ? 'All beginner guides' : 'All articles' }} <x-icon name="chevron-right" class="size-4" />
                    </a>
                </div>

                <div class="mt-8 grid gap-x-6 gap-y-8 sm:grid-cols-2 sm:gap-y-10 lg:grid-cols-3">
                    @foreach ($more['articles'] as $article)
                        @include('university.partials.card')
                    @endforeach
                </div>
            </div>
        </section>
    @endif
    </x-block>
</x-site>
