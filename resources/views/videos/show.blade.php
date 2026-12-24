{{-- One video: the player, the writing under it (the same editor as articles), chapters, transcript, FAQ,
     sources, the guide that goes with it, and what to watch next. The video plays from YouTube, Vimeo,
     a link to a file, or a file uploaded to the site. --}}
@php
    use App\Support\Seo\Schema;

    $topic = $video->category?->isOn() ? $video->category : null;
    $replay = $video->video_replay;
    $crumbs = array_values(array_filter([
        ['Home', route('home')],
        ['Learn', route('learn')],
        ['Videos', route('videos')],
        $topic && ! $replay ? [$topic->name, route('videos', ['topic' => $topic->slug])] : null,
        $replay ? ['Tournament replays', route('videos', ['kind' => 'replay'])] : null,
        [$video->title, $video->url()],
    ]));
    $published = $video->published_at ?? $video->created_at;
    $description = $video->meta_description ?: $video->excerpt ?: $video->key_answer ?: (string) str(\App\Support\Articles\Shortcodes::plainText((string) $video->body))->limit(155) ?: $video->title;
    $still = $video->videoThumbnailUrl();
    $faq = collect($video->faq ?? [])->filter(fn ($item) => filled($item['question'] ?? null) && filled($item['answer'] ?? null))->values();
    $sources = collect($video->sources ?? [])->filter(fn ($item) => filled($item['title'] ?? null))->values();

    // YouTube and Vimeo play in their own player, loaded on click. Files play in ours.
    $kind = match (true) {
        (bool) $video->youtubeId() => 'youtube',
        (bool) $video->vimeoId() => 'vimeo',
        (bool) $video->videoFileUrl() => 'file',
        default => null,
    };
    $watch = $video->watchUrl();
    // A chapter link that still works without JavaScript.
    $chapterLink = fn (int $seconds) => match ($kind) {
        'youtube' => $watch.'&t='.$seconds.'s',
        'vimeo' => $watch.'#t='.$seconds.'s',
        default => $watch.'#t='.$seconds,
    };

    $schema = array_filter([
        array_filter([
            '@type' => 'VideoObject',
            'name' => $video->title,
            'description' => $description,
            'thumbnailUrl' => $still,
            'uploadDate' => $published?->toIso8601String(),
            'embedUrl' => in_array($kind, ['youtube', 'vimeo']) ? strtok($video->embedUrl(), '?') : null,
            'contentUrl' => $kind === 'file' ? $video->videoFileUrl() : $watch,
            'transcript' => $video->video_transcript ?: null,
        ]),
        $faq->isNotEmpty() ? Schema::faq($faq->map(fn ($item) => [$item['question'], $item['answer']])) : null,
    ]);
    $byline = collect([$topic?->name, $video->video_presenter ?: $video->author?->name, $published ? 'Published '.$published->format('j M Y') : null])->filter()->implode(' · ');
@endphp

