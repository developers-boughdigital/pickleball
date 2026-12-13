{{-- Shared by the add form and each FAQ's edit form. $faq is null when adding. --}}
@php
    $prefix = $faq ? "faq-{$faq->id}-" : 'new-';
    $sent = old('form') === $prefix;
    $value = fn (string $field, $current = null) => $sent ? old($field, $current) : $current;
    $bag = $faq ? $errors->getBag("faq{$faq->id}") : $errors->getBag('default');
    $pages = $value('pages', $faq ? implode("\n", $faq->pages) : ($on !== '' ? $on : ''));
@endphp

<input type="hidden" name="form" value="{{ $prefix }}">

<div>
    <label for="{{ $prefix }}question" class="mb-1 block text-sm font-bold">Question</label>
    <input id="{{ $prefix }}question" name="question" value="{{ $value('question', $faq?->question) }}" maxlength="255" required @class(['field w-full', 'border-[#b42318]' => $bag->has('question')])>
    @if ($bag->has('question')) <p class="mt-1 text-xs font-bold text-[#b42318]">{{ $bag->first('question') }}</p> @endif
</div>

<div x-data="{
    add(word) {
        const box = $refs.answer;
        const at = box.selectionStart ?? box.value.length;
        box.setRangeText(word, at, box.selectionEnd ?? at, 'end');
        box.focus();
    },
}">
    <label for="{{ $prefix }}answer" class="mb-1 block text-sm font-bold">Answer</label>
    <textarea id="{{ $prefix }}answer" x-ref="answer" name="answer" rows="5" maxlength="3000" required @class(['field h-auto w-full py-2 leading-5', 'border-[#b42318]' => $bag->has('answer')])>{{ $value('answer', $faq?->answer) }}</textarea>
    @if ($bag->has('answer'))
        <p class="mt-1 text-xs font-bold text-[#b42318]">{{ $bag->first('answer') }}</p>
    @else
        <p class="mt-1 text-xs text-muted">Plain text. Leave a blank line to start a new paragraph.</p>
    @endif

    {{-- The words each Find play page fills in from the directory. --}}
    <details class="mt-2 rounded-lg border border-line bg-surface/60 text-xs" @if ($faq?->isAutoFilled()) open @endif>
        <summary class="cursor-pointer px-3 py-2 font-bold">Auto-fill on Find play pages</summary>
        <div class="space-y-2 px-3 pb-3">
            <p class="text-muted">
                Each state, city and suburb page puts its own data in place of these, in the question or the answer. Click one to add it to the answer.
                If a page has no data for one, the question is left out there; put a part in [square brackets] to drop just that part.
            </p>
            <ul class="divide-y divide-line rounded-md bg-white ring-1 ring-line">
                @foreach ($fills as $name => [$meaning, $example])
                    <li class="flex items-start gap-2 px-2 py-1.5">
                        <button type="button" @click="add(@js('{'.$name.'}'))" class="shrink-0 rounded bg-court-soft px-1.5 py-0.5 font-mono font-bold text-court-deep hover:bg-court hover:text-white" title="Add to the answer">{{ '{'.$name.'}' }}</button>
                        <span class="min-w-0 text-muted">{{ $meaning }}. <span class="text-navy">On /play: “{{ $example }}”</span></span>
                    </li>
                @endforeach
            </ul>
        </div>
    </details>
</div>

<div x-data="{
    pages: @js($pages),
    lines() { return this.pages.split('\n').map(line => line.trim()).filter(Boolean) },
    has(address) { return this.lines().includes(address) },
    toggle(address) { this.pages = (this.has(address) ? this.lines().filter(line => line !== address) : [...this.lines(), address]).join('\n') },
}">
    <label for="{{ $prefix }}pages" class="mb-1 block text-sm font-bold">Show on</label>
    <textarea id="{{ $prefix }}pages" name="pages" x-model="pages" rows="3" required placeholder="/&#10;play/*" @class(['field h-auto w-full py-2 font-mono text-xs leading-5', 'border-[#b42318]' => $bag->has('pages')])></textarea>
    @if ($bag->has('pages'))
        <p class="mt-1 text-xs font-bold text-[#b42318]">{{ $bag->first('pages') }}</p>
    @else
        <p class="mt-1 text-xs text-muted">One address per line. <code>/</code> is the home page, <code>play/*</code> every page under /play, <code>*</code> every page.</p>
    @endif
    <div class="mt-2 flex flex-wrap gap-1.5">
        @foreach ($suggestions as $address => $name)
            <button type="button" title="{{ $address }}" class="rounded-full border px-2.5 py-0.5 text-xs font-bold hover:border-court hover:text-court"
                :class="has(@js($address)) ? 'border-court bg-court-soft text-court-deep' : 'border-line-strong bg-white text-navy'" @click="toggle(@js($address))">
                {{ $name }}
            </button>
        @endforeach
    </div>
</div>

{{-- The FAQs page (/learn/faqs) lists every question with a topic, under that topic. --}}
<div class="grid gap-3 sm:grid-cols-3">
    <div>
        <label for="{{ $prefix }}topic" class="mb-1 block text-sm font-bold">On the FAQs page</label>
        <select id="{{ $prefix }}topic" name="topic" @class(['field w-full', 'border-[#b42318]' => $bag->has('topic')])>
            <option value="">Not listed there</option>
            @foreach (array_keys(\App\Models\Faq::TOPICS) as $key)
                <option value="{{ $key }}" @selected($value('topic', $faq?->topic) === $key)>Under {{ \App\Models\Faq::topicName($key) }}</option>
            @endforeach
        </select>
        @if ($bag->has('topic')) <p class="mt-1 text-xs font-bold text-[#b42318]">{{ $bag->first('topic') }}</p> @endif
    </div>
    <div>
        <label for="{{ $prefix }}link_url" class="mb-1 block text-sm font-bold">Full guide link <span class="font-normal text-muted">(optional)</span></label>
        <input id="{{ $prefix }}link_url" name="link_url" value="{{ $value('link_url', $faq?->link_url) }}" maxlength="500" placeholder="/learn/… or a full address" @class(['field w-full', 'border-[#b42318]' => $bag->has('link_url')])>
        @if ($bag->has('link_url')) <p class="mt-1 text-xs font-bold text-[#b42318]">{{ $bag->first('link_url') }}</p> @endif
    </div>
    <div>
        <label for="{{ $prefix }}link_label" class="mb-1 block text-sm font-bold">Link text</label>
        <input id="{{ $prefix }}link_label" name="link_label" value="{{ $value('link_label', $faq?->link_label) }}" maxlength="120" placeholder="Read the full guide" class="field w-full">
    </div>
</div>

<label class="flex items-center gap-2 text-sm">
    <input type="hidden" name="published" value="0">
    <input type="checkbox" name="published" value="1" @checked($value('published', $faq?->published ?? true)) class="size-4 accent-court">
    Show on the site
</label>
