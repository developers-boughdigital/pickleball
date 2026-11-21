{{-- The University home (/university) and each category page (/university/{category}). --}}
@php
    use App\Models\Article;

    $heading = match (true) {
        (bool) $category => $category->name,
        (bool) $tag => 'Articles on '.$tag->name,
        (bool) $search => 'Articles matching “'.$search.'”',
        default => 'The Dink Circle University',
    };
    $intro = $category ? ($category->intro ?: $category->description) : 'Guides to the rules, courts, technique and gear, written for players in Australia.';
    $crumbs = array_values(array_filter([
        ['Home', route('home')],
        ['University', route('university')],
        $category?->parent ? [$category->parent->name, $category->parent->url()] : null,
        $category ? [$category->name, $category->url()] : null,
    ]));
    $page = $articles->currentPage() > 1 ? ', page '.$articles->currentPage() : '';
    $level = request('level');
@endphp

<x-site :title="($category?->meta_title ?: $heading).$page" :description="$category?->meta_description ?: $intro"
    :canonical="($category ? $category->url() : route('university')).($articles->currentPage() > 1 ? '?page='.$articles->currentPage() : '')"
    :noindex="(bool) ($tag || $search || $level)" :breadcrumbs="$crumbs">
    <section class="border-b border-line bg-white">
        <div class="site-wrap py-10 sm:py-12">
            <nav aria-label="Breadcrumb" class="flex flex-wrap gap-2 text-muted">
                @foreach (array_slice($crumbs, 0, -1) as [$label, $url])
                    <a href="{{ $url }}" class="site-link font-normal">{{ $label }}</a><span aria-hidden="true">›</span>
                @endforeach
                <span class="font-bold text-navy" aria-current="page">{{ last($crumbs)[0] }}</span>
            </nav>
            <h1 class="mt-3 font-display text-[40px] leading-[44px] font-bold sm:text-5xl sm:leading-[52px]">{{ $heading }}</h1>
            <p class="mt-4 max-w-[680px] text-lg leading-7 text-muted">{{ $intro }}</p>

            @unless ($category)
                <form method="GET" action="{{ route('university') }}" class="mt-6 flex max-w-[620px] flex-wrap gap-3" role="search">
                    <label for="university-q" class="sr-only">Search the University</label>
                    <input id="university-q" name="q" type="search" value="{{ $search }}" placeholder="Search articles" class="site-field min-w-0 flex-[1_1_260px]">
                    <button class="site-btn-primary min-h-14 px-6">Search</button>
                </form>
            @endunless

            @if ($categories->isNotEmpty())
                <nav aria-label="Categories" class="mt-6 flex flex-wrap gap-2">
                    <a href="{{ route('university') }}" @class(['site-chip', 'site-chip-on' => ! $category])>All</a>
                    @foreach ($categories as $option)
                        <a href="{{ $option->url() }}" @class(['site-chip', 'site-chip-on' => $category && ($category->is($option) || $category->parent_id === $option->id)])>{{ $option->name }}</a>
                    @endforeach
                </nav>
            @endif

            @if ($category)
                <nav aria-label="Filter by level" class="mt-4 flex flex-wrap items-center gap-2">
                    <span class="font-bold">Level:</span>
                    <a href="{{ $category->url() }}" @class(['site-chip', 'site-chip-on' => ! $level])>Any</a>
                    @foreach (Article::LEVELS as $key => [$label])
                        <a href="{{ $category->url() }}?level={{ $key }}" rel="nofollow" @class(['site-chip', 'site-chip-on' => $level === $key])>{{ $label }}</a>
                    @endforeach
                </nav>
            @endif
        </div>
    </section>

    <section class="site-wrap py-10 pb-16">
        <div class="grid grid-cols-[repeat(auto-fill,minmax(min(320px,100%),1fr))] gap-6">
            @forelse ($articles as $article)
                <article class="site-card relative flex flex-col overflow-hidden transition hover:shadow-[0_12px_32px_rgb(15_27_45/0.14)]">
                    @if ($article->imageUrl())
                        <img src="{{ $article->imageUrl() }}" alt="{{ $article->featured_image_alt }}" loading="lazy" class="aspect-video w-full object-cover">
                    @endif
                    <div class="flex flex-1 flex-col gap-2 p-6">
                        <p class="flex flex-wrap items-center gap-2">
                            @if ($article->category) <span class="font-bold text-gum-text">{{ $article->category->name }}</span> @endif
                            @if ($article->levelLabel()) <span class="site-tag min-h-6 px-2 text-sm text-white" style="background: {{ $article->levelColour() }}">{{ $article->levelLabel() }}</span> @endif
                        </p>
                        <h2 class="site-h3">
                            <a href="{{ $article->url() }}" class="text-navy no-underline after:absolute after:inset-0 hover:text-court">{{ $article->title }}</a>
                        </h2>
                        @if ($article->excerpt ?: $article->key_answer) <p class="line-clamp-3 text-muted">{{ $article->excerpt ?: $article->key_answer }}</p> @endif
                        <p class="mt-auto pt-2 text-muted">{{ $article->published_at->format('j F Y') }} · {{ $article->readingMinutes() }} min read</p>
                    </div>
                </article>
            @empty
                <p class="site-card col-span-full p-8 text-center text-muted">
                    {{ $category || $tag || $search || $level ? 'Nothing here yet.' : 'Our first guides are being written. Check back soon.' }}
                </p>
            @endforelse
        </div>

        @if ($articles->hasPages())
            <nav class="mt-8 flex items-center justify-between gap-3" aria-label="Pages">
                @if ($articles->onFirstPage()) <span></span> @else <a href="{{ $articles->previousPageUrl() }}" class="site-btn-outline">Newer articles</a> @endif
                @if ($articles->hasMorePages()) <a href="{{ $articles->nextPageUrl() }}" class="site-btn-outline">Older articles</a> @endif
            </nav>
        @endif
    </section>
</x-site>
