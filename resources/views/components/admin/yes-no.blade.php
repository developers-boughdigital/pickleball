{{-- Yes / No / Unknown as a three-way toggle. Sends "1", "0" or "" (unknown). --}}
@props(['name', 'label', 'value' => null])

@php
    $current = match (true) {
        $value === true, $value === '1', $value === 1 => '1',
        $value === false, $value === '0', $value === 0 => '0',
        default => '',
    };
    $choices = ['1' => 'Yes', '0' => 'No', '' => 'Unknown'];
@endphp

<fieldset class="flex min-h-9 items-center justify-between gap-2 rounded-md border border-line-strong bg-white py-0.5 pr-0.5 pl-2.5 text-sm">
    <legend class="sr-only">{{ $label }}</legend>
    <span class="font-bold" aria-hidden="true">{{ $label }}</span>

    <div class="flex rounded-md bg-surface p-0.5 text-xs font-bold">
        @foreach ($choices as $choice => $text)
            @php($choice = (string) $choice) {{-- PHP turns the "1"/"0" keys into ints --}}
            <label @class([
                'cursor-pointer rounded px-2 py-1 text-muted transition has-checked:bg-white has-checked:shadow-sm has-focus-visible:outline-3 has-focus-visible:outline-court',
                'has-checked:text-gum-text' => $choice === '1',
                'has-checked:text-[#b42318]' => $choice === '0',
                'has-checked:text-navy' => $choice === '',
            ])>
                <input type="radio" name="{{ $name }}" value="{{ $choice }}" @checked($current === $choice) class="sr-only">
                {{ $text }}
            </label>
        @endforeach
    </div>
</fieldset>
