{{--
    Content > FAQs, in two tabs:
    - FAQs page: /{section}/faqs as it reads, section by section, with the page's own text beside it.
    - Other pages: the questions at the bottom of other pages, one group per set of pages.
    The tab follows the address's #, so saving brings you back to the same place.
--}}
@php
    use App\Models\Faq;

    $where = fn (string $address) => $suggestions[$address] ?? ($address === '/' ? 'Home' : '/'.$address);
    $groupName = fn (string $lines) => $lines === "play\nplay/*" ? 'Find play pages (all of them)' : collect(explode("\n", $lines))->map($where)->implode(' · ');
    $canAdd = auth()->user()->can('faqs.create');
    $canRename = auth()->user()->can('pages.update');
    $sent = (string) old('form');
@endphp

<x-admin.layout title="FAQs" :breadcrumb="['Content', 'FAQs']">
    <x-admin.page-header title="FAQs" subtitle="The questions on the FAQs page, and the “Common questions” at the bottom of other pages.">
        <a href="{{ route('learn.faqs') }}" target="_blank" data-reload class="btn-outline"><x-icon name="external-link" class="size-4" /> View FAQs page</a>
    </x-admin.page-header>

    <div x-data="{
        tab: 'faq-page',
        init() {
            const target = location.hash.slice(1);
            if (target === 'other-pages' || document.getElementById(target)?.closest('[data-tab=pages]')) this.tab = 'pages';
        },
        show(tab) {
            this.tab = tab;
            history.replaceState(null, '', tab === 'pages' ? '#other-pages' : location.pathname + location.search);
        },
    }" class="mt-4 space-y-3">
        {{-- Tabs, and a search through every question. --}}
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div role="tablist" class="inline-flex rounded-xl bg-white p-1 ring-1 ring-line">
                <button type="button" role="tab" :aria-selected="tab === 'faq-page'" @click="show('faq-page')"
                    class="rounded-lg px-4 py-2 text-sm font-bold" :class="tab === 'faq-page' ? 'bg-navy text-white' : 'text-navy hover:bg-surface'">
                    FAQs page <span class="ml-1 opacity-70">{{ $onFaqPage }}</span>
                </button>
                <button type="button" role="tab" :aria-selected="tab === 'pages'" @click="show('pages')"
                    class="rounded-lg px-4 py-2 text-sm font-bold" :class="tab === 'pages' ? 'bg-navy text-white' : 'text-navy hover:bg-surface'">
                    Other pages <span class="ml-1 opacity-70">{{ $onOtherPages }}</span>
                </button>
            </div>
            <form method="GET" action="{{ route('admin.faqs') }}" role="search" class="flex min-w-0 flex-[0_1_420px] gap-2">
                <label for="faq-search" class="sr-only">Search the questions</label>
                <input id="faq-search" type="search" name="q" value="{{ $search }}" placeholder="Search every question and answer" class="field min-w-0 flex-1">
                <button class="btn-outline"><x-icon name="search" class="size-4" /><span class="sr-only">Search</span></button>
            </form>
        </div>

        @if ($results !== null)
            <section id="search" class="card overflow-hidden" aria-labelledby="search-h">
                <div class="flex flex-wrap items-center justify-between gap-2 px-4 py-3">
                    <h2 id="search-h" class="font-bold">{{ $results->count() }} {{ str('question')->plural($results->count()) }} with “{{ $search }}”</h2>
                    <a href="{{ route('admin.faqs') }}" class="btn-quiet">Clear search</a>
                </div>
                <ul class="divide-y divide-line border-t border-line">
                    @forelse ($results as $faq)
                        @include('admin.faqs.item', ['context' => 'search', 'scope' => null, 'first' => true, 'last' => true, 'anchor' => 'search'])
                    @empty
                        <li class="px-4 py-6 text-center text-muted">No question or answer has those words.</li>
                    @endforelse
                </ul>
            </section>
        @endif

        {{-- 1. The FAQs page --}}
        <div data-tab="faq-page" x-show="tab === 'faq-page'" class="grid grid-cols-1 items-start gap-3 xl:grid-cols-[minmax(0,1fr)_22rem]">
            <div class="min-w-0 space-y-3">
                <p class="text-sm text-muted">
                    This is <a href="{{ route('learn.faqs') }}" target="_blank" class="font-bold text-court hover:underline">/{{ \App\Support\Articles\Studio::section() }}/faqs</a>, section by section, in the order it shows.
                    A section with no questions doesn’t show on the site.
                </p>

                @foreach ($sections as $key => $faqs)
                    @php
                        $anchor = "section-{$key}";
                        $textKey = $key === 'more' ? 'more_title' : "topic_{$key}";
                        $addPrefix = "add-{$anchor}-";
                    @endphp
                    <section id="{{ $anchor }}" class="card scroll-mt-24 overflow-hidden" aria-labelledby="{{ $anchor }}-h">
                        <div x-data="{ renaming: @js($errors->has("texts.{$textKey}")) }" class="flex flex-wrap items-center gap-2 border-b border-line px-4 py-3">
                            <div x-show="! renaming" class="flex min-w-0 flex-1 items-center gap-2">
                                <h2 id="{{ $anchor }}-h" class="font-display text-lg leading-6 font-bold">{{ Faq::topicName($key === 'more' ? null : $key) }}</h2>
                                <span class="badge-muted">{{ $faqs->count() }}</span>
                                @if ($canRename)
                                    <button type="button" @click="renaming = true; $nextTick(() => $refs.name.select())" class="ml-1 text-xs font-bold text-court hover:underline">Rename</button>
                                @endif
                            </div>
                            @if ($canRename)
                                <form x-show="renaming" x-cloak method="POST" action="{{ route('admin.pages.update', 'faqs') }}" class="flex min-w-0 flex-1 flex-wrap items-center gap-2">
                                    @csrf
                                    @method('PUT')
                                    <label for="{{ $anchor }}-name" class="sr-only">Section name</label>
                                    <input id="{{ $anchor }}-name" x-ref="name" name="texts[{{ $textKey }}]" value="{{ old("texts.{$textKey}", page_text("faqs.{$textKey}")) }}" maxlength="160" required class="field min-w-0 flex-[1_1_220px]">
                                    <button class="btn-gold">Save</button>
                                    <button type="button" @click="renaming = false" class="btn-outline">Cancel</button>
                                    @error("texts.{$textKey}") <p class="w-full text-xs font-bold text-[#b42318]">{{ $message }}</p> @enderror
                                </form>
                            @endif
                        </div>

                        <ul class="divide-y divide-line">
                            @forelse ($faqs as $faq)
                                @include('admin.faqs.item', ['context' => 'section', 'scope' => "section:{$key}", 'first' => $loop->first, 'last' => $loop->last])
                            @empty
                                <li class="px-4 py-4 text-sm text-muted">No questions yet.</li>
                            @endforelse
                        </ul>

                        @if ($canAdd)
                            <div x-data="{ adding: @js($sent === $addPrefix) }" class="border-t border-line bg-surface/40 px-4 py-3">
                                <button type="button" x-show="! adding" @click="adding = true" class="inline-flex items-center gap-1.5 text-sm font-bold text-court hover:underline">
                                    <x-icon name="plus" class="size-4" /> Add a question to {{ Faq::topicName($key === 'more' ? null : $key) }}
                                </button>
                                <form x-show="adding" x-cloak method="POST" action="{{ route('admin.faqs.store') }}" class="space-y-3">
                                    @csrf
                                    @include('admin.faqs.form', ['faq' => null, 'prefix' => $addPrefix, 'mode' => 'section', 'presetTopic' => $key, 'presetPages' => ''])
                                    <div class="flex gap-2">
                                        <button class="btn-gold"><x-icon name="plus" class="size-4" /> Add question</button>
                                        <button type="button" @click="adding = false" class="btn-outline">Cancel</button>
                                    </div>
                                </form>
                            </div>
                        @endif
                    </section>
                @endforeach
            </div>

            {{-- The words around the questions. --}}
            @can('pages.view')
                <aside class="card p-4 xl:sticky xl:top-4" aria-labelledby="page-text-h">
                    <h2 id="page-text-h" class="font-display text-lg leading-6 font-bold">Page text</h2>
                    <p class="mt-1 text-sm text-muted">The heading above the questions and the “Still stuck?” panel below them. Clear a box to go back to the built-in wording.</p>
                    <form method="POST" action="{{ route('admin.pages.update', 'faqs') }}" class="mt-3">
                        @csrf
                        @method('PUT')
                        <fieldset @disabled(! $canRename) class="space-y-4">
                            <legend class="sr-only">Text on the FAQs page</legend>
                            @include('admin.pages.text-fields', ['fields' => $pageText['fields'], 'saved' => $pageText['saved'], 'canEdit' => $canRename])
                        </fieldset>
                        @if ($canRename)
                            <button class="btn-gold mt-4 w-full justify-center">Save page text</button>
                        @endif
                    </form>
                </aside>
            @endcan
        </div>

        {{-- 2. Other pages --}}
        <div id="other-pages" data-tab="pages" x-show="tab === 'pages'" x-cloak class="max-w-5xl space-y-3">
            <p class="text-sm text-muted">
                Each page shows these in a “Common questions” box at the bottom, first one open. Google can show them in search results too, so keep answers short and true for every page you pick.
            </p>

            @foreach ($groups as $lines => $faqs)
                @php
                    $anchor = 'pages-'.substr(md5($lines), 0, 8);
                    $addPrefix = "add-{$anchor}-";
                    $addresses = explode("\n", $lines);
                @endphp
                <section id="{{ $anchor }}" class="card scroll-mt-24 overflow-hidden" aria-labelledby="{{ $anchor }}-h">
                    <div class="flex flex-wrap items-center gap-2 border-b border-line px-4 py-3">
                        <h2 id="{{ $anchor }}-h" class="font-display text-lg leading-6 font-bold">{{ $groupName($lines) }}</h2>
                        <span class="badge-muted">{{ $faqs->count() }}</span>
                        <span class="font-mono text-xs text-muted">{{ collect($addresses)->map(fn ($address) => $address === '/' ? '/' : '/'.$address)->implode(', ') }}</span>
                        @if (count($addresses) === 1 && ! str_contains($lines, '*'))
                            <a href="{{ url($lines) }}" target="_blank" class="ml-auto text-xs font-bold text-court hover:underline">View page</a>
                        @endif
                    </div>
                    <ul class="divide-y divide-line">
                        @foreach ($faqs as $faq)
                            @include('admin.faqs.item', ['context' => 'pages', 'scope' => "pages:{$lines}", 'first' => $loop->first, 'last' => $loop->last])
                        @endforeach
                    </ul>
                    @if ($canAdd)
                        <div x-data="{ adding: @js($sent === $addPrefix) }" class="border-t border-line bg-surface/40 px-4 py-3">
                            <button type="button" x-show="! adding" @click="adding = true" class="inline-flex items-center gap-1.5 text-sm font-bold text-court hover:underline">
                                <x-icon name="plus" class="size-4" /> Add a question here
                            </button>
                            <form x-show="adding" x-cloak method="POST" action="{{ route('admin.faqs.store') }}" class="space-y-3">
                                @csrf
                                @include('admin.faqs.form', ['faq' => null, 'prefix' => $addPrefix, 'mode' => 'pages', 'presetTopic' => '', 'presetPages' => $lines])
                                <div class="flex gap-2">
                                    <button class="btn-gold"><x-icon name="plus" class="size-4" /> Add question</button>
                                    <button type="button" @click="adding = false" class="btn-outline">Cancel</button>
                                </div>
                            </form>
                        </div>
                    @endif
                </section>
            @endforeach

            @if ($canAdd)
                <section id="add-elsewhere" class="card scroll-mt-24 p-4" aria-labelledby="add-elsewhere-h">
                    <h2 id="add-elsewhere-h" class="font-display text-lg leading-6 font-bold">Add questions to another page</h2>
                    <p class="mt-1 text-sm text-muted">For a page that has none yet. Pick the page below.</p>
                    <form method="POST" action="{{ route('admin.faqs.store') }}" class="mt-3 space-y-3">
                        @csrf
                        @include('admin.faqs.form', ['faq' => null, 'prefix' => 'add-elsewhere-', 'anchor' => 'add-elsewhere', 'mode' => 'pages', 'presetTopic' => '', 'presetPages' => ''])
                        <button class="btn-gold"><x-icon name="plus" class="size-4" /> Add question</button>
                    </form>
                </section>
            @endif
        </div>
    </div>
</x-admin.layout>
