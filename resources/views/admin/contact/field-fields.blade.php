{{-- One contact form field. $bag holds this form's errors; $key keeps the ids unique. --}}
@php
    use App\Models\ContactField;

    $v = fn (string $name, $default = null) => $bag->any() ? old($name) : ($field ? $field->getAttribute($name) : $default);
    $options = $bag->any() ? old('options_text') : implode("\n", $field?->options ?? []);
    $err = fn (string $name) => $bag->first($name);
@endphp

<div x-data="{ type: @js($v('type', 'text')) }" class="grid gap-3 sm:grid-cols-2">
    <div>
        <label for="{{ $key }}-label" class="mb-1 block text-sm font-bold text-navy">Label</label>
        <input id="{{ $key }}-label" name="label" value="{{ $v('label') }}" required maxlength="120" placeholder="What the field asks for" class="field w-full">
        @if ($err('label')) <p class="mt-1 text-xs font-bold text-[#b42318]">{{ $err('label') }}</p> @endif
    </div>
    <div>
        <label for="{{ $key }}-type" class="mb-1 block text-sm font-bold text-navy">Type</label>
        <select id="{{ $key }}-type" name="type" x-model="type" class="field w-full">
            @foreach (ContactField::TYPES as $value => $name)
                <option value="{{ $value }}" @selected($v('type', 'text') === $value)>{{ $name }}</option>
            @endforeach
        </select>
    </div>
    <div x-show="type === 'select'" class="sm:col-span-2">
        <label for="{{ $key }}-options" class="mb-1 block text-sm font-bold text-navy">Choices <span class="font-normal text-muted">(one per line)</span></label>
        <textarea id="{{ $key }}-options" name="options_text" rows="4" class="field h-auto w-full py-2">{{ $options }}</textarea>
        @if ($err('options')) <p class="mt-1 text-xs font-bold text-[#b42318]">{{ $err('options') }}</p> @endif
    </div>
    <div x-show="type !== 'checkbox'">
        <label for="{{ $key }}-placeholder" class="mb-1 block text-sm font-bold text-navy"><span x-text="type === 'select' ? 'First line (before a choice)' : 'Hint text in the box'">Hint text in the box</span></label>
        <input id="{{ $key }}-placeholder" name="placeholder" value="{{ $v('placeholder') }}" maxlength="200" class="field w-full">
    </div>
    <div>
        <label for="{{ $key }}-help" class="mb-1 block text-sm font-bold text-navy">Help under the field</label>
        <input id="{{ $key }}-help" name="help" value="{{ $v('help') }}" maxlength="300" class="field w-full">
    </div>
    <div class="flex flex-wrap gap-x-5 gap-y-2 text-sm sm:col-span-2">
        @foreach (['required' => ['Required', false], 'half' => ['Half width (two side by side)', false], 'active' => ['Show on the form', true]] as $name => [$text, $default])
            <label class="flex items-center gap-2">
                <input type="hidden" name="{{ $name }}" value="0">
                <input type="checkbox" name="{{ $name }}" value="1" @checked($v($name, $default)) class="accent-brand-500"> {{ $text }}
            </label>
        @endforeach
    </div>
</div>
