{{-- The FAQs page part of a question's form: its section and its "Read more" link. Part of admin.faqs.form. --}}
<div class="grid gap-3 sm:grid-cols-3">
    <div>
        <label for="{{ $prefix }}topic" class="mb-1 block text-sm font-bold">Section</label>
        <select id="{{ $prefix }}topic" name="topic" @class(['field w-full', 'border-[#b42318]' => $bag->has('topic')])>
            <option value="">Not on the FAQs page</option>
            @foreach ($sections as $key)
                <option value="{{ $key }}" @selected($topic === $key)>{{ \App\Models\Faq::topicName($key === 'more' ? null : $key) }}</option>
            @endforeach
        </select>
        {!! $problem('topic') !!}
    </div>
    <div>
        <label for="{{ $prefix }}link_url" class="mb-1 block text-sm font-bold">“Read more” link <span class="font-normal text-muted">(optional)</span></label>
        <input id="{{ $prefix }}link_url" name="link_url" value="{{ $value('link_url', $faq?->link_url) }}" maxlength="500" placeholder="/{{ \App\Support\Articles\Studio::section() }}/…" @class(['field w-full', 'border-[#b42318]' => $bag->has('link_url')])>
        {!! $problem('link_url') !!}
    </div>
    <div>
        <label for="{{ $prefix }}link_label" class="mb-1 block text-sm font-bold">Link text</label>
        <input id="{{ $prefix }}link_label" name="link_label" value="{{ $value('link_label', $faq?->link_label) }}" maxlength="120" placeholder="Read the full guide" class="field w-full">
    </div>
</div>
