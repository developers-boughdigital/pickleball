{{-- Labelled dropdown for forms. $options is a list of values (shown as-is) or [value => label]. --}}
@props(['name', 'label', 'options' => [], 'selected' => null, 'placeholder' => '—', 'icon' => null])

@php
    $options = array_is_list($options) ? array_combine($options, $options) : $options;
    $error = $errors->first($name);
@endphp

<div>
    <label for="{{ $name }}" class="mb-1 block text-sm font-bold text-navy">{{ $label }}</label>
    <div class="relative">
        @if ($icon)
            <x-icon :name="$icon" class="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted" />
        @endif
        <select id="{{ $name }}" name="{{ $name }}" {{ $attributes->class(['field w-full cursor-pointer appearance-none pr-8', 'pl-8' => $icon, 'border-[#b42318] bg-red-50/40' => $error]) }}>
            @if ($placeholder !== false)
                <option value="">{{ $placeholder }}</option>
            @endif
            @foreach ($options as $value => $text)
                <option value="{{ $value }}" @selected((string) $selected === (string) $value)>{{ $text }}</option>
            @endforeach
        </select>
        <x-icon name="chevron-down" class="pointer-events-none absolute top-1/2 right-2.5 size-4 -translate-y-1/2 text-court" />
    </div>
    @if ($error)
        <p class="mt-1 flex items-center gap-1 text-xs font-bold text-[#b42318]"><x-icon name="triangle-alert" class="size-4" /> {{ $error }}</p>
    @endif
</div>
