<article class="group relative flex flex-col">
    <div class="relative overflow-hidden rounded-xl bg-court-soft">
        @if ($article->imageUrl())
            <img src="{{ $article->imageUrl() }}" alt="{{ $article->featured_image_alt }}" loading="lazy" class="aspect-[7/5] w-full object-cover transition duration-300 group-hover:scale-[1.03]">
        @else
            <div class="aspect-[7/5] w-full"></div>
        @endif
        @if ($article->category?->isOn())
            <span class="absolute top-3 left-3 rounded-full bg-white/90 px-3 py-1 text-xs font-bold tracking-wide text-navy uppercase">{{ $article->category->name }}</span>
        @endif
    </div>
    <h3 class="site-h3 mt-4">
        <a href="{{ $article->url() }}" class="text-navy no-underline after:absolute after:inset-0 group-hover:text-court">{{ $article->title }}</a>
    </h3>
    <p class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-2 text-sm text-muted">
        <span class="inline-flex items-center gap-1.5"><x-icon name="clock" class="size-4" /> {{ $article->readingMinutes() }} min read</span>
        <span class="inline-flex items-center gap-1.5"><x-icon name="calendar" class="size-4" /> <time datetime="{{ $article->published_at->toDateString() }}">{{ $article->published_at->format('j M Y') }}</time></span>
        @if ($article->levelLabel()) <span class="site-tag min-h-6 px-2 text-xs text-white" style="background: {{ $article->levelColour() }}">{{ $article->levelLabel() }}</span> @endif
    </p>
</article>
