{{-- An article's photo, or plain court lines when it has none. --}}
<div class="{{ $height }} relative overflow-hidden rounded-xl bg-court-soft">
    @if ($article->imageUrl())
        <img src="{{ $article->imageUrl() }}" alt="{{ $article->featured_image_alt }}" loading="lazy" class="size-full object-cover transition duration-300 group-hover:scale-[1.03]">
    @else
        <div class="absolute inset-x-0 top-1/2 border-t-2 border-white" aria-hidden="true"></div>
        <div class="absolute inset-y-0 left-1/2 border-l-2 border-white" aria-hidden="true"></div>
    @endif
</div>
