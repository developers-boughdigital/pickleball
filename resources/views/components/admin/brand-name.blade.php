{{-- Last part of the name in gold ("PickleBall" is Pickle + Ball). A single plain word stays white. Uses the words after the logo from Settings. --}}
@props(['accent' => 'text-ball'])

@php
    $name = \App\Support\Brand::text();
    preg_match('/^(.*\S)(\s+\S+|[A-Z][^A-Z\s]*)$/u', $name, $parts);
@endphp

<span {{ $attributes }}>@if ($parts){{ $parts[1] }}<span class="{{ $accent }}">{{ $parts[2] }}</span>@else{{ $name }}@endif</span>
