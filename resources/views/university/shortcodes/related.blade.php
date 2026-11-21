{{-- [related tag="kitchen"]: three live articles that share a tag. --}}
<aside class="not-prose my-8" aria-label="Related articles">
    <p class="site-h3">Related reading</p>
    <div class="mt-3 grid grid-cols-[repeat(auto-fill,minmax(min(220px,100%),1fr))] gap-4">
        @foreach ($articles as $related)
            <a href="{{ $related->url() }}" class="site-card flex flex-col gap-1 p-5 text-navy no-underline transition hover:shadow-[0_12px_32px_rgb(15_27_45/0.14)]">
                <span class="site-h3 text-court">{{ $related->title }}</span>
                <span class="text-muted">{{ $related->readingMinutes() }} min read</span>
            </a>
        @endforeach
    </div>
</aside>
