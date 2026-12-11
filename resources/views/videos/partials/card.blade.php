{{-- A video in a grid: the same shape as the article card, with a play button on the still. --}}
<article class="group relative flex flex-col">
    <div class="relative overflow-hidden rounded-xl bg-navy">
        <img src="{{ $video->thumbnailUrl() }}" alt="" loading="lazy" class="aspect-video w-full object-cover transition duration-300 group-hover:scale-[1.03]">
        <span class="absolute inset-0 grid place-items-center" aria-hidden="true">
            <span class="grid size-14 place-items-center rounded-full bg-white/90 text-court shadow-lg transition group-hover:scale-110 group-hover:bg-ball group-hover:text-navy">
                <x-icon name="play" class="ml-1 size-6 fill-current" />
            </span>
        </span>
        <span class="absolute top-3 left-3 rounded-full bg-white/90 px-3 py-1 text-xs font-bold tracking-wide text-navy uppercase">{{ $video->isReplay() ? 'Replay' : 'Video' }}</span>
    </div>
    <h3 class="site-h3 mt-4">
        <a href="{{ $video->url() }}" class="text-navy no-underline after:absolute after:inset-0 group-hover:text-court">{{ $video->title }}</a>
    </h3>
    @if ($video->meta())
        <p class="mt-2 text-sm text-muted">{{ $video->meta() }}</p>
    @endif
</article>
