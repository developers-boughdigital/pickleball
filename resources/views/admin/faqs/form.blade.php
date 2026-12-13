{{--
    One question's form, for adding ($faq null) or changing it. Needs $prefix (unique on the page), $anchor
    (where to come back to) and $mode:
    - "section": the FAQs page tab. Pick its section; showing it at the bottom of other pages is optional.
    - "pages": the Other pages tab. Pick its pages; listing it on the FAQs page is optional.
    $presetTopic / $presetPages fill a new question's place in.
--}}
@php
    use App\Models\Faq;

    $sent = old('form') === $prefix;
    $value = fn (string $field, $current = null) => $sent ? old($field, $current) : $current;
    // Only the form that was sent shows its mistakes.
    $bag = $sent ? $errors->getBag($faq ? "faq{$faq->id}" : 'default') : new \Illuminate\Support\MessageBag;
    $problem = fn (string $field) => $bag->has($field) ? '<p class="mt-1 text-xs font-bold text-[#b42318]">'.e($bag->first($field)).'</p>' : '';

    $topic = $value('topic', $faq ? ($faq->topic ?? (in_array(Faq::FAQ_PAGE, $faq->pages ?? [], true) ? 'more' : '')) : ($presetTopic ?? ''));
    $pages = $value('pages', $faq ? implode("\n", array_diff($faq->pages ?? [], [Faq::FAQ_PAGE])) : ($presetPages ?? ''));
    $sections = [...array_keys(Faq::TOPICS), 'more'];
@endphp

<input type="hidden" name="form" value="{{ $prefix }}">
<input type="hidden" name="anchor" value="{{ $anchor }}">

<div>
    <label for="{{ $prefix }}question" class="mb-1 block text-sm font-bold">Question</label>
    <input id="{{ $prefix }}question" name="question" value="{{ $value('question', $faq?->question) }}" maxlength="255" required @class(['field w-full', 'border-[#b42318]' => $bag->has('question')])>
    {!! $problem('question') !!}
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
    <textarea id="{{ $prefix }}answer" x-ref="answer" name="answer" rows="4" maxlength="3000" required @class(['field h-auto w-full py-2 leading-5', 'border-[#b42318]' => $bag->has('answer')])>{{ $value('answer', $faq?->answer) }}</textarea>
    @if ($bag->has('answer'))
        {!! $problem('answer') !!}
    @else
        <p class="mt-1 text-xs text-muted">Plain text. Leave a blank line to start a new paragraph.</p>
    @endif

    @if ($mode === 'pages')
        {{-- The words each Find play page fills in from the directory. --}}
        <details class="mt-2 rounded-lg border border-line bg-surface/60 text-xs" @if ($faq?->isAutoFilled()) open @endif>
            <summary class="cursor-pointer px-3 py-2 font-bold">Auto-fill on Find play pages</summary>
            <div class="space-y-2 px-3 pb-3">
                <p class="text-muted">
                    Each state, city and suburb page puts its own data in place of these, in the question or the answer. Click one to add it to the answer.
                    If a page has no data for one, the question is left out there; put a part in [square brackets] to drop just that part.
                </p>
                <ul class="divide-y divide-line rounded-md bg-white ring-1 ring-line">
                    @foreach ($fills as $name => [$meaning, $sample])
                        <li class="flex items-start gap-2 px-2 py-1.5">
                            <button type="button" @click="add(@js('{'.$name.'}'))" class="shrink-0 rounded bg-court-soft px-1.5 py-0.5 font-mono font-bold text-court-deep hover:bg-court hover:text-white" title="Add to the answer">{{ '{'.$name.'}' }}</button>
                            <span class="min-w-0 text-muted">{{ $meaning }}. <span class="text-navy">On /play: “{{ $sample }}”</span></span>
                        </li>
                    @endforeach
                </ul>
            </div>
        </details>
    @endif
</div>

{{-- Where it shows: the FAQs page tab asks for the section first, the Other pages tab for the pages. --}}
@if ($mode === 'section')
    @include('admin.faqs.section-fields')
@endif

<div x-data="{
    pages: @js($pages),
    lines() { return this.pages.split('\n').map(line => line.trim()).filter(Boolean) },
    has(address) { return this.lines().includes(address) },
    toggle(address) { this.pages = (this.has(address) ? this.lines().filter(line => line !== address) : [...this.lines(), address]).join('\n') },
}">
    @if ($mode === 'section')
        <details class="rounded-lg border border-line" @if (trim($pages) !== '' || $bag->has('pages')) open @endif>
            <summary class="cursor-pointer px-3 py-2 text-sm font-bold">Also show it at the bottom of other pages <span class="font-normal text-muted">(optional)</span></summary>
            <div class="px-3 pb-3">
    @else
        <p class="mb-1 text-sm font-bold">Show it at the bottom of</p>
    @endif

    <div class="flex flex-wrap gap-1.5">
        @foreach ($suggestions as $address => $name)
            <button type="button" title="{{ $address }}" class="rounded-full border px-2.5 py-0.5 text-xs font-bold hover:border-court hover:text-court"
                :class="has(@js($address)) ? 'border-court bg-court-soft text-court-deep' : 'border-line-strong bg-white text-navy'" @click="toggle(@js($address))">
                {{ $name }}
            </button>
        @endforeach
    </div>
    <label for="{{ $prefix }}pages" class="mt-2 mb-1 block text-xs text-muted">Pages picked (or type an address, one per line)</label>
    <textarea id="{{ $prefix }}pages" name="pages" x-model="pages" rows="2" @class(['field h-auto w-full py-2 font-mono text-xs leading-5', 'border-[#b42318]' => $bag->has('pages')])></textarea>
    @if ($bag->has('pages'))
        {!! $problem('pages') !!}
    @else
        <p class="mt-1 text-xs text-muted"><code>play/*</code> means every page under /play, <code>*</code> every page.</p>
    @endif

    @if ($mode === 'section')
            </div>
        </details>
    @endif
</div>

@if ($mode === 'pages')
    <details class="rounded-lg border border-line" @if ($topic !== '' || $bag->has('topic') || $bag->has('link_url')) open @endif>
        <summary class="cursor-pointer px-3 py-2 text-sm font-bold">Also list it on the FAQs page <span class="font-normal text-muted">(optional)</span></summary>
        <div class="px-3 pb-3">@include('admin.faqs.section-fields')</div>
    </details>
@endif

<label class="flex items-center gap-2 text-sm">
    <input type="hidden" name="published" value="0">
    <input type="checkbox" name="published" value="1" @checked($value('published', $faq?->published ?? true)) class="size-4 accent-court">
    Show on the site
</label>
