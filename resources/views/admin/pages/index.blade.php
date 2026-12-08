@php
    $canEdit = auth()->user()->can('pages.update');
    $status = function (?\App\Models\PageLayout $layout) {
        if (! $layout?->published_at) {
            return $layout?->draft_html !== null ? ['badge-review', 'Draft, not published'] : ['badge-muted', 'Built-in design'];
        }

        return $layout->hasUnpublishedChanges() ? ['badge-review', 'Published, with draft changes'] : ['badge-success', 'Custom layout'];
    };
@endphp

<x-admin.layout title="Pages" :breadcrumb="['Content', 'Pages']">
    <x-admin.page-header title="Pages" subtitle="Rebuild any page with drag and drop, make new pages, or just change the wording." />

    {{-- Layouts: the drag and drop builder --}}
    <section class="card mt-4 overflow-hidden" aria-labelledby="layouts-h">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-line p-4">
            <div>
                <h2 id="layouts-h" class="font-display text-lg leading-6 font-bold">Page layouts</h2>
                <p class="text-sm text-muted">Drag blocks, columns, text and pictures around a page. Live blocks (the session list, the map…) keep showing real data. Visitors see nothing until you publish.</p>
            </div>
            @if ($canEdit)
                <a href="#new-page" class="btn-gold" x-data @click.prevent="document.getElementById('new-page').open = true; document.getElementById('new-title').focus()"><x-icon name="plus" class="size-4" /> New page</a>
            @endif
        </div>

        <ul class="divide-y divide-line">
            @foreach ($buildable as ['key' => $key, 'name' => $name, 'note' => $note, 'layout' => $layout])
                @php([$badge, $label] = $status($layout))
                <li class="flex flex-wrap items-center gap-x-4 gap-y-2 p-4">
                    <div class="min-w-0 flex-1">
                        <p class="flex flex-wrap items-center gap-2">
                            <b>{{ $name }}</b>
                            <span class="{{ $badge }}">{{ $label }}</span>
                            @if ($layout?->isNewPage()) <span class="badge-gold">New page</span> @endif
                        </p>
                        <p class="text-sm text-muted">
                            {{ $note }}
                            @if ($layout?->updated_at) · changed {{ $layout->updated_at->diffForHumans() }}{{ $layout->editor ? ' by '.$layout->editor->name : '' }} @endif
                        </p>
                    </div>
                    <a href="{{ route('admin.pages.build', $key) }}" class="btn-outline" data-reload><x-icon name="pencil" class="size-4" /> {{ $canEdit ? 'Open builder' : 'View in builder' }}</a>
                </li>
            @endforeach
        </ul>

        @if ($canEdit)
            <details id="new-page" class="border-t border-line p-4" @if ($errors->hasAny(['title', 'path', 'description'])) open @endif>
                <summary class="cursor-pointer font-bold">Make a new page</summary>
                <form method="POST" action="{{ route('admin.pages.store') }}" class="mt-3 grid gap-3 sm:grid-cols-2" data-reload>
                    @csrf
                    <div>
                        <label for="new-title" class="mb-1 block text-sm font-bold">Page title</label>
                        <input id="new-title" name="title" value="{{ old('title') }}" maxlength="160" required placeholder="About us" @class(['field w-full', 'border-[#b42318]' => $errors->has('title')])>
                        @error('title') <p class="mt-1 text-xs font-bold text-[#b42318]">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="new-path" class="mb-1 block text-sm font-bold">Address</label>
                        <div class="flex items-center gap-1">
                            <span class="font-mono text-sm text-muted">{{ preg_replace('~^https?://~', '', url('/')) }}/</span>
                            <input id="new-path" name="path" value="{{ old('path') }}" maxlength="60" required placeholder="about-us" @class(['field w-full font-mono', 'border-[#b42318]' => $errors->has('path')])>
                        </div>
                        @error('path') <p class="mt-1 text-xs font-bold text-[#b42318]">{{ $message }}</p> @enderror
                    </div>
                    <div class="sm:col-span-2">
                        <label for="new-description" class="mb-1 block text-sm font-bold">Description for search results <span class="font-normal text-muted">(optional)</span></label>
                        <input id="new-description" name="description" value="{{ old('description') }}" maxlength="300" class="field w-full">
                    </div>
                    <div class="sm:col-span-2">
                        <button class="btn-gold">Make the page and open the builder</button>
                    </div>
                </form>
            </details>
        @endif
    </section>

    {{-- Wording: the built-in text on each page --}}
    <h2 class="mt-6 font-display text-lg leading-6 font-bold">Wording</h2>
    <p class="text-sm text-muted">Change headings and text without touching the layout. Live blocks in a custom layout use this wording too.</p>
    <div class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3">
        @foreach ($pages as $key => $page)
            @php($changed = $changes[$key] ?? null)
            <a href="{{ route('admin.pages.edit', $key) }}" class="card group flex flex-col gap-2 p-4 text-navy no-underline transition hover:ring-2 hover:ring-court">
                <div class="flex items-start justify-between gap-3">
                    <h3 class="font-display text-lg leading-6 font-bold group-hover:text-court">{{ $page['name'] }}</h3>
                    @if ($changed)
                        <span class="badge-review shrink-0">{{ $changed->total }} changed</span>
                    @else
                        <span class="badge-muted shrink-0">Built-in text</span>
                    @endif
                </div>
                <p class="font-mono text-xs text-muted">{{ $page['path'] === null ? 'Several pages' : ($page['path'] === '/' ? '/' : '/'.$page['path']) }}</p>
                @isset($page['note']) <p class="text-muted">{{ $page['note'] }}</p> @endisset
                <p class="mt-auto pt-1 text-xs text-muted">
                    {{ count($page['fields']) }} {{ str('field')->plural(count($page['fields'])) }}
                    @if ($changed) · last changed {{ \Illuminate\Support\Carbon::parse($changed->last_changed)->diffForHumans() }} @endif
                </p>
            </a>
        @endforeach
    </div>

    <section class="card mt-3 p-4 text-sm">
        <h2 class="font-display text-lg leading-6 font-bold">Where the rest is edited</h2>
        <ul class="mt-2 list-disc space-y-1 pl-4 text-muted">
            <li>Links in the header and footer: <a href="{{ route('admin.menus') }}" class="font-bold text-court">Content › Menus</a>.</li>
            <li>Questions and answers at the foot of a page: <a href="{{ route('admin.faqs') }}" class="font-bold text-court">Content › FAQs</a>.</li>
            <li>Search titles and descriptions: <a href="{{ route('admin.seo') }}" class="font-bold text-court">SEO</a>.</li>
            <li>The listings and articles inside the live blocks come from the directory and the article studio.</li>
        </ul>
    </section>
</x-admin.layout>
