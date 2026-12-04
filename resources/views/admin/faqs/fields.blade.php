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

<div>
    <label for="{{ $prefix }}answer" class="mb-1 block text-sm font-bold">Answer</label>
    <textarea id="{{ $prefix }}answer" name="answer" rows="5" maxlength="3000" required @class(['field h-auto w-full py-2 leading-5', 'border-[#b42318]' => $bag->has('answer')])>{{ $value('answer', $faq?->answer) }}</textarea>
    @if ($bag->has('answer'))
        <p class="mt-1 text-xs font-bold text-[#b42318]">{{ $bag->first('answer') }}</p>
    @else
        <p class="mt-1 text-xs text-muted">Plain text. Leave a blank line to start a new paragraph.</p>
    @endif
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

<label class="flex items-center gap-2 text-sm">
    <input type="hidden" name="published" value="0">
    <input type="checkbox" name="published" value="1" @checked($value('published', $faq?->published ?? true)) class="size-4 accent-court">
    Show on the site
</label>
