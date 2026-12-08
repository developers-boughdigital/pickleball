{{-- A paddle's photo, or a dashed outline with its name until one is uploaded. --}}
@props(['paddle', 'path' => null])

@php($path ??= $paddle->image)

@if ($path)
    <img src="{{ asset($path) }}" alt="{{ $paddle->fullName() }}" loading="lazy" {{ $attributes->class('object-contain') }}>
@else
    <div {{ $attributes->class('grid place-items-center rounded-xl border-2 border-dashed border-line-strong/60 p-3 text-center text-muted') }}>
        <span>{{ $slot->isEmpty() ? $paddle->fullName() : $slot }}</span>
    </div>
@endif
