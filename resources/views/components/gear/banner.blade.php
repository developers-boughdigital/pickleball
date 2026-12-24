{{-- The green band near the foot of gear pages: a heading, a line, one button and one link. --}}
@props(['title', 'text', 'button', 'href', 'link' => null, 'linkHref' => null])

<section {{ $attributes->class('bg-gum') }}>
    <div class="site-wrap flex flex-wrap items-center justify-between gap-6 py-8 sm:py-10">
        <div class="min-w-0">
            <h2 class="font-display text-[26px] leading-[29px] font-bold text-navy sm:text-[36px] sm:leading-10">{{ $title }}</h2>
            <p class="mt-1 text-navy">{{ $text }}</p>
        </div>
        <div class="flex flex-col items-start gap-2 sm:items-end">
            <a href="{{ $href }}" class="site-btn-primary min-h-14 px-7 text-base sm:text-lg">{{ $button }}</a>
            @if ($link)
                <a href="{{ $linkHref }}" class="font-bold text-navy underline underline-offset-2 hover:text-court-deep">{{ $link }}</a>
            @endif
        </div>
    </div>
</section>
