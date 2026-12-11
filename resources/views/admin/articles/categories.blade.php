@php
    $canEdit = auth()->user()->can('articles.update');
    $editing = $selected->exists;
@endphp

<x-admin.layout title="Article categories" :breadcrumb="['Articles', 'Categories']">
    <x-admin.page-header title="Categories" subtitle="Each category gets its own page on the site. Drag to change the order in the menu. Indented ones sit under a parent.">
        @if ($canEdit)
            <a href="{{ route('admin.articles.categories', ['new' => 1]) }}" class="btn-gold"><x-icon name="plus" class="size-4" /> New category</a>
        @endif
    </x-admin.page-header>

    @if ($canEdit)
        @include('admin.articles.partials.import', ['type' => 'categories', 'hint' => 'Columns: Category and What it covers, as on the Categories sheet of the editorial calendar. New categories go to the end of the menu; ones with the same name as an existing category are skipped.'])
    @endif

    <div class="mt-4 grid gap-3 lg:grid-cols-[minmax(0,1fr)_24rem] lg:items-start">
        <form method="POST" action="{{ route('admin.articles.categories.order') }}" class="card overflow-hidden" x-data="categoryOrder">
            @csrf
            <div class="overflow-x-auto">
                <table class="w-full min-w-[560px] text-left">
                    <thead class="border-b border-line text-muted">
                        <tr>
                            <th class="w-16 px-3 py-2 font-bold">Order</th>
                            <th class="px-3 py-2 font-bold">Name</th>
                            <th class="px-3 py-2 font-bold">Articles</th>
                            <th class="px-3 py-2 font-bold">In menu</th>
                            <th class="px-3 py-2 font-bold">Status</th>
                            <th class="px-3 py-2 text-right font-bold">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line border-t border-line">
                        @forelse ($categories as $category)
                            <tr data-id="{{ $category->id }}" data-depth="{{ $category->depth }}" @if ($canEdit) draggable="true" @dragstart="start($event)" @dragover="over($event)" @dragend="end()" @endif
                                @class(['transition', 'bg-brand-50' => $selected->is($category), 'hover:bg-surface' => ! $selected->is($category)])>
                                <td class="px-3 py-1.5">
                                    <input type="hidden" name="ids[]" value="{{ $category->id }}">
                                    @if ($canEdit)
                                        <span class="flex items-center gap-0.5 text-line-strong">
                                            <span class="cursor-grab select-none" aria-hidden="true" title="Drag to reorder">⋮⋮</span>
                                            <button type="button" class="grid size-6 place-items-center hover:text-ink-950" @click="step($el, -1)" aria-label="Move {{ $category->name }} up"><x-icon name="chevron-down" class="size-3.5 rotate-180" /></button>
                                            <button type="button" class="grid size-6 place-items-center hover:text-ink-950" @click="step($el, 1)" aria-label="Move {{ $category->name }} down"><x-icon name="chevron-down" class="size-3.5" /></button>
                                        </span>
                                    @endif
                                </td>
                                <td class="px-3 py-1.5" style="padding-left: {{ 1 + $category->depth * 1.75 }}rem">
                                    <a href="{{ route('admin.articles.categories', ['category' => $category->id]) }}" class="font-medium hover:underline">{{ $category->name }}</a>
                                    <p class="font-mono text-xs text-muted">{{ $category->path() }}</p>
                                </td>
                                <td class="px-3 py-1.5 tabular-nums">
                                    <a href="{{ route('admin.articles.index', ['category' => $category->id]) }}" class="hover:underline">{{ $category->articles_count }}</a>
                                </td>
                                <td class="px-3 py-1.5 text-navy">{{ $category->depth ? 'Under parent' : ($category->in_menu ? 'Yes' : 'No') }}</td>
                                <td class="px-3 py-1.5 whitespace-nowrap">
                                    {{-- The button belongs to a form after the table: forms can't sit inside the order form. --}}
                                    @if ($canEdit)
                                        <button form="toggle-category-{{ $category->id }}" @class(['h-7 px-2.5 text-xs', 'badge-success' => $category->active, 'badge-muted' => ! $category->active])
                                            title="{{ $category->active ? 'Click to disable' : 'Click to enable' }}">{{ $category->active ? 'Enabled' : 'Disabled' }}</button>
                                    @else
                                        <span class="{{ $category->active ? 'badge-success' : 'badge-muted' }}">{{ $category->active ? 'Enabled' : 'Disabled' }}</span>
                                    @endif
                                    @if ($category->active && $category->depth && ! $category->isOn())
                                        <p class="mt-0.5 text-xs text-muted">Hidden: its parent is off</p>
                                    @endif
                                </td>
                                <td class="px-3 py-1.5 text-right">
                                    <a href="{{ route('admin.articles.categories', ['category' => $category->id]) }}" class="btn-outline h-7 px-2.5 text-xs">Edit</a>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="px-3 py-6 text-center text-muted">No categories yet. Run the Article Categories seeder (Admin › Database) to add the 17 from the editorial calendar, or add your own.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($canEdit && $categories->isNotEmpty())
                <div x-show="changed" x-cloak class="flex items-center justify-between gap-2 border-t border-line bg-brand-50 px-3 py-1.5 text-sm">
                    <span>The order has changed.</span>
                    <span class="flex gap-2">
                        <a href="{{ route('admin.articles.categories') }}" class="btn-outline h-7 px-2.5 text-xs">Undo</a>
                        <button class="btn-gold h-7 px-2.5 text-xs" >Save the order</button>
                    </span>
                </div>
            @endif
        </form>
        @if ($canEdit)
            @foreach ($categories as $category)
                <form id="toggle-category-{{ $category->id }}" method="POST" action="{{ route('admin.articles.categories.toggle', $category) }}" class="hidden">@csrf</form>
            @endforeach
        @endif

        {{-- Edit panel --}}
        <form method="POST" action="{{ $editing ? route('admin.articles.categories.update', $selected) : route('admin.articles.categories.store') }}" class="card space-y-3 p-4 lg:sticky lg:top-20"
            x-data="{ name: @js(old('name', $selected->name) ?? ''), metaTitle: @js(old('meta_title', $selected->meta_title) ?? ''), metaText: @js(old('meta_description', $selected->meta_description) ?? '') }">
            @csrf
            @if ($editing) @method('PUT') @endif
            <h2 class="font-display text-lg leading-6 font-bold">{{ $editing ? 'Edit category' : 'New category' }}</h2>

            <fieldset @disabled(! $canEdit) class="space-y-3">
                <x-admin.input name="name" label="Name" x-model="name" required maxlength="80" />

                <div>
                    <label for="parent_id" class="mb-1 block text-sm font-medium">Parent</label>
                    <select id="parent_id" name="parent_id" class="field w-full">
                        <option value="">None (top level)</option>
                        @foreach ($parents->reject(fn ($parent) => $parent->is($selected)) as $parent)
                            <option value="{{ $parent->id }}" @selected((string) old('parent_id', $selected->parent_id) === (string) $parent->id)>{{ $parent->name }}</option>
                        @endforeach
                    </select>
                    @error('parent_id') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="slug" class="mb-1 block text-sm font-medium">URL</label>
                    <div class="flex items-center gap-1 text-xs">
                        <span class="font-mono text-muted">/{{ \App\Support\Articles\Studio::section() }}/{{ $selected->parent ? $selected->parent->slug.'/' : '' }}</span>
                        <input id="slug" name="slug" value="{{ old('slug', $selected->slug) }}" maxlength="100" @readonly($selected->slugLocked()) :placeholder="name.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '')"
                            class="field h-7 min-w-0 flex-1 font-mono text-xs read-only:bg-surface read-only:text-muted">
                    </div>
                    <p class="mt-1 text-xs text-muted">Locked once the category has a published article.</p>
                    @error('slug') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="intro" class="mb-1 block text-sm font-medium">Intro text on the category page</label>
                    <textarea id="intro" name="intro" rows="3" maxlength="2000" class="field h-auto w-full py-2" placeholder="Plain-English guides to…">{{ old('intro', $selected->intro) }}</textarea>
                </div>

                <div>
                    <label for="description" class="mb-1 block text-sm font-medium">What belongs here <span class="font-normal text-muted">(for the team and {{ $ai }})</span></label>
                    <textarea id="description" name="description" rows="2" maxlength="255" class="field h-auto w-full py-2">{{ old('description', $selected->description) }}</textarea>
                </div>

                <div>
                    <x-admin.input name="meta_title" label="Meta title" x-model="metaTitle" maxlength="60" />
                    <p class="mt-0.5 text-right text-xs text-line-strong" x-text="metaTitle.length + ' of 60 characters'"></p>
                </div>
                <div>
                    <label for="meta_description" class="mb-1 block text-sm font-medium">Meta description</label>
                    <textarea id="meta_description" name="meta_description" rows="2" maxlength="155" x-model="metaText" class="field h-auto w-full py-2"></textarea>
                    <p class="mt-0.5 text-right text-xs text-line-strong" x-text="metaText.length + ' of 155 characters'"></p>
                </div>

                <label class="flex items-center gap-2 text-sm">
                    <input type="hidden" name="in_menu" value="0">
                    <input type="checkbox" name="in_menu" value="1" class="size-4 accent-brand-500" @checked(old('in_menu', $selected->in_menu ?? true))>
                    Show in the University menu
                </label>

                <label class="flex items-start gap-2 text-sm">
                    <input type="hidden" name="active" value="0">
                    <input type="checkbox" name="active" value="1" class="mt-0.5 size-4 accent-brand-500" @checked(old('active', $selected->active ?? true))>
                    <span>Enabled
                        <span class="block text-xs text-muted">When off, the category’s page, menu entry and links are hidden from the site. Its articles stay live. Turning a top-level category off hides its sub-categories too.</span>
                    </span>
                </label>
            </fieldset>

            @if ($canEdit)
                <div class="flex items-center justify-between gap-2 border-t border-line pt-3">
                    <button class="btn-gold"><x-icon name="check" class="size-4" /> Save category</button>
                    @if ($editing)
                        <button form="delete-category" class="text-sm font-medium text-red-600 hover:text-red-800" @disabled($selected->articles_count)
                            @click="confirm(@js("Delete the category {$selected->name}?")) || $event.preventDefault()">Delete</button>
                    @endif
                </div>
                @if ($editing && $selected->articles_count)
                    <p class="text-xs text-muted">A category with articles can’t be deleted until they move to another one.</p>
                @endif
            @endif
        </form>
    </div>

    @if ($canEdit && $editing)
        <form id="delete-category" method="POST" action="{{ route('admin.articles.categories.destroy', $selected) }}">@csrf @method('DELETE')</form>
    @endif
</x-admin.layout>
