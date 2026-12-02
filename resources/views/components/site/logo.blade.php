{{-- The name is stacked one word a line; a one-word name like "PickleBall" is split at its capitals. --}}
@props(['dark' => false])

@php
    $words = preg_split('/\s+/', trim(config('app.name')));
    if (count($words) === 1) {
        $words = preg_split('/(?<=[a-z])(?=[A-Z])/', $words[0]);
    }
    $words = array_map('mb_strtolower', $words);
    // Last word darkest, the one before it coloured, any earlier ones small.
    $last = array_pop($words);
    $middle = array_pop($words);
    $small = implode(' ', $words);
    $line = $dark ? '#FFFFFF' : '#0F1B2D';
@endphp

<a href="{{ route('home') }}" {{ $attributes->class('flex flex-none items-center gap-2.5 no-underline') }} aria-label="{{ config('app.name') }}, home">
    @if (config('app.logo'))
        <img src="{{ asset(config('app.logo')) }}" alt="" class="size-10 rounded-xl object-contain">
    @else
        <svg viewBox="0 0 64 40" class="h-auto w-[52px]" aria-hidden="true">
            <path d="M8 34 Q 32 -2 56 34" fill="none" stroke="#5DC293" stroke-width="3" stroke-linecap="round" stroke-dasharray="0.5 6" />
            <circle cx="32" cy="12" r="6" fill="#FFC93C" />
            <line x1="4" y1="35" x2="60" y2="35" stroke="{{ $line }}" stroke-width="3.5" stroke-linecap="round" />
            <line x1="32" y1="24" x2="32" y2="35" stroke="{{ $line }}" stroke-width="3.5" stroke-linecap="round" />
        </svg>
    @endif
    <span class="grid font-display text-[17px] leading-[15px] font-bold">
        @if ($small !== '')
            <span @class(['text-[13px] leading-[13px]', 'text-[#9fb3d1]' => $dark, 'text-muted' => ! $dark])>{{ $small }}</span>
        @endif
        @if ($middle)
            <span @class(['text-ball' => $dark, 'text-court' => ! $dark])>{{ $middle }}</span>
        @endif
        <span @class(['text-white' => $dark, 'text-navy' => ! $dark])>{{ $last }}</span>
    </span>
</a>
