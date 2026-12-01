{{--
    The uploaded logo from System Settings, or the design system's mark: the ball over the net.
    The arc is white on the blue sidebar (on-dark), court blue anywhere else.
--}}
@props(['custom' => true, 'onDark' => false])

@if ($custom && config('app.logo'))
    <img src="{{ asset(config('app.logo')) }}" alt="" {{ $attributes->class('shrink-0 rounded-xl object-contain') }}>
@else
    <svg viewBox="0 0 40 40" aria-hidden="true" {{ $attributes->class(['shrink-0', 'text-white' => $onDark, 'text-court' => ! $onDark]) }}>
        <path d="M6 28 Q20 2 34 28" fill="none" stroke="currentColor" stroke-width="2.5" stroke-dasharray="2 4" stroke-linecap="round" />
        <line x1="4" y1="31" x2="36" y2="31" stroke="#5DC293" stroke-width="3" stroke-linecap="round" />
        <circle cx="20" cy="12" r="5" fill="#FFC93C" />
    </svg>
@endif
