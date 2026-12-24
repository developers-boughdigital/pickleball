{{-- The FAQs page (/{section}/faqs), from the "Resources section page templates" design, board 3. The questions are
     in Content > FAQs, on its "FAQs page" tab, section by section, with this page's own text beside them. --}}
@php
    use App\Models\Club;
    use App\Models\Faq;

    $url = route('learn.faqs');
    $crumbs = [['Home', route('home')], ['Learn', route('learn')], ['FAQs', $url]];
    $sidebar = $topics ?? $groups->keys();
    // Questions placed on this page are added to its FAQPage markup by the layout; the rest are added here.
    $schema = $search ? [] : Faq::addToSchema([], $groups->flatten()
        ->reject(fn (Faq $faq) => Faq::matches($faq->pages ?? [], Faq::FAQ_PAGE))
        ->map(fn (Faq $faq) => ['question' => $faq->question, 'answer' => $faq->answer])->values()->all());
    $schema = collect($schema)->filter(fn ($node) => ! empty($node['mainEntity']))->values()->all();
    // An answer that names most of the level bands gets the bands' badges under it.
    $bands = fn (Faq $faq) => collect(Club::LEVELS)->filter(fn (string $name) => preg_match('/\b'.preg_quote($name, '/').'\b/', $faq->answer))->keys();
@endphp

<x-site :title="$search ? 'Search the FAQs: '.$search : page_text('faqs.title')" :description="page_text('faqs.intro')" :canonical="$url"
    :noindex="(bool) $search" page-type="FAQPage" :breadcrumbs="$crumbs" :schema="$schema" :faqs-in-page="true">
    <div class="site-wrap grid gap-8 pt-8 pb-10 sm:pb-16 lg:grid-cols-[280px_minmax(0,1fr)] lg:gap-12">
        <aside class="min-w-0">
            <div class="lg:sticky lg:top-24">
                <nav aria-label="Breadcrumb" class="flex flex-wrap gap-1.5 text-muted">
                    <a href="{{ route('learn') }}" class="site-link font-normal">Learn</a><span aria-hidden="true">›</span>
                    <span class="text-navy" aria-current="page">FAQs</span>
                </nav>
                @if ($sidebar->isNotEmpty())
                    {{-- A list on wide screens, a row of chips on phones. --}}
                    <nav aria-label="FAQ topics" class="mt-4 flex flex-wrap gap-2 lg:flex-col lg:gap-0 lg:overflow-hidden lg:rounded-2xl lg:bg-white lg:shadow-[0_2px_8px_rgb(15_27_45/0.08)]">
                        @foreach ($sidebar as $key)
                            <a href="{{ $search ? $url : '' }}#topic-{{ $key }}"
                                class="site-chip lg:min-h-14 lg:rounded-none lg:border-x-0 lg:border-t-0 lg:border-b lg:border-line lg:last:border-b-0 lg:bg-transparent lg:px-6 lg:font-bold lg:text-navy lg:hover:bg-court-soft">{{ Faq::topicName($key) }}</a>
                        @endforeach
                    </nav>
                @endif
            </div>
        </aside>

        <div class="min-w-0">
            <header>
                {{-- Only staff who can change the questions see this. --}}
                @can('faqs.view')
                    <a href="{{ route('admin.faqs') }}" class="mb-3 inline-flex items-center gap-1.5 rounded-full bg-white px-3 py-1 text-sm font-bold text-court shadow-[0_1px_3px_rgb(15_27_45/0.12)] hover:underline">
                        <x-icon name="pencil" class="size-4" /> Edit this page
                    </a>
                @endcan
                <h1 class="font-display text-[30px] leading-[33px] font-bold sm:text-5xl sm:leading-[52px]">{{ page_text('faqs.title') }}</h1>
                <p class="mt-3 text-base leading-[25px] text-muted sm:text-lg sm:leading-7">{{ page_text('faqs.intro') }}</p>
            </header>

            <form method="GET" action="{{ $url }}" role="search" aria-label="Search the FAQs" class="mt-6 flex flex-wrap gap-3">
                <label for="faq-search" class="sr-only">{{ page_text('faqs.search') }}</label>
                <input id="faq-search" type="search" name="q" value="{{ $search }}" maxlength="80" placeholder="{{ page_text('faqs.search') }}" class="site-field min-h-14 min-w-0 flex-[1_1_260px]">
                <button class="site-btn-primary min-h-14 px-8 text-base sm:text-lg">Search</button>
            </form>
            @if ($search)
                <p class="mt-3 text-muted">
                    {{ $groups->flatten()->count() }} {{ str('answer')->plural($groups->flatten()->count()) }} for “{{ $search }}”.
                    <a href="{{ $url }}" class="site-link">Show all questions</a>
                </p>
            @endif

            @forelse ($groups as $key => $faqs)
                <section id="topic-{{ $key }}" class="mt-8 scroll-mt-24 sm:mt-10" aria-labelledby="topic-{{ $key }}-h">
                    <h2 id="topic-{{ $key }}-h" class="site-h2">{{ Faq::topicName($key) }}</h2>
                    <div class="mt-4 space-y-3">
                        @foreach ($faqs as $faq)
                            <details class="site-card group p-0" @if ($search || $loop->first) open @endif>
                                <summary class="flex min-h-16 cursor-pointer list-none items-center justify-between gap-4 px-6 py-4 text-base leading-[21px] font-bold sm:text-lg sm:leading-6">
                                    {{ $faq->question }}
                                    <x-icon name="chevron-down" class="size-5 shrink-0 text-court transition-transform group-open:rotate-180" />
                                </summary>
                                <div class="space-y-3 px-6 pb-6 leading-7">
                                    @foreach (preg_split('/\R{2,}/', trim($faq->answer)) as $paragraph)
                                        <p>{!! nl2br(e($paragraph)) !!}</p>
                                    @endforeach
                                    @if (($levels = $bands($faq))->count() >= 3)
                                        <div class="flex flex-wrap gap-2">@foreach ($levels as $level)<x-site.level :level="$level" />@endforeach</div>
                                    @endif
                                    @if ($faq->link_url)
                                        <p><a href="{{ $faq->link_url }}" class="site-link">{{ $faq->link_label ?: 'Read the full guide' }} <span aria-hidden="true">›</span></a></p>
                                    @endif
                                </div>
                            </details>
                        @endforeach
                    </div>
                </section>
            @empty
                <p class="site-card mt-10 px-6 py-10 text-center text-base text-muted sm:text-lg">{{ page_text('faqs.empty') }}</p>
            @endforelse

            <section class="mt-8 sm:mt-12 flex flex-wrap items-center justify-between gap-6 rounded-[20px] bg-court-soft p-6 sm:p-8" aria-labelledby="help-h">
                <div class="min-w-0 flex-[1_1_320px]">
                    <h2 id="help-h" class="site-h2">{{ page_text('faqs.help_title') }}</h2>
                    <p class="mt-1 text-base sm:text-lg">{{ page_text('faqs.help_text') }}</p>
                </div>
                <a href="{{ route('contact') }}" class="site-btn-ball min-h-14 px-8 text-base sm:text-lg">{{ page_text('faqs.help_button') }}</a>
            </section>
        </div>
    </div>
</x-site>
