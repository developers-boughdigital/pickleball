@php
    $user = auth()->user();
    $filtered = $search !== '' || $on !== '';
    $where = fn (string $address) => $suggestions[$address] ?? ($address === '/' ? 'Home' : '/'.$address);
@endphp

<x-admin.layout title="FAQs" :breadcrumb="['Content', 'FAQs']">
    <x-admin.page-header title="FAQs" subtitle="Questions and answers shown at the foot of the pages you choose. Google can show them in search results too." />

    @can('pages.view')
        @include('admin.faqs.page-panel')
    @endcan

    <div class="mt-3 grid grid-cols-1 gap-3 xl:grid-cols-[minmax(0,1fr)_24rem]">
        <section class="card min-w-0 overflow-hidden">
            <form method="GET" action="{{ route('admin.faqs') }}" class="flex flex-wrap gap-2 p-4 pb-3">
                <label for="faq-search" class="sr-only">Search FAQs</label>
                <input id="faq-search" type="search" name="q" value="{{ $search }}" placeholder="Search questions and answers" class="field min-w-0 flex-[1_1_220px]">
                <label for="faq-on" class="sr-only">Shown on</label>
                <input id="faq-on" name="on" value="{{ $on }}" list="faq-pages" placeholder="Shown on a page, like play/vic" class="field min-w-0 flex-[1_1_180px] font-mono text-xs">
                <datalist id="faq-pages">
                    @foreach ($suggestions as $address => $name) <option value="{{ $address }}">{{ $name }}</option> @endforeach
                </datalist>
                <button class="btn-outline">Filter</button>
                @if ($filtered) <a href="{{ route('admin.faqs') }}" class="btn-quiet">Clear</a> @endif
            </form>

            <p class="border-t border-line px-4 py-2 text-xs text-muted">
                {{ $filtered ? $faqs->count().' of '.$total : $total }} {{ str('FAQ')->plural($total) }}{{ $on !== '' ? ' shown on '.($on === '/' ? 'the home page' : '/'.ltrim($on, '/')) : '' }}.
                The order here is the order on the page.
            </p>

            <ul class="divide-y divide-line border-t border-line">
                @forelse ($faqs as $faq)
                    @php($bag = $errors->getBag("faq{$faq->id}"))
                    <li x-data="{ editing: @js($bag->any()) }" class="p-4">
                        <div x-show="! editing" class="flex items-start gap-3">
                            @can('faqs.update')
                                @unless ($filtered)
                                    <div class="flex shrink-0 flex-col pt-0.5">
                                        @foreach (['up', 'down'] as $direction)
                                            <form method="POST" action="{{ route('admin.faqs.move', $faq) }}">
                                                @csrf
                                                <input type="hidden" name="direction" value="{{ $direction }}">
                                                <button @disabled($direction === 'up' ? $loop->parent->first : $loop->parent->last) class="grid h-4 w-6 place-items-center rounded text-muted hover:bg-surface hover:text-navy disabled:opacity-25" title="Move {{ $direction }}">
                                                    <span @class(['grid', 'rotate-180' => $direction === 'up'])><x-icon name="chevron-down" class="size-4" /></span>
                                                    <span class="sr-only">Move {{ $direction }}</span>
                                                </button>
                                            </form>
                                        @endforeach
                                    </div>
                                @endunless
                            @endcan

                            <div class="min-w-0 flex-1 space-y-1">
                                <p class="flex flex-wrap items-center gap-2">
                                    <span @class(['font-bold', 'text-muted' => ! $faq->published])>{{ $faq->question }}</span>
                                    @unless ($faq->published) <span class="badge-pending">Hidden</span> @endunless
                                    @if ($faq->isAutoFilled()) <span class="badge-muted" title="Words in {braces} are filled in by each page from the directory">Auto-filled</span> @endif
                                    @if (isset(\App\Models\Faq::TOPICS[$faq->topic])) <span class="badge-success" title="Listed on the FAQs page under this topic">FAQs page: {{ \App\Models\Faq::topicName($faq->topic) }}</span> @endif
                                </p>
                                <p class="line-clamp-2 text-muted">{{ $faq->answer }}</p>
                                <p class="flex flex-wrap gap-1.5 pt-0.5">
                                    @foreach ($faq->pages as $address)
                                        <span class="badge-muted" title="{{ $address }}">{{ $where($address) }}</span>
                                    @endforeach
                                </p>
                            </div>

                            <div class="flex shrink-0 gap-1.5">
                                @can('faqs.update')
                                    <button type="button" @click="editing = true" class="icon-btn-edit" title="Edit">
                                        <x-icon name="pencil" class="size-4" /><span class="sr-only">Edit</span>
                                    </button>
                                @endcan
                                @can('faqs.delete')
                                    <form method="POST" action="{{ route('admin.faqs.destroy', $faq) }}" @submit="confirm('Delete this FAQ? It comes off every page it\'s on.') || $event.preventDefault()">
                                        @csrf
                                        @method('DELETE')
                                        <button class="icon-btn-delete" title="Delete"><x-icon name="trash" class="size-4" /><span class="sr-only">Delete</span></button>
                                    </form>
                                @endcan
                            </div>
                        </div>

                        @can('faqs.update')
                            <form x-show="editing" x-cloak method="POST" action="{{ route('admin.faqs.update', $faq) }}" class="space-y-3">
                                @csrf
                                @method('PUT')
                                @include('admin.faqs.fields', ['faq' => $faq])
                                <div class="flex gap-2">
                                    <button class="btn-gold">Save</button>
                                    <button type="button" @click="editing = false" class="btn-outline">Cancel</button>
                                </div>
                            </form>
                        @endcan
                    </li>
                @empty
                    <li class="px-4 py-8 text-center text-muted">{{ $filtered ? 'No FAQs match.' : 'No FAQs yet. Add the first one on the right.' }}</li>
                @endforelse
            </ul>
        </section>

        <div class="space-y-3">
            @can('faqs.create')
                <section class="card p-4">
                    <h2 class="font-display text-lg leading-6 font-bold">Add an FAQ</h2>
                    <form method="POST" action="{{ route('admin.faqs.store') }}" class="mt-3 space-y-3">
                        @csrf
                        @include('admin.faqs.fields', ['faq' => null])
                        <button class="btn-gold w-full"><x-icon name="plus" class="size-4" /> Add FAQ</button>
                    </form>
                </section>
            @endcan

            <section class="card p-4 text-sm">
                <h2 class="font-display text-lg leading-6 font-bold">How FAQs show</h2>
                <ul class="mt-2 list-disc space-y-1.5 pl-4 text-muted">
                    <li>They appear under “Common questions” at the foot of each page they’re on, first one open.</li>
                    <li>Give one a topic to list it on the FAQs page (/learn/faqs) under that topic as well. Its own text and the topic names are in the FAQs page panel above.</li>
                    <li>On Find play pages they show under “Questions about pickleball in …”.</li>
                    <li>Words in {braces}, like {place} or {venues}, are filled in by each Find play page from the directory, so one FAQ reads right on every state, city and suburb page. The add form lists them.</li>
                    <li>A question is left out on a page that has no data for one of its {braces}. Put a part in [square brackets] to drop just that part instead.</li>
                    <li>Article pages have their own questions too; yours show after them as “More questions”.</li>
                    <li>Each page tells Google about its questions, so keep answers short and true for every page you pick.</li>
                </ul>
            </section>
        </div>
    </div>
</x-admin.layout>
