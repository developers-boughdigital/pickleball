{{-- One video: the player, what it covers, its chapters and transcript, the guide that goes with it, and what to watch next. --}}
@php
    $topic = $video->category?->isOn() ? $video->category : null;
    $crumbs = array_values(array_filter([
        ['Home', route('home')],
        ['Learn', route('learn')],
        ['Videos', route('videos')],
        $topic && ! $video->isReplay() ? [$topic->name, route('videos', ['topic' => $topic->slug])] : null,
        $video->isReplay() ? ['Tournament replays', route('videos', ['kind' => 'replay'])] : null,
        [$video->title, $video->url()],
    ]));
    $published = $video->published_at ?? $video->created_at;
    $description = $video->summary ? (string) str($video->summary)->squish()->limit(155) : $video->title;
    $schema = [array_filter([
        '@type' => 'VideoObject',
        'name' => $video->title,
        'description' => $description,
        'thumbnailUrl' => $video->thumbnailUrl(),
        'uploadDate' => $published?->toIso8601String(),
        'embedUrl' => 'https://www.youtube-nocookie.com/embed/'.$video->youtube_id,
        'contentUrl' => $video->watchUrl(),
        'transcript' => $video->transcript ?: null,
    ])];
    $byline = collect([$topic?->name, $video->presenter, $published ? 'Published '.$published->format('j M Y') : null])->filter()->implode(' · ');
@endphp

