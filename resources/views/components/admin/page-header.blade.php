{{-- A screen's title, as the design: Barlow 36px (28px on phones), a muted line under it, actions on the right. --}}
@props(['title', 'subtitle' => null])

<div class="flex flex-wrap items-end justify-between gap-3">
    <div class="min-w-0">
        <h1 class="font-display text-2xl leading-7 font-bold sm:text-[28px] sm:leading-8">{{ $title }}</h1>
        @if ($subtitle)
            <p class="mt-0.5 text-muted">{{ $subtitle }}</p>
        @endif
    </div>

    @if ($slot->isNotEmpty())
        {{-- The main action is a little bigger here. --}}
        <div class="flex w-full flex-wrap items-center gap-2 sm:w-auto [&_.btn-gold]:min-h-10 [&_.btn-gold]:px-4 max-sm:[&>*]:flex-1">{{ $slot }}</div>
    @endif
</div>
