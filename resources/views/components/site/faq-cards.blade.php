{{-- A page's questions from Content > FAQs as cards, for pages that place them themselves (For clubs, For coaches).
     Blank lines in an answer start a new paragraph. Nothing shows when the page has no published questions. --}}
@props(['title', 'id' => 'questions-h'])

@php
    $faqs = \App\Models\Faq::forPath(request()->path());
@endphp

@if ($faqs)
    <div {{ $attributes }}>
        <h2 id="{{ $id }}" class="font-display text-[26px] leading-[29px] font-bold sm:text-[32px] sm:leading-9">{{ $title }}</h2>
        <div class="mt-6 max-w-[820px] space-y-3">
            @foreach ($faqs as $faq)
                <details class="site-card group p-0">
                    <summary class="flex min-h-14 cursor-pointer list-none items-center justify-between gap-4 px-5 py-3 font-bold [&::-webkit-details-marker]:hidden">
                        {{ $faq['question'] }}
                        <x-icon name="plus" class="size-5 shrink-0 text-court transition group-open:rotate-45" />
                    </summary>
                    <div class="space-y-3 px-5 pb-5 text-muted">
                        @foreach (preg_split('/\R{2,}/', trim($faq['answer'])) as $paragraph)
                            <p>{!! nl2br(e($paragraph)) !!}</p>
                        @endforeach
                    </div>
                </details>
            @endforeach
        </div>
    </div>
@endif
