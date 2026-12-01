{{-- Footer for a paginated table: "Showing 1–15 of 42 users" plus page links. --}}
@props(['paginator', 'noun' => 'item'])

@php
    $last = $paginator->lastPage();
    $current = $paginator->currentPage();
    // Current page ±1, plus the first and last, with gaps shown as "…".
    $pages = collect([1, $current - 1, $current, $current + 1, $last])->filter(fn ($p) => $p >= 1 && $p <= $last)->unique()->sort()->values();
    $link = 'grid size-8 place-items-center rounded-md border-[1.5px] border-court bg-white font-bold text-court no-underline hover:border-court-deep hover:text-court-deep';
@endphp

<div class="flex flex-col gap-2 border-t border-line px-3 py-2 text-sm sm:flex-row sm:items-center sm:justify-between">
    <p class="text-muted">
        @if ($paginator->total())
            Showing {{ $paginator->firstItem() }}–{{ $paginator->lastItem() }} of {{ number_format($paginator->total()) }} {{ str($noun)->plural($paginator->total()) }}
        @else
            No {{ str($noun)->plural() }}
        @endif
    </p>

    @if ($paginator->hasPages())
        <nav class="flex flex-wrap items-center gap-1" aria-label="Pagination">
            @if ($paginator->onFirstPage())
                <span class="{{ $link }} cursor-not-allowed opacity-40" aria-hidden="true"><x-icon name="chevron-left" class="size-4" /></span>
            @else
                <a href="{{ $paginator->previousPageUrl() }}" class="{{ $link }}" aria-label="Previous page"><x-icon name="chevron-left" class="size-5" /></a>
            @endif

            @foreach ($pages as $page)
                @if (! $loop->first && $page - $pages[$loop->index - 1] > 1)
                    <span class="px-0.5 text-muted">…</span>
                @endif
                @if ($page === $current)
                    <span class="grid size-8 place-items-center rounded-md bg-court font-bold text-white" aria-current="page">{{ $page }}</span>
                @else
                    <a href="{{ $paginator->url($page) }}" class="{{ $link }}">{{ $page }}</a>
                @endif
            @endforeach

            @if ($paginator->hasMorePages())
                <a href="{{ $paginator->nextPageUrl() }}" class="{{ $link }}" aria-label="Next page"><x-icon name="chevron-right" class="size-5" /></a>
            @else
                <span class="{{ $link }} cursor-not-allowed opacity-40" aria-hidden="true"><x-icon name="chevron-right" class="size-4" /></span>
            @endif
        </nav>
    @endif
</div>
