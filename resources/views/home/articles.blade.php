{{-- The newest guides: one big, up to four small. The topic chips open each category. --}}
@php
    $lead = $articles->first();
    $rest = $articles->slice(1);
    $topics = $articles->pluck('category')->filter()->unique('id');
@endphp

<section class="site-wrap py-8 sm:py-20" aria-labelledby="articles-h">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <x-home.heading id="articles-h" eyebrow="Learn" :title="page_text('home.articles_title')" />
        <a href="{{ route('university') }}" class="site-link inline-flex items-center gap-1.5">All guides <x-icon name="arrow-right" class="size-4" /></a>
    </div>

    <div class="-mx-4 mt-6 flex gap-2 overflow-x-auto px-4 pb-1 sm:mx-0 sm:flex-wrap sm:px-0">
        <a href="{{ route('university') }}" class="site-chip site-chip-on shrink-0">All</a>
        @foreach ($topics as $topic)
            <a href="{{ $topic->url() }}" class="site-chip shrink-0 font-normal">{{ $topic->name }}</a>
        @endforeach
    </div>

    <div class="mt-6 grid gap-5 lg:grid-cols-[minmax(0,1.15fr)_minmax(0,1fr)]">
        <article class="site-card group relative flex flex-col p-5">
            @include('home.partials.article-image', ['article' => $lead, 'height' => 'h-56 sm:h-72'])
            @if ($lead->category) <span class="mt-4 self-start rounded-full bg-court-soft px-2.5 py-0.5 text-sm font-bold text-court-deep">{{ $lead->category->name }}</span> @endif
            <h3 class="mt-2 font-display text-[24px] leading-[27px] font-bold sm:text-[34px] sm:leading-10">
                <a href="{{ $lead->url() }}" class="text-court no-underline after:absolute after:inset-0 group-hover:underline">{{ $lead->title }}</a>
            </h3>
            @if ($lead->key_answer) <p class="mt-2 text-muted">{{ str($lead->key_answer)->limit(160) }}</p> @endif
            <p class="mt-3 flex items-center gap-1.5 text-muted"><x-icon name="clock" class="size-4" /> {{ $lead->readingMinutes() }} min read</p>
        </article>

        @if ($rest->isNotEmpty())
            <div class="grid gap-5 sm:grid-cols-2">
                @foreach ($rest as $article)
                    <article class="site-card group relative flex flex-col p-4">
                        @include('home.partials.article-image', ['article' => $article, 'height' => 'h-36'])
                        @if ($article->category) <span class="mt-3 self-start rounded-full bg-court-soft px-2.5 py-0.5 text-sm font-bold text-court-deep">{{ $article->category->name }}</span> @endif
                        <h3 class="mt-2 font-display text-[19px] leading-[24px] font-semibold sm:text-[22px] sm:leading-7">
                            <a href="{{ $article->url() }}" class="text-court no-underline after:absolute after:inset-0 group-hover:underline">{{ $article->title }}</a>
                        </h3>
                    </article>
                @endforeach
            </div>
        @endif
    </div>
</section>
