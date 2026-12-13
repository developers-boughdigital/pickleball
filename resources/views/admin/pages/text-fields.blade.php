{{-- The boxes for one page's text (PageText::pages()), with "Changed" and "Use built-in text".
     Needs $fields, $saved (rows by key) and $canEdit. Used by Content > Pages and Content > FAQs. --}}
@foreach ($fields as $field => [$label, $builtIn])
    @php
        $type = $fields[$field][2] ?? 'text';
        $row = $saved[$field] ?? null;
        $name = "texts[{$field}]";
        $error = $errors->first("texts.{$field}");
    @endphp
    <div x-data="{ value: @js(old("texts.{$field}", $row?->value ?? $builtIn)), builtIn: @js($builtIn) }">
        <label for="text-{{ $field }}" class="mb-1 flex flex-wrap items-baseline justify-between gap-2 text-sm font-bold">
            <span>{{ $label }}</span>
            <span x-show="value.trim() !== builtIn" x-cloak class="flex items-center gap-2 text-xs font-normal">
                <span class="badge-review">Changed</span>
                @if ($canEdit)
                    <button type="button" @click="value = builtIn" class="font-bold text-court hover:underline">Use built-in text</button>
                @endif
            </span>
        </label>
        @if ($type === 'textarea')
            <textarea id="text-{{ $field }}" name="{{ $name }}" x-model="value" rows="3" maxlength="1000" @class(['field h-auto w-full py-2 leading-5', 'border-[#b42318]' => $error])></textarea>
        @else
            <input id="text-{{ $field }}" name="{{ $name }}" type="text" x-model="value" maxlength="160" @class(['field w-full', 'border-[#b42318]' => $error])>
        @endif
        @if ($error)
            <p class="mt-1 text-xs text-[#b42318]">{{ $error }}</p>
        @elseif ($row)
            <p class="mt-1 text-xs text-muted">Changed {{ $row->updated_at->diffForHumans() }}{{ $row->editor ? ' by '.$row->editor->name : '' }}.</p>
        @endif
    </div>
@endforeach
