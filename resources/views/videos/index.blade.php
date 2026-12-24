{{-- The Video hub (/{section}/videos), laid out like the guides' home: heading, topics, a featured video,
     then a row per topic. A topic, the replays or a search shows one list instead. --}}
@php
    $heading = match (true) {
        (bool) $topic => $topic->name.' videos',
        $replays => 'Tournament replays',
        (bool) $search => 'Videos matching “'.$search.'”',
        default => page_text('videos.title'),
    };
    $filtered = $topic || $replays || $search;
    $crumbs = array_values(array_filter([
        ['Home', route('home')],
        ['Learn', route('learn')],
        ['Videos', route('videos')],
        $topic ? [$topic->name, route('videos', ['topic' => $topic->slug])] : null,
        $replays ? ['Tournament replays', route('videos', ['kind' => 'replay'])] : null,
    ]));
    $page = $videos && $videos->currentPage() > 1 ? ', page '.$videos->currentPage() : '';
    $sectionTitle = 'font-display text-[24px] leading-[29px] font-bold sm:text-[40px] sm:leading-[46px]';
@endphp

<x-site :title="$heading.$page" :description="page_text('videos.intro')" :canonical="$filtered && ! $search ? last($crumbs)[1] : route('videos')"
    :noindex="(bool) $search" :breadcrumbs="$crumbs">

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
                <p class="mt-3 text-base leading-[25px] text-muted sm:text-lg sm:leading-7">{{ page_text('videos.intro') }}</p>
            </div>
            <form method="GET" action="{{ route('videos') }}" class="flex w-full gap-3 lg:max-w-[420px]" role="search">
                <label for="videos-q" class="sr-only">Search videos</label>
                <input id="videos-q" name="q" type="search" value="{{ $search }}" placeholder="Search videos" class="site-field min-w-0 flex-1">
                <button class="site-btn-primary min-h-14 px-6">Search</button>
            </form>
        </div>

        @if ($topics->isNotEmpty() || $hasReplays)
            <x-site.topic-rail class="mt-6" label="Video topics" :items="array_filter([
                ['All videos', route('videos'), ! $topic && ! $replays],
                ...$topics->map(fn ($option) => [$option->name, route('videos', ['topic' => $option->slug]), (bool) $topic?->is($option)]),
                $hasReplays ? ['Tournament replays', route('videos', ['kind' => 'replay']), $replays] : null,
            ])" />
        @endif
    </section>
    </x-block>

    @if ($filtered)
        <section class="site-wrap pb-10 sm:pb-20" aria-label="Videos">
            <div class="grid gap-x-6 gap-y-8 sm:grid-cols-2 sm:gap-y-10 lg:grid-cols-3">
                @forelse ($videos as $video)
                    @include('videos.partials.card')
                @empty
                    <p class="site-card col-span-full p-8 text-center text-muted">Nothing here yet.</p>
                @endforelse
            </div>

            @if ($videos->hasPages())
                <div class="mt-8 sm:mt-12 flex flex-col items-center gap-4 text-center">
                    <p class="text-sm text-muted">Showing {{ $videos->firstItem() }} to {{ $videos->lastItem() }} of {{ $videos->total() }} videos</p>
                    <div class="flex flex-wrap justify-center gap-3">
                        @unless ($videos->onFirstPage())
                            <a href="{{ $videos->previousPageUrl() }}" class="site-btn-outline">Newer videos</a>
                        @endunless
                        @if ($videos->hasMorePages())
                            <a href="{{ $videos->nextPageUrl() }}" class="site-btn-outline">More videos <x-icon name="chevron-right" class="size-4" /></a>
                        @endif
                    </div>
                </div>
            @endif
        </section>
    @else
        <x-block name="featured" label="Featured video">
        @if ($featured)
            <section class="site-wrap pb-10 sm:pb-20" aria-labelledby="featured-video">
                <article class="group relative grid items-center gap-6 lg:grid-cols-[minmax(0,8fr)_minmax(0,5fr)] lg:gap-12">
                    <a href="{{ $featured->url() }}" tabindex="-1" aria-hidden="true" class="relative block overflow-hidden rounded-xl bg-navy">
                        @if ($still = $featured->videoThumbnailUrl())
                            <img src="{{ $still }}" alt="" class="aspect-video w-full object-cover transition duration-300 group-hover:scale-[1.02]">
                        @else
                            <span class="block aspect-video w-full bg-gradient-to-br from-navy to-court/70"></span>
                        @endif
                        <span class="absolute inset-0 grid place-items-center">
                            <span class="grid size-20 place-items-center rounded-full bg-white/90 text-court shadow-lg transition group-hover:scale-110 group-hover:bg-ball group-hover:text-navy">
                                <x-icon name="play" class="ml-1 size-8 fill-current" />
                            </span>
                        </span>
                    </a>
                    <div class="flex flex-col items-start">
                        <p class="flex items-center gap-2 text-sm font-bold tracking-wide text-muted uppercase">
                            <span class="size-2 rounded-full bg-court" aria-hidden="true"></span> Featured
                        </p>
                        <h2 id="featured-video" class="mt-3 font-display text-[24px] leading-[31px] font-bold sm:text-[36px] sm:leading-[44px]">
                            <a href="{{ $featured->url() }}" class="text-navy no-underline group-hover:text-court">{{ $featured->title }}</a>
                        </h2>
                        @if ($featured->excerpt ?: $featured->key_answer)
                            <p class="mt-4 line-clamp-3 text-base leading-[25px] text-muted sm:text-lg sm:leading-7">{{ $featured->excerpt ?: $featured->key_answer }}</p>
                        @endif
                        <p class="mt-4 flex flex-wrap items-center gap-x-4 gap-y-2 text-sm text-muted">
                            @if ($featured->levelLabel()) <span class="site-tag min-h-6 px-2 text-xs text-white" style="background: {{ $featured->levelColour() }}">{{ $featured->levelLabel() }}</span> @endif
                            @if ($featured->category?->isOn()) <span>{{ $featured->category->name }}</span> @endif
                        </p>
                        <a href="{{ $featured->url() }}" class="site-btn-primary mt-6 min-h-14 px-7 text-base sm:text-lg"><x-icon name="play" class="size-5 fill-current" /> Watch the video</a>
                    </div>
                </article>
            </section>
        @endif
        </x-block>

        <x-block name="rows" label="Videos by topic">
        <div class="site-wrap space-y-10 pb-10 sm:space-y-16 sm:pb-20">
            @forelse ($sections as $section)
                <section aria-labelledby="row-{{ $loop->index }}">
                    <div class="flex flex-wrap items-end justify-between gap-4">
                        <h2 id="row-{{ $loop->index }}" class="{{ $sectionTitle }}">{{ $section['title'] }}</h2>
                        @if ($section['url'])
                            <a href="{{ $section['url'] }}" class="site-link inline-flex items-center gap-1">See all <span class="sr-only">{{ $section['title'] }}</span> <span aria-hidden="true">›</span></a>
                        @endif
                    </div>
                    <div class="mt-8 grid gap-x-6 gap-y-8 sm:grid-cols-2 sm:gap-y-10 lg:grid-cols-3">
                        @foreach ($section['videos'] as $video)
                            @include('videos.partials.card')
                        @endforeach
                    </div>
                </section>
            @empty
                @unless ($featured)
                    <p class="site-card p-8 text-center text-base text-muted sm:text-lg">{{ page_text('videos.empty') }}</p>
                @endunless
            @endforelse
        </div>
        </x-block>
    @endif
</x-site>
