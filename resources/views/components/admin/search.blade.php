{{-- Search box that filters as you type. --}}
@props(['name' => 'search', 'value' => null, 'placeholder' => 'Search'])

<label {{ $attributes->class('relative block') }}>
    <span class="sr-only">{{ $placeholder }}</span>
    <x-icon name="search" class="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted" />
    <input
        type="search"
        name="{{ $name }}"
        value="{{ $value }}"
        placeholder="{{ $placeholder }}"
        autocomplete="off"
        @input.debounce.400ms="$el.form.requestSubmit()"
        class="field w-full pl-8"
    >
</label>
