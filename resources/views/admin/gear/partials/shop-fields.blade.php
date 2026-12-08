{{-- Shop fields; $bag is the error bag, so only the form that was sent shows its typed values back. --}}
@php
    $errorBag = $errors->getBag($bag);
    $v = fn (string $field) => $errorBag->any() ? old($field) : $shop?->getAttribute($field);
    $id = fn (string $field) => "{$bag}-{$field}";
    $fields = [
        'name' => ['Name', 'MyPickleball'],
        'location' => ['Ships from', 'QLD'],
        'website' => ['Website', 'https://'],
        'promo_code' => ['Promo code', 'DINK10'],
        'promo_text' => ['What the code gives', '10% off'],
    ];
@endphp

@foreach ($fields as $field => [$label, $placeholder])
    <div>
        <label for="{{ $id($field) }}" class="mb-1 block text-sm font-bold text-navy">{{ $label }}</label>
        <input id="{{ $id($field) }}" name="{{ $field }}" value="{{ $v($field) }}" @if ($field === 'website') type="url" @endif @required($field === 'name') placeholder="{{ $placeholder }}" class="field w-full">
        @if ($errorBag->has($field)) <p class="mt-1 text-xs font-bold text-[#b42318]">{{ $errorBag->first($field) }}</p> @endif
    </div>
@endforeach
<div>
    <label for="{{ $id('brand_id') }}" class="mb-1 block text-sm font-bold text-navy">Brand’s own store?</label>
    <select id="{{ $id('brand_id') }}" name="brand_id" class="field w-full">
        <option value="">No, a general shop</option>
        @foreach ($brandOptions as $value => $name)
            <option value="{{ $value }}" @selected((string) $v('brand_id') === (string) $value)>Yes, {{ $name }}’s store</option>
        @endforeach
    </select>
</div>
