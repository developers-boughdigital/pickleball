{{-- One paddle in a guide. $bag holds this form's errors; $key keeps the field ids unique. --}}
@php($v = fn (string $field) => $bag->any() ? old($field) : $item?->getAttribute($field))

<div>
    <label for="{{ $key }}-paddle" class="mb-1 block text-sm font-bold text-navy">Paddle</label>
    <select id="{{ $key }}-paddle" name="paddle_id" required class="field w-full">
        <option value="">Choose</option>
        @foreach ($paddles as $id => $name)
            <option value="{{ $id }}" @selected((string) $v('paddle_id') === (string) $id)>{{ $name }}</option>
        @endforeach
    </select>
    @if ($bag->has('paddle_id')) <p class="mt-1 text-xs font-bold text-[#b42318]">{{ $bag->first('paddle_id') }}</p> @endif
</div>
<div>
    <label for="{{ $key }}-label" class="mb-1 block text-sm font-bold text-navy">Best for</label>
    <input id="{{ $key }}-label" name="label" value="{{ $v('label') }}" required maxlength="120" placeholder="best overall" class="field w-full">
    @if ($bag->has('label')) <p class="mt-1 text-xs font-bold text-[#b42318]">{{ $bag->first('label') }}</p> @endif
</div>
<div class="md:col-span-2">
    <label for="{{ $key }}-writeup" class="mb-1 block text-sm font-bold text-navy">Write-up</label>
    <textarea id="{{ $key }}-writeup" name="writeup" rows="4" maxlength="5000" class="field h-auto w-full py-2" placeholder="Why it made the list, what it’s like to play with, who should skip it. 120 to 180 words.">{{ $v('writeup') }}</textarea>
</div>
