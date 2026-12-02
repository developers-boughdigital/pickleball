{{-- Last part of the name in gold ("PickleBall" is Pickle + Ball). A single plain word stays white. --}}
@props(['accent' => 'text-ball'])

@php
    $name = config('app.name');
    preg_match('/^(.*\S)(\s+\S+|[A-Z][^A-Z\s]*)$/u', $name, $parts);
@endphp

<span {{ $attributes }}>@if ($parts){{ $parts[1] }}<span class="{{ $accent }}">{{ $parts[2] }}</span>@else{{ $name }}@endif</span>
