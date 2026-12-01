{{--
    The app name with its last part in gold: "PickleBall" -> Pickle + Ball,
    "Riverside Club" -> Riverside + Club. A single plain word stays white.
--}}
@props(['accent' => 'text-ball'])

@php
    $name = config('app.name');
    preg_match('/^(.*\S)(\s+\S+|[A-Z][^A-Z\s]*)$/u', $name, $parts);
@endphp

<span {{ $attributes }}>@if ($parts){{ $parts[1] }}<span class="{{ $accent }}">{{ $parts[2] }}</span>@else{{ $name }}@endif</span>
