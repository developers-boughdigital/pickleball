{{--
    What the AI is asked for, as on the "New article with Claude" design: start
    from a title or keyword, source links, or pasted text; then instructions,
    length and what to include. Shared by New article and "Write again" in the
    editor. $brief holds the saved values, if any.
--}}
@php
    use App\Models\Article;
    use App\Support\Articles\DraftWriter;

    $brief ??= [];
    $mode = old('mode', $brief['mode'] ?? 'keyword');
    $sources = array_pad(array_values((array) old('sources', $brief['sources'] ?? [])), 3, '');
    $length = old('length', $brief['length'] ?? 'standard');
    $include = old('include', $brief['include'] ?? array_keys(DraftWriter::INCLUDES));
    $quickAdds = [
        'Add a comparison table' => 'Add a comparison table.',
        'Use our venue data' => 'Use our venue and club numbers for the places mentioned.',
        'Add an FAQ' => 'Finish with an FAQ of the questions people ask most.',
        'Mention YouTube videos to add' => 'Suggest two or three YouTube videos worth embedding (describe them; I’ll find the links).',
    ];
@endphp

<div x-data="{ mode: @js($mode), add(text) { const box = $refs.instructions; box.value = (box.value.trim() ? box.value.trim() + ' ' : '') + text; box.dispatchEvent(new Event('input', { bubbles: true })); } }" class="space-y-4">
    <input type="hidden" name="mode" :value="mode" value="{{ $mode }}">

    <fieldset>
        <legend class="mb-1.5 text-sm font-semibold">1. Start from</legend>
        <div class="inline-flex flex-wrap gap-1 rounded-lg bg-slate-100 p-1" role="tablist">
            @foreach (['keyword' => 'Keyword or title', 'urls' => 'Source URLs', 'paste' => 'Paste text'] as $key => $label)
                <button type="button" role="tab" :aria-selected="mode === @js($key)" @click="mode = @js($key)"
                    class="rounded-md px-3 py-1.5 text-sm font-medium" :class="mode === @js($key) ? 'bg-white text-ink-950 shadow-sm' : 'text-slate-600'">{{ $label }}</button>
            @endforeach
        </div>
    </fieldset>

    <x-admin.input name="topic" label="Title or keyword" :value="old('topic', $brief['topic'] ?? '')" required maxlength="200"
        placeholder="For example: Pickleball serving rules: everything you need to know" :hint="$ai.' writes the final headline from this.'" />

    <div class="grid gap-3 sm:grid-cols-2">
        <x-admin.input name="primary_keyword" label="Primary keyword" :value="old('primary_keyword', $brief['primary_keyword'] ?? '')" maxlength="150" optional placeholder="pickleball serving rules" />
        <x-admin.input name="secondary_keywords" label="Secondary keywords" :value="old('secondary_keywords', $brief['secondary_keywords'] ?? '')" maxlength="2000" optional placeholder="Separate with semicolons" />
    </div>

    <div x-show="mode === 'urls'" x-cloak>
        <p class="mb-1 text-sm font-medium">Source links</p>
        <p class="mb-2 text-xs text-slate-500">Add 1 to 3 pages. {{ $ai }} reads each one, uses the facts, credits the source and writes it in our words. It never copies.</p>
        <div class="space-y-2">
            @foreach ($sources as $i => $source)
                <div>
                    <label for="source-{{ $i }}" class="mb-0.5 block text-xs text-slate-500">Source {{ $i + 1 }}{{ $i === 2 ? ' (optional)' : '' }}</label>
                    <input id="source-{{ $i }}" type="url" name="sources[]" value="{{ $source }}" maxlength="500" placeholder="https://"
                        @class(['field w-full', 'border-red-400' => $errors->has("sources.$i")])>
                    @error("sources.$i") <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>
            @endforeach
        </div>
    </div>

    <div x-show="mode === 'paste'" x-cloak>
        <label for="pasted" class="mb-1 block text-sm font-medium">Paste results, a press release or your notes</label>
        <textarea id="pasted" name="pasted" rows="6" maxlength="30000" class="field h-auto w-full py-2"
            placeholder="Men’s doubles final: Smith and Lee def. Nguyen and Brown 11-7, 9-11, 11-6. 64 players, 3 courts, Saturday 14 Nov.">{{ old('pasted', $brief['pasted'] ?? '') }}</textarea>
        <p class="mt-1 text-xs text-slate-500">For paywalled stories, paste only what you’re allowed to use.</p>
        @error('pasted') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
    </div>

    <div>
        <label for="instructions" class="mb-1.5 block text-sm font-semibold">2. Tell {{ $ai }} what you want</label>
        <textarea id="instructions" name="instructions" x-ref="instructions" rows="5" maxlength="3000" class="field h-auto w-full py-2"
            placeholder="Who it’s for, the angle, what to cover or leave out. For example: the complete guide to serving rules for Australian club players, with a table of common faults.">{{ old('instructions', $brief['instructions'] ?? '') }}</textarea>
        <p class="mt-1.5 flex flex-wrap items-center gap-1.5 text-xs">
            <span class="text-slate-500">Quick adds:</span>
            @foreach ($quickAdds as $label => $text)
                <button type="button" class="rounded-full border border-slate-200 bg-white px-2.5 py-1 font-medium hover:border-brand-400" @click="add(@js($text))">{{ $label }}</button>
            @endforeach
        </p>
        @error('instructions') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
    </div>

    <div class="grid gap-4 sm:grid-cols-2">
        <fieldset>
            <legend class="mb-1 text-sm font-medium">Length</legend>
            <div class="space-y-1">
                @foreach (Article::LENGTHS as $key => [$label])
                    <label class="flex cursor-pointer items-center gap-2 text-sm">
                        <input type="radio" name="length" value="{{ $key }}" class="accent-brand-500" @checked($length === $key)> {{ $label }}
                    </label>
                @endforeach
            </div>
        </fieldset>
        <fieldset>
            <legend class="mb-1 text-sm font-medium">Include</legend>
            <div class="space-y-1">
                @foreach (DraftWriter::INCLUDES as $key => [$label])
                    <label class="flex cursor-pointer items-center gap-2 text-sm">
                        <input type="checkbox" name="include[]" value="{{ $key }}" class="size-4 accent-brand-500" @checked(in_array($key, (array) $include))> {{ $label }}
                    </label>
                @endforeach
            </div>
        </fieldset>
    </div>
</div>
