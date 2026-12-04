@php
    $address = $page['path'] === null ? null : ($page['path'] === '/' ? '/' : '/'.$page['path']);
    $canEdit = auth()->user()->can('pages.update');
@endphp

<x-admin.layout :title="$page['name'].' · Pages'" :breadcrumb="['Pages', $page['name']]">
    <x-admin.page-header :title="$page['name']" :subtitle="$page['note'] ?? 'Change any heading or text below. Clear a box to go back to the built-in wording.'">
        <a href="{{ route('admin.pages') }}" class="btn-outline"><x-icon name="chevron-left" class="size-4" /> All pages</a>
        @if ($address)
            <a href="{{ url($page['path']) }}" target="_blank" data-reload class="btn-outline"><x-icon name="external-link" class="size-4" /> View page</a>
        @endif
    </x-admin.page-header>

    <div class="mt-4 grid grid-cols-1 gap-3 xl:grid-cols-[minmax(0,1fr)_20rem]">
        <form method="POST" action="{{ route('admin.pages.update', $key) }}" class="card min-w-0 p-4">
            @csrf
            @method('PUT')

            <fieldset @disabled(! $canEdit) class="space-y-4">
                <legend class="sr-only">Text on {{ $page['name'] }}</legend>
                @foreach ($page['fields'] as $field => [$label, $builtIn])
                    @php
                        $type = $page['fields'][$field][2] ?? 'text';
                        $row = $saved[$field] ?? null;
                        $name = "texts[{$field}]";
                        $error = $errors->first("texts.{$field}");
                    @endphp
                    <div x-data="{ value: @js(old("texts.{$field}", $row?->value ?? $builtIn)), builtIn: @js($builtIn) }">
                        <label for="text-{{ $field }}" class="mb-1 flex flex-wrap items-baseline justify-between gap-2 text-sm font-bold">
                            <span>{{ $label }}</span>
                            <span x-show="value.trim() !== builtIn" x-cloak class="flex items-center gap-2 text-xs font-normal">
                                <span class="badge-review">Changed</span>
                                @if ($canEdit)
                                    <button type="button" @click="value = builtIn" class="font-bold text-court hover:underline">Use built-in text</button>
                                @endif
                            </span>
                        </label>
                        @if ($type === 'textarea')
                            <textarea id="text-{{ $field }}" name="{{ $name }}" x-model="value" rows="3" maxlength="1000" @class(['field h-auto w-full py-2 leading-5', 'border-[#b42318]' => $error])></textarea>
                        @else
                            <input id="text-{{ $field }}" name="{{ $name }}" type="text" x-model="value" maxlength="160" @class(['field w-full', 'border-[#b42318]' => $error])>
                        @endif
                        @if ($error)
                            <p class="mt-1 text-xs text-[#b42318]">{{ $error }}</p>
                        @elseif ($row)
                            <p class="mt-1 text-xs text-muted">Changed {{ $row->updated_at->diffForHumans() }}{{ $row->editor ? ' by '.$row->editor->name : '' }}.</p>
                        @endif
                    </div>
                @endforeach
            </fieldset>

            @if ($canEdit)
                <div class="mt-5 flex flex-wrap gap-2 border-t border-line pt-4">
                    <button class="btn-gold">Save changes</button>
                    <a href="{{ route('admin.pages') }}" class="btn-outline">Cancel</a>
                </div>
            @else
                <p class="mt-4 text-muted">You can look, but changing page text needs the “Change the text on site pages” permission.</p>
            @endif
        </form>

        <div class="space-y-3">
            @if ($address)
                <section class="card p-4">
                    <div class="flex items-center justify-between gap-2">
                        <h2 class="font-display text-lg leading-6 font-bold">FAQs on this page</h2>
                        <span class="text-xs text-muted">{{ $faqs->count() }}</span>
                    </div>
                    @if ($faqs->isEmpty())
                        <p class="mt-2 text-muted">None yet.</p>
                    @else
                        <ol class="mt-2 list-decimal space-y-1 pl-5">
                            @foreach ($faqs as $faq)
                                <li @class(['text-muted' => ! $faq->published])>{{ $faq->question }}@unless ($faq->published) <span class="badge-muted ml-1">Hidden</span>@endunless</li>
                            @endforeach
                        </ol>
                    @endif
                    @can('faqs.view')
                        <a href="{{ route('admin.faqs', ['on' => $page['path']]) }}" class="btn-outline mt-3 w-full">Manage FAQs for this page</a>
                    @endcan
                </section>

                <section class="card p-4">
                    <h2 class="font-display text-lg leading-6 font-bold">In search results</h2>
                    @if ($seo)
                        <p class="mt-2 font-medium text-[#1a0dab]">{{ $seo->title ?: 'Page’s own title' }}</p>
                        <p class="text-muted">{{ $seo->description ?: 'Page’s own description' }}</p>
                    @else
                        <p class="mt-2 text-muted">Uses the title and description the page writes itself.</p>
                    @endif
                    @can('settings.view')
                        <a href="{{ route('admin.seo') }}" class="btn-outline mt-3 w-full">Change in SEO</a>
                    @endcan
                </section>
            @endif
        </div>
    </div>
</x-admin.layout>
