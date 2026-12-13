{{-- The FAQs page (/learn/faqs) at a glance: what it lists, and its own text. The text form is the same one
     as Content > Pages > "Learn: FAQs" and saves to the same place, then comes back here. --}}
@php
    $canEdit = auth()->user()->can('pages.update');
    $listed = $faqPage['topics']->sum();
    $changed = $faqPage['saved']->count();
@endphp

<section class="card mt-4 overflow-hidden" aria-labelledby="faq-page-h">
    <div class="flex flex-wrap items-start justify-between gap-3 p-4">
        <div class="min-w-0 space-y-2">
            <h2 id="faq-page-h" class="font-display text-lg leading-6 font-bold">The FAQs page</h2>
            <p class="text-sm text-muted">
                <a href="{{ route('learn.faqs') }}" target="_blank" class="font-mono text-xs font-bold text-court hover:underline">/learn/faqs</a>
                lists {{ $listed }} {{ str('question')->plural($listed) }}: every published one with a topic, plus any placed on that page.
                The Learn page’s questions card links to it.
            </p>
            @if ($faqPage['topics']->isNotEmpty())
                <p class="flex flex-wrap gap-1.5">
                    @foreach ($faqPage['topics'] as $topic => $count)
                        <span class="badge-muted">{{ \App\Models\Faq::topicName($topic) }} · {{ $count }}</span>
                    @endforeach
                </p>
            @endif
        </div>
        <div class="flex shrink-0 flex-wrap gap-2">
            <a href="{{ route('admin.faqs', ['on' => \App\Models\Faq::FAQ_PAGE]) }}" class="btn-outline">Show its questions</a>
            <a href="{{ route('learn.faqs') }}" target="_blank" data-reload class="btn-outline"><x-icon name="external-link" class="size-4" /> View page</a>
        </div>
    </div>

    {{-- Open again after a save that didn't pass, so the message is in view. --}}
    <details class="group border-t border-line" @if ($errors->has('texts.*')) open @endif>
        <summary class="flex cursor-pointer list-none items-center justify-between gap-3 px-4 py-3 text-sm font-bold hover:bg-surface">
            <span>
                Page text and topic names
                @if ($changed) <span class="badge-review ml-1">{{ $changed }} changed</span> @endif
            </span>
            <x-icon name="chevron-down" class="size-4 text-muted transition-transform group-open:rotate-180" />
        </summary>
        <form method="POST" action="{{ route('admin.pages.update', 'faqs') }}" class="border-t border-line p-4">
            @csrf
            @method('PUT')
            <fieldset @disabled(! $canEdit) class="grid gap-4 md:grid-cols-2">
                <legend class="sr-only">Text on the FAQs page</legend>
                @include('admin.pages.text-fields', ['fields' => $faqPage['fields'], 'saved' => $faqPage['saved']])
            </fieldset>
            @if ($canEdit)
                <div class="mt-4 flex flex-wrap items-center gap-3 border-t border-line pt-4">
                    <button class="btn-gold">Save page text</button>
                    <span class="text-xs text-muted">Clear a box to go back to the built-in wording. Topic names show on the page and in the topic list above.</span>
                </div>
            @else
                <p class="mt-4 text-sm text-muted">Changing this text needs the “Change the text on site pages” permission.</p>
            @endif
        </form>
    </details>
</section>
