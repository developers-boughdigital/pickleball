{{-- Brand fields; $bag is the error bag, so only the form that was sent shows its typed values back. --}}
@php
    $errorBag = $errors->getBag($bag);
    $v = fn (string $field) => $errorBag->any() ? old($field) : $brand?->getAttribute($field);
    $id = fn (string $field) => "{$bag}-{$field}";
@endphp

@foreach (['name' => ['Name', 'JOOLA', true], 'origin' => ['Where it’s from', 'Australian brand, Sunshine Coast', false], 'website' => ['Website', 'https://', false]] as $field => [$label, $placeholder, $required])
    <div>
        <label for="{{ $id($field) }}" class="mb-1 block text-sm font-bold text-navy">{{ $label }}</label>
        <input id="{{ $id($field) }}" name="{{ $field }}" value="{{ $v($field) }}" @if ($field === 'website') type="url" @endif @required($required) placeholder="{{ $placeholder }}" class="field w-full">
        @if ($errorBag->has($field)) <p class="mt-1 text-xs font-bold text-[#b42318]">{{ $errorBag->first($field) }}</p> @endif
    </div>
@endforeach
<label class="flex items-center gap-2 self-end pb-2 text-sm">
    <input type="checkbox" name="is_australian" value="1" @checked($v('is_australian')) class="accent-brand-500"> Australian brand
</label>
