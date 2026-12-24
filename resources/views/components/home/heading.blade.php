{{-- The small green line, the heading and an optional intro that open each home page section. --}}
@props(['eyebrow' => null, 'title', 'intro' => null, 'id' => null, 'dark' => false])

<div {{ $attributes->class('max-w-[760px]') }}>
    @if ($eyebrow)
        <p @class(['font-bold', 'text-gum-text' => ! $dark, 'text-gum' => $dark])>{{ $eyebrow }}</p>
    @endif
    <h2 @if ($id) id="{{ $id }}" @endif @class([
        'mt-2 font-display text-[26px] leading-[30px] font-bold sm:text-[40px] sm:leading-[44px]',
        'text-navy' => ! $dark,
        'text-white' => $dark,
    ])>{{ $title }}</h2>
    @if ($intro)
        <p @class(['mt-3 text-base leading-[25px] sm:text-lg sm:leading-7', 'text-muted' => ! $dark, 'text-[#c9d3e3]' => $dark])>{{ $intro }}</p>
    @endif
</div>