<x-site :title="$video->title" :description="$description" :canonical="$video->url()" :noindex="$preview"
    :image="$video->thumbnailUrl()" :breadcrumbs="$crumbs" :schema="$schema">
    @if ($preview)
        <p class="bg-navy px-4 py-2 text-center font-bold text-white">Preview: this video is a draft. Only editors can see it.</p>
    @endif

    <div class="site-wrap grid gap-12 pt-8 pb-16 sm:pt-10 sm:pb-20 lg:grid-cols-[minmax(0,1fr)_340px]">
        <div class="min-w-0 space-y-8" x-data="{
            playing: false,
            start: 0,
            play(seconds = 0) { this.start = seconds; this.playing = true; this.$refs.player.scrollIntoView({ behavior: 'smooth', block: 'center' }) },
            src() { return @js($video->embedUrl()) + (this.start ? '&start=' + this.start : '') },
        }">
            <nav aria-label="Breadcrumb" class="flex flex-wrap gap-2 text-sm text-muted">
                @foreach (array_slice($crumbs, 0, -1) as [$label, $url])
                    <a href="{{ $url }}" class="site-link font-normal">{{ $label }}</a><span aria-hidden="true">/</span>
                @endforeach
                <span class="font-bold text-navy" aria-current="page">{{ last($crumbs)[0] }}</span>
            </nav>

            {{-- The still until it's played, so YouTube loads nothing for people who only read. --}}
            <div x-ref="player" class="relative aspect-video overflow-hidden rounded-2xl bg-navy">
                <a href="{{ $video->watchUrl() }}" x-show="! playing" @click.prevent="play(start)" class="group absolute inset-0 grid place-items-center">
                    <img src="{{ $video->thumbnailUrl() }}" alt="" class="absolute inset-0 size-full object-cover">
                    <span class="relative grid size-20 place-items-center rounded-full bg-white/90 text-court shadow-lg transition group-hover:scale-110 group-hover:bg-ball group-hover:text-navy">
                        <x-icon name="play" class="ml-1 size-8 fill-current" />
                    </span>
                    <span class="sr-only">Play the video: {{ $video->title }}</span>
                </a>
                <template x-if="playing">
                    <iframe :src="src()" title="{{ $video->title }}" class="absolute inset-0 size-full" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture" allowfullscreen></iframe>
                </template>
            </div>

            <header>
                <h1 class="font-display text-[32px] leading-10 font-bold sm:text-[44px] sm:leading-[50px]">{{ $video->title }}</h1>
                <p class="mt-3 flex flex-wrap items-center gap-x-3 gap-y-2 text-muted">
                    @if ($video->levelLabel()) <span class="site-tag min-h-7 px-3 text-sm text-white" style="background: {{ $video->levelColour() }}">{{ $video->levelLabel() }}</span> @endif
                    @if ($video->isReplay()) <span class="site-tag min-h-7 bg-court-soft px-3 text-sm text-court-deep">Replay</span> @endif
                    <span>{{ $byline }}</span>
                </p>
            </header>

            @if ($video->summary)
                <div class="space-y-4 text-lg leading-8">
                    @foreach (preg_split('/\R{2,}/', trim($video->summary)) as $paragraph)
                        <p>{!! nl2br(e($paragraph)) !!}</p>
                    @endforeach
                </div>
            @endif

            @if ($video->chapters)
                <section class="site-card p-5 sm:p-6" aria-labelledby="chapters-h">
                    <h2 id="chapters-h" class="site-h3">In this video</h2>
                    <ol class="mt-3 divide-y divide-line">
                        @foreach ($video->chapters as $chapter)
                            <li>
                                <a href="{{ $video->watchUrl() }}&t={{ $chapter['seconds'] }}s" @click.prevent="play({{ (int) $chapter['seconds'] }})"
                                    class="flex min-h-12 items-center justify-between gap-4 py-2 text-navy no-underline hover:text-court">
                                    <span>{{ $chapter['title'] }}</span>
                                    <span class="shrink-0 font-bold text-muted tabular-nums">{{ $chapter['time'] }}</span>
                                </a>
                            </li>
                        @endforeach
                    </ol>
                </section>
            @endif

            @if ($video->transcript)
                <details class="site-card group p-0">
                    <summary class="flex min-h-14 cursor-pointer list-none items-center justify-between gap-4 px-5 py-3 font-bold [&::-webkit-details-marker]:hidden">
                        Read the transcript
                        <x-icon name="plus" class="size-5 shrink-0 text-court transition group-open:rotate-45" />
                    </summary>
                    <div class="space-y-3 px-5 pb-5 leading-7 text-muted">
                        @foreach (preg_split('/\R{2,}/', trim($video->transcript)) as $paragraph)
                            <p>{!! nl2br(e($paragraph)) !!}</p>
                        @endforeach
                    </div>
                </details>
            @endif

            @if ($guide)
                <section class="rounded-2xl bg-court-soft p-6 sm:p-8" aria-labelledby="guide-h">
                    <h2 id="guide-h" class="site-h3">Read the full guide</h2>
                    <p class="mt-2 text-lg font-bold">{{ $guide->title }}</p>
                    @if ($guide->excerpt ?: $guide->key_answer)
                        <p class="mt-1 line-clamp-3 text-muted">{{ $guide->excerpt ?: $guide->key_answer }}</p>
                    @endif
                    <a href="{{ $guide->url() }}" class="site-link mt-3 inline-flex items-center gap-1">Read the guide <span aria-hidden="true">›</span></a>
                </section>
            @endif
        </div>

        <aside class="space-y-8 lg:pt-12" aria-label="More videos">
            @if ($next->isNotEmpty())
                <section aria-labelledby="next-h">
                    <h2 id="next-h" class="site-h3">Up next</h2>
                    <div class="mt-4 grid gap-8 sm:grid-cols-2 lg:grid-cols-1">
                        @foreach ($next as $upNext)
                            @include('videos.partials.card', ['video' => $upNext])
                        @endforeach
                    </div>
                </section>
            @endif

            <section class="site-card p-6" aria-labelledby="coach-h">
                <h2 id="coach-h" class="site-h3">{{ page_text('videos.coach_title') }}</h2>
                <p class="mt-2 text-muted">{{ page_text('videos.coach_text') }}</p>
                <a href="{{ route('explore.coaches') }}" class="site-btn-primary mt-4 min-h-12 w-full">{{ page_text('videos.coach_button') }}</a>
            </section>
        </aside>
    </div>
</x-site>
