{{-- The Resource hub (/learn, or wherever System Settings puts it): the way in to the guides and the Video hub. Every heading and line is in
     Content > Pages > "Learn: Resource hub"; the topics are the article categories; the questions card opens the FAQs page. --}}
@php
    $crumbs = [['Home', route('home')], ['Learn', route('learn')]];
    $title = page_text('learn.title');
    // The questions card shows once the FAQs page has questions.
    $faqs = rescue(fn () => \App\Models\Faq::forFaqPage()->isNotEmpty(), false, report: false);
    $more = fn (string $label, string $url) => '<a href="'.e($url).'" class="site-link inline-flex shrink-0 items-center gap-1">'.e($label).' <span aria-hidden="true">›</span></a>';
@endphp

<x-site :title="$search ? 'Search: '.$search : $title" :description="page_text('learn.intro')" :canonical="route('learn')"
    :noindex="(bool) $search" :breadcrumbs="$crumbs">

    <x-block name="hero" label="Heading and search">
    <section class="border-b border-line bg-white" aria-labelledby="learn-h">
        <div class="site-wrap grid items-center gap-8 py-8 sm:gap-10 sm:py-14 lg:grid-cols-[minmax(0,1.3fr)_minmax(0,1fr)] lg:gap-12">
            <div class="min-w-0">
                <nav aria-label="Breadcrumb" class="flex flex-wrap gap-2 text-sm text-muted">
                    <a href="{{ route('home') }}" class="site-link font-normal">Home</a><span aria-hidden="true">/</span>
                    <span class="font-bold text-navy" aria-current="page">Learn</span>
                </nav>
                <h1 id="learn-h" class="mt-4 font-display text-[28px] leading-[33px] font-bold sm:text-[48px] sm:leading-[54px]">{{ $title }}</h1>
                <p class="mt-4 max-w-[60ch] text-base leading-[25px] text-muted sm:text-lg sm:leading-7">{{ page_text('learn.intro') }}</p>

                <form method="GET" action="{{ route('learn') }}" class="mt-7 flex max-w-[560px] gap-3" role="search">
                    <label for="learn-q" class="sr-only">{{ page_text('learn.search') }}</label>
                    <input id="learn-q" name="q" type="search" value="{{ $search }}" placeholder="{{ page_text('learn.search') }}" class="site-field min-w-0 flex-1">
                    <button class="site-btn-primary min-h-14 px-6">Search</button>
                </form>
            </div>

            {{-- A court from above, the ball on its way over the net. --}}
            <svg viewBox="0 0 440 300" class="hidden h-auto w-full lg:block" aria-hidden="true">
                <rect width="440" height="300" rx="24" class="fill-court-soft" />
                <rect x="40" y="40" width="360" height="220" rx="4" class="fill-court" />
                <g class="fill-none stroke-white" stroke-width="3">
                    <rect x="40" y="40" width="360" height="220" rx="4" />
                    <line x1="160" y1="40" x2="160" y2="260" />
                    <line x1="280" y1="40" x2="280" y2="260" />
                    <line x1="40" y1="150" x2="160" y2="150" />
                    <line x1="280" y1="150" x2="400" y2="150" />
                </g>
                <line x1="220" y1="28" x2="220" y2="272" class="stroke-navy" stroke-width="5" stroke-linecap="round" />
                <path d="M120 205 Q 220 60 318 108" class="fill-none stroke-white/70" stroke-width="2" stroke-dasharray="6 8" />
                <circle cx="328" cy="112" r="13" class="fill-ball" />
            </svg>
        </div>
    </section>
    </x-block>

    @if ($search)
        {{-- Search: guides and videos together, each with a way through to the full list. --}}
        <div class="site-wrap space-y-10 py-8 sm:space-y-14 sm:py-16">
            @if ($results['guideCount'] === 0 && $results['videoCount'] === 0)
                <p class="site-card p-8 text-center text-base text-muted sm:text-lg">Nothing matches “{{ $search }}”. Try a shorter word, or browse the topics.</p>
            @endif

            @if ($results['guideCount'])
                <section aria-labelledby="guide-results">
                    <div class="flex flex-wrap items-end justify-between gap-4">
                        <h2 id="guide-results" class="font-display text-[24px] leading-[29px] font-bold sm:text-[30px] sm:leading-9">Guides <span class="text-muted">({{ $results['guideCount'] }})</span></h2>
                        @if ($results['guideCount'] > $results['guides']->count()) {!! $more('See all '.$results['guideCount'].' guides', route('university', ['q' => $search])) !!} @endif
                    </div>
                    <div class="mt-8 grid gap-x-6 gap-y-8 sm:grid-cols-2 sm:gap-y-10 lg:grid-cols-3">
                        @foreach ($results['guides'] as $article)
                            @include('university.partials.card')
                        @endforeach
                    </div>
                </section>
            @endif

            @if ($results['videoCount'])
                <section aria-labelledby="video-results">
                    <div class="flex flex-wrap items-end justify-between gap-4">
                        <h2 id="video-results" class="font-display text-[24px] leading-[29px] font-bold sm:text-[30px] sm:leading-9">Videos <span class="text-muted">({{ $results['videoCount'] }})</span></h2>
                        @if ($results['videoCount'] > $results['videos']->count()) {!! $more('See all '.$results['videoCount'].' videos', route('videos', ['q' => $search])) !!} @endif
                    </div>
                    <div class="mt-8 grid gap-x-6 gap-y-8 sm:grid-cols-2 sm:gap-y-10 lg:grid-cols-3">
                        @foreach ($results['videos'] as $video)
                            @include('videos.partials.card')
                        @endforeach
                    </div>
                </section>
            @endif
        </div>
    @else
        <div class="site-wrap space-y-10 py-8 sm:space-y-16 sm:py-16">
            <x-block name="start" label="Never played? panel">
            @if (page_text('learn.start_link'))
                <section class="flex flex-wrap items-center justify-between gap-6 rounded-2xl bg-court-soft p-6 sm:p-8" aria-labelledby="start-h">
                    <div class="max-w-[640px]">
                        <h2 id="start-h" class="font-display text-[24px] leading-[31px] font-bold sm:text-[28px] sm:leading-9">{{ page_text('learn.start_title') }}</h2>
                        <p class="mt-2 text-base leading-[25px] text-muted sm:text-lg sm:leading-7">{{ page_text('learn.start_text') }}</p>
                    </div>
                    <a href="{{ page_text('learn.start_link') }}" class="site-btn-primary min-h-14 px-7 text-base sm:text-lg">{{ page_text('learn.start_button') }}</a>
                </section>
            @endif
            </x-block>

            <x-block name="topics" label="Browse by topic">
            @if ($topics->isNotEmpty())
                @php
                    // The first eight show; "See more" opens the rest. They're all in the page, so search engines still see every link.
                    $shownTopics = 8;
                    $moreTopics = max(0, $topics->count() - $shownTopics);
                @endphp
                <section aria-labelledby="topics-h" x-data="showMore">
                    <h2 id="topics-h" class="font-display text-[24px] leading-[29px] font-bold sm:text-[40px] sm:leading-[46px]">{{ page_text('learn.topics_title') }}</h2>
                    {{-- Two a row on phones, names only, so sixteen topics don't make a long scroll. --}}
                    <ul id="topic-list" x-ref="list" class="mt-8 grid grid-cols-2 gap-3 lg:grid-cols-4">
                        @foreach ($topics as $topic)
                            {{-- The rest open with "See more"; resources/js/show-more.js animates them and the list's height. --}}
                            <li @if ($loop->index >= $shownTopics) data-more x-show="open" x-cloak @endif>
                                <a href="{{ $topic->url() }}" class="site-card flex h-full flex-col gap-1 p-4 text-navy sm:p-5 no-underline ring-court transition hover:ring-2">
                                    <span class="font-display text-base leading-[21px] font-semibold sm:text-[22px] sm:leading-7">{{ $topic->name }}</span>
                                    @if ($topic->description)
                                        {{-- The clamp sits inside: sm:block on the same element would undo it. --}}
                                        <span class="hidden text-muted sm:block"><span class="line-clamp-2">{{ $topic->description }}</span></span>
                                    @endif
                                </a>
                            </li>
                        @endforeach
                    </ul>
                    @if ($moreTopics)
                        <div class="mt-6 flex justify-center">
                            <button type="button" @click="toggle()" :aria-expanded="open" aria-controls="topic-list" class="site-btn-outline min-h-12 px-6">
                                <span x-text="open ? @js(page_text('learn.topics_less')) : @js(str_replace('{count}', $moreTopics, page_text('learn.topics_more')))">{{ str_replace('{count}', $moreTopics, page_text('learn.topics_more')) }}</span>
                                <span class="transition-transform duration-300 motion-reduce:transition-none" :class="open && 'rotate-180'"><x-icon name="chevron-down" class="size-4" /></span>
                            </button>
                        </div>
                    @endif
                </section>
            @endif
            </x-block>

            <x-block name="guides" label="Latest guides">
            @if ($guides->isNotEmpty())
                <section aria-labelledby="guides-h">
                    <div class="flex flex-wrap items-end justify-between gap-4">
                        <h2 id="guides-h" class="font-display text-[24px] leading-[29px] font-bold sm:text-[40px] sm:leading-[46px]">{{ page_text('learn.guides_title') }}</h2>
                        {!! $more('See all guides', route('university')) !!}
                    </div>
                    <div class="mt-8 grid gap-x-6 gap-y-8 sm:grid-cols-2 sm:gap-y-10 lg:grid-cols-3">
                        @foreach ($guides as $article)
                            @include('university.partials.card')
                        @endforeach
                    </div>
                </section>
            @endif
            </x-block>

            <x-block name="videos" label="Watch and learn">
            @if ($videos->isNotEmpty())
                <section aria-labelledby="videos-h">
                    <div class="flex flex-wrap items-end justify-between gap-4">
                        <h2 id="videos-h" class="font-display text-[24px] leading-[29px] font-bold sm:text-[40px] sm:leading-[46px]">{{ page_text('learn.videos_title') }}</h2>
                        {!! $more('See all videos', route('videos')) !!}
                    </div>
                    <div class="mt-8 grid gap-x-6 gap-y-8 sm:grid-cols-2 sm:gap-y-10 lg:grid-cols-3">
                        @foreach ($videos as $video)
                            @include('videos.partials.card')
                        @endforeach
                    </div>
                </section>
            @endif
            </x-block>

            <x-block name="cards" label="Map and questions cards">
            <section @class(['grid gap-4', 'md:grid-cols-2' => $faqs])>
                <div class="site-card flex flex-col items-start gap-3 p-6 sm:p-8">
                    <span class="rounded-full bg-court-soft px-3 py-1 text-xs font-bold tracking-wide text-court-deep uppercase">Map</span>
                    <h2 class="font-display text-[24px] leading-[31px] font-bold sm:text-[28px] sm:leading-9">{{ page_text('learn.map_title') }}</h2>
                    <p class="text-base leading-[25px] text-muted sm:text-lg sm:leading-7">{{ strtr(page_text('learn.map_text'), ['{venues}' => number_format($counts['venues']), '{clubs}' => number_format($counts['clubs'])]) }}</p>
                    {!! $more(page_text('learn.map_link'), route('play')) !!}
                </div>
                @if ($faqs)
                    <div class="site-card flex flex-col items-start gap-3 p-6 sm:p-8">
                        <span class="rounded-full bg-court-soft px-3 py-1 text-xs font-bold tracking-wide text-court-deep uppercase">FAQs</span>
                        <h2 class="font-display text-[24px] leading-[31px] font-bold sm:text-[28px] sm:leading-9">{{ page_text('learn.faq_title') }}</h2>
                        <p class="text-base leading-[25px] text-muted sm:text-lg sm:leading-7">{{ page_text('learn.faq_text') }}</p>
                        {!! $more(page_text('learn.faq_link'), route('learn.faqs')) !!}
                    </div>
                @endif
            </section>
            </x-block>
        </div>
    @endif
</x-site>
