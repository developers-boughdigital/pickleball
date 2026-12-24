{{-- Questions from Content > FAQs for this page. Blank lines in an answer start a new paragraph. --}}
@props(['faqs', 'title' => 'Common questions'])

<section class="site-wrap py-8 sm:py-16" aria-labelledby="site-faqs-title">
    <div class="max-w-[860px]">
        <h2 id="site-faqs-title" class="site-h2">{{ $title }}</h2>
        <div class="mt-4 border-b border-line">
            @foreach ($faqs as $faq)
                <details class="group border-t border-line py-3" @if ($loop->first) open @endif>
                    <summary class="flex min-h-7 cursor-pointer list-none items-start justify-between gap-4 text-base font-bold [&::-webkit-details-marker]:hidden sm:text-lg">
                        {{ $faq['question'] }}
                        <x-icon name="chevron-down" class="mt-1 size-5 text-court transition group-open:rotate-180" />
                    </summary>
                    <div class="mt-2 space-y-3 leading-7 text-muted">
                        @foreach (preg_split('/\R{2,}/', trim($faq['answer'])) as $paragraph)
                            <p>{!! nl2br(e($paragraph)) !!}</p>
                        @endforeach
                    </div>
                </details>
            @endforeach
        </div>
    </div>
</section>
