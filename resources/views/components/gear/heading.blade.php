{{-- Gear section heading: the dotted ball flight, then the title. --}}
@props(['title', 'id' => null, 'intro' => null, 'dark' => false])

<div {{ $attributes->class('flex flex-col gap-1.5') }}>
    <svg width="64" height="20" viewBox="0 0 64 20" aria-hidden="true">
        <path d="M2 18 Q30 -4 52 12" fill="none" stroke="#5DC293" stroke-width="2.5" stroke-dasharray="2 5" stroke-linecap="round" />
        <circle cx="56" cy="13" r="5" fill="#FFC93C" />
    </svg>
    <h2 @if ($id) id="{{ $id }}" @endif @class([
        'font-display text-[26px] leading-[29px] font-bold sm:text-[40px] sm:leading-[44px]',
        'text-court' => ! $dark,
        'text-white' => $dark,
    ])>{{ $title }}</h2>
    @if ($intro)
        <p @class(['text-muted' => ! $dark, 'text-[#c9d3e3]' => $dark])>{{ $intro }}</p>
    @endif
</div>
