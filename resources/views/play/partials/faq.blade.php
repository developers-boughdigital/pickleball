{{--
    The location page's questions, from Content > FAQs with this page's numbers filled in.
    Rendered per visit (the rest of the page is cached) so edits show straight away. The
    column is always output so "Nearby areas" stays on the right.
--}}
<div class="flex flex-col">
    @if ($faqs)
        <h2 class="area-h2 mb-3">Questions about pickleball in {{ $place }}</h2>
        @foreach ($faqs as $item)
            <details class="border-t border-line py-3" @if ($loop->first) open @endif>
                <summary class="min-h-7 cursor-pointer text-base font-bold sm:text-lg">{{ $item['question'] }}</summary>
                @foreach (preg_split('/\R{2,}/', trim($item['answer'])) as $paragraph)
                    <p class="mt-1.5 text-muted">{!! nl2br(e($paragraph)) !!}</p>
                @endforeach
            </details>
        @endforeach
    @endif
</div>
