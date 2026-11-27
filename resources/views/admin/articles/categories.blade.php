{{-- Categories: the list in menu order (drag to reorder), and the edit panel for the one picked. --}}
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

    <div class="mt-4 grid gap-3 lg:grid-cols-[minmax(0,1fr)_24rem] lg:items-start">
        <form method="POST" action="{{ route('admin.articles.categories.order') }}" class="card overflow-hidden" x-data="categoryOrder">
            @csrf
            <div class="overflow-x-auto">
                <table class="w-full min-w-[560px] text-left text-sm">
                    <thead class="bg-slate-50 text-slate-500">
                        <tr>
                            <th class="w-16 px-4 py-2.5 font-medium">Order</th>
                            <th class="px-4 py-2.5 font-medium">Name</th>
                            <th class="px-4 py-2.5 font-medium">Articles</th>
                            <th class="px-4 py-2.5 font-medium">In menu</th>
                            <th class="px-4 py-2.5 text-right font-medium">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200 border-t border-slate-200">
                        @forelse ($categories as $category)
                            <tr data-id="{{ $category->id }}" data-depth="{{ $category->depth }}" @if ($canEdit) draggable="true" @dragstart="start($event)" @dragover="over($event)" @dragend="end()" @endif
                                @class(['transition', 'bg-brand-50' => $selected->is($category), 'hover:bg-slate-50/60' => ! $selected->is($category)])>
                                <td class="px-4 py-2">
                                    <input type="hidden" name="ids[]" value="{{ $category->id }}">
                                    @if ($canEdit)
                                        <span class="flex items-center gap-0.5 text-slate-400">
                                            <span class="cursor-grab select-none" aria-hidden="true" title="Drag to reorder">⋮⋮</span>
                                            <button type="button" class="grid size-6 place-items-center hover:text-ink-950" @click="step($el, -1)" aria-label="Move {{ $category->name }} up"><x-icon name="chevron-down" class="size-3.5 rotate-180" /></button>
                                            <button type="button" class="grid size-6 place-items-center hover:text-ink-950" @click="step($el, 1)" aria-label="Move {{ $category->name }} down"><x-icon name="chevron-down" class="size-3.5" /></button>
                                        </span>
                                    @endif
                                </td>
                                <td class="px-4 py-2" style="padding-left: {{ 1 + $category->depth * 1.75 }}rem">
                                    <a href="{{ route('admin.articles.categories', ['category' => $category->id]) }}" class="font-medium hover:underline">{{ $category->name }}</a>
                                    <p class="font-mono text-xs text-slate-500">{{ $category->path() }}</p>
                                </td>
                                <td class="px-4 py-2 tabular-nums">
                                    <a href="{{ route('admin.articles.index', ['category' => $category->id]) }}" class="hover:underline">{{ $category->articles_count }}</a>
                                </td>
                                <td class="px-4 py-2 text-slate-700">{{ $category->depth ? 'Under parent' : ($category->in_menu ? 'Yes' : 'No') }}</td>
                                <td class="px-4 py-2 text-right">
                                    <a href="{{ route('admin.articles.categories', ['category' => $category->id]) }}" class="btn-outline h-7 px-2.5 text-xs">Edit</a>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="px-4 py-10 text-center text-slate-500">No categories yet. Run the Article Categories seeder (Admin › Database) to add the 17 from the editorial calendar, or add your own.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($canEdit && $categories->isNotEmpty())
                <div x-show="changed" x-cloak class="flex items-center justify-between gap-2 border-t border-slate-200 bg-brand-50 px-4 py-2 text-sm">
                    <span>The order has changed.</span>
                    <span class="flex gap-2">
                        <a href="{{ route('admin.articles.categories') }}" class="btn-outline h-7 px-2.5 text-xs">Undo</a>
                        <button class="btn-gold h-7 px-2.5 text-xs" >Save the order</button>
                    </span>
                </div>
            @endif
        </form>

        {{-- Edit panel --}}
        <form method="POST" action="{{ $editing ? route('admin.articles.categories.update', $selected) : route('admin.articles.categories.store') }}" class="card space-y-3 p-4 lg:sticky lg:top-20"
            x-data="{ name: @js(old('name', $selected->name) ?? ''), metaTitle: @js(old('meta_title', $selected->meta_title) ?? ''), metaText: @js(old('meta_description', $selected->meta_description) ?? '') }">
            @csrf
            @if ($editing) @method('PUT') @endif
            <h2 class="text-sm font-semibold">{{ $editing ? 'Edit category' : 'New category' }}</h2>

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
                        <span class="font-mono text-slate-500">/{{ \App\Support\Articles\Studio::section() }}/{{ $selected->parent ? $selected->parent->slug.'/' : '' }}</span>
                        <input id="slug" name="slug" value="{{ old('slug', $selected->slug) }}" maxlength="100" @readonly($selected->slugLocked()) :placeholder="name.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '')"
                            class="field h-7 min-w-0 flex-1 font-mono text-xs read-only:bg-slate-50 read-only:text-slate-500">
                    </div>
                    <p class="mt-1 text-xs text-slate-500">Locked once the category has a published article.</p>
                    @error('slug') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="intro" class="mb-1 block text-sm font-medium">Intro text on the category page</label>
                    <textarea id="intro" name="intro" rows="3" maxlength="2000" class="field h-auto w-full py-2" placeholder="Plain-English guides to…">{{ old('intro', $selected->intro) }}</textarea>
                </div>

                <div>
                    <label for="description" class="mb-1 block text-sm font-medium">What belongs here <span class="font-normal text-slate-500">(for the team and {{ $ai }})</span></label>
                    <textarea id="description" name="description" rows="2" maxlength="255" class="field h-auto w-full py-2">{{ old('description', $selected->description) }}</textarea>
                </div>

                <div>
                    <x-admin.input name="meta_title" label="Meta title" x-model="metaTitle" maxlength="60" />
                    <p class="mt-0.5 text-right text-xs text-slate-400" x-text="metaTitle.length + ' of 60 characters'"></p>
                </div>
                <div>
                    <label for="meta_description" class="mb-1 block text-sm font-medium">Meta description</label>
                    <textarea id="meta_description" name="meta_description" rows="2" maxlength="155" x-model="metaText" class="field h-auto w-full py-2"></textarea>
                    <p class="mt-0.5 text-right text-xs text-slate-400" x-text="metaText.length + ' of 155 characters'"></p>
                </div>

                <label class="flex items-center gap-2 text-sm">
                    <input type="hidden" name="in_menu" value="0">
                    <input type="checkbox" name="in_menu" value="1" class="size-4 accent-brand-500" @checked(old('in_menu', $selected->in_menu ?? true))>
                    Show in the University menu
                </label>
            </fieldset>

            @if ($canEdit)
                <div class="flex items-center justify-between gap-2 border-t border-slate-100 pt-3">
                    <button class="btn-gold"><x-icon name="check" class="size-4" /> Save category</button>
                    @if ($editing)
                        <button form="delete-category" class="text-sm font-medium text-red-600 hover:text-red-800" @disabled($selected->articles_count)
                            @click="confirm(@js("Delete the category {$selected->name}?")) || $event.preventDefault()">Delete</button>
                    @endif
                </div>
                @if ($editing && $selected->articles_count)
                    <p class="text-xs text-slate-500">A category with articles can’t be deleted until they move to another one.</p>
                @endif
            @endif
        </form>
    </div>

    @if ($canEdit && $editing)
        <form id="delete-category" method="POST" action="{{ route('admin.articles.categories.destroy', $selected) }}">@csrf @method('DELETE')</form>
    @endif
</x-admin.layout>
