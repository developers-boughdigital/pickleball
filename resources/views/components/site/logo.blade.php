{{--
    The logo (System Settings > Logo and name) with the words after it stacked a line each:
    the last word darkest, the one before it coloured, any earlier ones small. See App\Support\Brand.
--}}
@props(['dark' => false])

@php
    use App\Support\Brand;

    ['small' => $small, 'middle' => $middle, 'last' => $last] = Brand::lines();
    $line = $dark ? '#FFFFFF' : '#0F1B2D';
@endphp

<a href="{{ route('home') }}" {{ $attributes->class('flex flex-none items-center gap-2.5 no-underline') }} aria-label="{{ Brand::text() }}, home">
    @if (config('app.logo'))
        <img src="{{ asset(config('app.logo')) }}" alt="" @class(['rounded-xl object-contain', 'size-10' => ! Brand::logoOnly(), 'h-11 w-auto max-w-[220px]' => Brand::logoOnly()])>
    @else
        <svg viewBox="0 0 64 40" class="h-auto w-[52px]" aria-hidden="true">
            <path d="M8 34 Q 32 -2 56 34" fill="none" stroke="#5DC293" stroke-width="3" stroke-linecap="round" stroke-dasharray="0.5 6" />
            <circle cx="32" cy="12" r="6" fill="#FFC93C" />
            <line x1="4" y1="35" x2="60" y2="35" stroke="{{ $line }}" stroke-width="3.5" stroke-linecap="round" />
            <line x1="32" y1="24" x2="32" y2="35" stroke="{{ $line }}" stroke-width="3.5" stroke-linecap="round" />
        </svg>
    @endif
    @unless (Brand::logoOnly())
        <span class="grid font-display text-[17px] leading-[15px] font-bold">
            @if ($small !== '')
                <span @class(['text-[13px] leading-[13px]', 'text-[#9fb3d1]' => $dark, 'text-muted' => ! $dark])>{{ $small }}</span>
            @endif
            @if ($middle !== '')
                <span @class(['text-ball' => $dark, 'text-court' => ! $dark])>{{ $middle }}</span>
            @endif
            <span @class(['text-white' => $dark, 'text-navy' => ! $dark])>{{ $last }}</span>
        </span>
    @endunless
</a>