<x-site :title="$video->meta_title ?: $video->title" :description="$description" :canonical="$video->url()" :noindex="$preview"
    :image="$video->shareImageUrl() ?? $still" :breadcrumbs="$crumbs" :schema="$schema">
    @if ($preview)
        <p class="bg-navy px-4 py-2 text-center font-bold text-white">
            Preview: {{ $video->status === 'scheduled' && $video->published_at ? 'goes live '.$video->published_at->format('j M Y, g:i a') : 'this video isn’t published' }}. Only signed-in editors can see it.
        </p>
    @endif

    <div class="site-wrap grid gap-12 pt-8 pb-16 sm:pt-10 sm:pb-20 lg:grid-cols-[minmax(0,1fr)_340px]">
        <div class="min-w-0 space-y-8" x-data="{
            kind: @js($kind),
            embed: @js($video->embedUrl()),
            playing: false,
            start: 0,
            play(seconds = 0) {
                this.start = seconds;
                this.$refs.player.scrollIntoView({ behavior: 'smooth', block: 'center' });
                if (this.kind === 'file') {
                    const file = this.$refs.file;
                    file.currentTime = seconds;
                    file.play();
                    return;
                }
                this.playing = true;
            },
            src() {
                if (! this.start) return this.embed;
                return this.kind === 'vimeo' ? this.embed + '#t=' + this.start + 's' : this.embed + '&start=' + this.start;
            },
        }">
            <nav aria-label="Breadcrumb" class="flex flex-wrap gap-2 text-sm text-muted">
                @foreach (array_slice($crumbs, 0, -1) as [$label, $url])
                    <a href="{{ $url }}" class="site-link font-normal">{{ $label }}</a><span aria-hidden="true">/</span>
                @endforeach
                <span class="font-bold text-navy" aria-current="page">{{ last($crumbs)[0] }}</span>
            </nav>

            <div x-ref="player" class="relative aspect-video overflow-hidden rounded-2xl bg-navy">
                @if ($kind === 'file')
                    <video x-ref="file" controls playsinline preload="metadata" @if ($still) poster="{{ $still }}" @endif class="absolute inset-0 size-full bg-black">
                        <source src="{{ $video->videoFileUrl() }}" type="{{ $video->videoMime() }}">
                        <a href="{{ $video->videoFileUrl() }}">Download the video</a>
                    </video>
                @elseif ($kind)
                    {{-- The still until it's played, so YouTube and Vimeo load nothing for people who only read. --}}
                    <a href="{{ $watch }}" x-show="! playing" @click.prevent="play(start)" class="group absolute inset-0 grid place-items-center">
                        @if ($still)
                            <img src="{{ $still }}" alt="" class="absolute inset-0 size-full object-cover">
                        @else
                            <span class="absolute inset-0 bg-gradient-to-br from-navy to-court/70"></span>
                        @endif
                        <span class="relative grid size-20 place-items-center rounded-full bg-white/90 text-court shadow-lg transition group-hover:scale-110 group-hover:bg-ball group-hover:text-navy">
                            <x-icon name="play" class="ml-1 size-8 fill-current" />
                        </span>
                        <span class="sr-only">Play the video: {{ $video->title }}</span>
                    </a>
                    <template x-if="playing">
                        <iframe :src="src()" title="{{ $video->title }}" class="absolute inset-0 size-full" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; fullscreen" allowfullscreen></iframe>
                    </template>
                @else
                    {{-- Only editors see this: publishing needs a video. --}}
                    <p class="absolute inset-0 grid place-items-center p-6 text-center text-white/70">No video added yet.</p>
                @endif
            </div>

            <header>
                <h1 class="font-display text-[26px] leading-[33px] font-bold sm:text-[44px] sm:leading-[50px]">{{ $video->title }}</h1>
                <p class="mt-3 flex flex-wrap items-center gap-x-3 gap-y-2 text-muted">
                    @if ($video->levelLabel()) <span class="site-tag min-h-7 px-3 text-sm text-white" style="background: {{ $video->levelColour() }}">{{ $video->levelLabel() }}</span> @endif
                    @if ($replay) <span class="site-tag min-h-7 bg-court-soft px-3 text-sm text-court-deep">Replay</span> @endif
                    <span>{{ $byline }}</span>
                </p>
            </header>

            @if ($video->key_answer)
                <p class="rounded-[20px] border-l-8 border-court bg-court-soft p-6 text-base leading-[25px] text-court-deep sm:text-lg sm:leading-7">{{ $video->key_answer }}</p>
            @endif

            @if (filled(strip_tags($body, '<img>')))
                {{-- Written in the article editor and cleaned to safe tags when saved. --}}
                <div class="article-body site-prose">{!! $body !!}</div>
            @endif

            @if ($video->video_chapters && $kind)
                <section class="site-card p-5 sm:p-6" aria-labelledby="chapters-h">
                    <h2 id="chapters-h" class="site-h3">In this video</h2>
                    <ol class="mt-3 divide-y divide-line">
                        @foreach ($video->video_chapters as $chapter)
                            <li>
                                <a href="{{ $chapterLink((int) $chapter['seconds']) }}" @click.prevent="play({{ (int) $chapter['seconds'] }})"
                                    class="flex min-h-12 items-center justify-between gap-4 py-2 text-navy no-underline hover:text-court">
                                    <span>{{ $chapter['title'] }}</span>
                                    <span class="shrink-0 font-bold text-muted tabular-nums">{{ $chapter['time'] }}</span>
                                </a>
                            </li>
                        @endforeach
                    </ol>
                </section>
            @endif

            @if ($video->video_transcript)
                <details class="site-card group p-0">
                    <summary class="flex min-h-14 cursor-pointer list-none items-center justify-between gap-4 px-5 py-3 font-bold [&::-webkit-details-marker]:hidden">
                        Read the transcript
                        <x-icon name="plus" class="size-5 shrink-0 text-court transition group-open:rotate-45" />
                    </summary>
                    <div class="space-y-3 px-5 pb-5 leading-7 text-muted">
                        @foreach (preg_split('/\R{2,}/', trim($video->video_transcript)) as $paragraph)
                            <p>{!! nl2br(e($paragraph)) !!}</p>
                        @endforeach
                    </div>
                </details>
            @endif

            @if ($faq->isNotEmpty())
                <section aria-labelledby="faq-heading">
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

            @if ($guide)
                <section class="rounded-2xl bg-court-soft p-6 sm:p-8" aria-labelledby="guide-h">
                    <h2 id="guide-h" class="site-h3">Read the full guide</h2>
                    <p class="mt-2 text-base font-bold sm:text-lg">{{ $guide->title }}</p>
                    @if ($guide->excerpt ?: $guide->key_answer)
                        <p class="mt-1 line-clamp-3 text-muted">{{ $guide->excerpt ?: $guide->key_answer }}</p>
                    @endif
                    <a href="{{ $guide->url() }}" class="site-link mt-3 inline-flex items-center gap-1">Read the guide <span aria-hidden="true">›</span></a>
                </section>
            @endif

            @if ($sources->isNotEmpty())
                <section class="border-t border-line pt-6" aria-labelledby="sources-heading">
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
