{{-- Tags: the groups on the left, the group's tags as a tree in the middle, the picked tag's settings on the right. --}}
@php
    use App\Models\ArticleTag;

    $canEdit = auth()->user()->can('articles.update');
    $editing = $selected->exists;
    $types = ArticleTag::GROUPS[$group][2];
    $branch = $editing ? $selected->branchIds() : [];
    $link = $editing ? $selected->directoryUrl() : null;
    $listingName = $editing && $selected->listing ? $selected->listing->name : '';
@endphp

<x-admin.layout title="Article tags" :breadcrumb="['Articles', 'Tags']">
    <x-admin.page-header title="Tags" subtitle="Tags don’t get their own pages. They pull articles onto other pages, for example suburb, venue and paddle pages. Tags can sit inside other tags.">
        @if ($canEdit)
            <button type="button" class="btn-outline" @click="document.getElementById('merge-dialog').showModal()">Merge tags</button>
            <a href="{{ route('admin.articles.tags', ['group' => $group, 'new' => 1]) }}" class="btn-gold"><x-icon name="plus" class="size-4" /> New tag</a>
        @endif
    </x-admin.page-header>

    <div class="mt-4 grid gap-3 lg:grid-cols-[13rem_minmax(0,1fr)_22rem] lg:items-start">
        <nav class="card p-1.5" aria-label="Tag groups">
            <p class="px-2.5 pt-1.5 pb-1 text-xs font-semibold tracking-wide text-muted uppercase">Tag groups</p>
            @foreach ($groups as $key => $info)
                <a href="{{ route('admin.articles.tags', ['group' => $key]) }}" @class([
                    'flex items-center justify-between rounded-lg px-2.5 py-1.5 text-sm',
                    'bg-court text-white' => $key === $group,
                    'hover:bg-surface' => $key !== $group,
                ]) @if ($key === $group) aria-current="page" @endif>
                    {{ $info[0] }} <span class="text-xs tabular-nums {{ $key === $group ? 'text-white/80' : 'text-muted' }}">{{ $info['count'] }}</span>
                </a>
            @endforeach
        </nav>

        <section class="card overflow-hidden" x-data="{ find: '' }">
            <div class="border-b border-line p-3">
                <h2 class="font-display text-lg leading-6 font-bold">{{ ArticleTag::GROUPS[$group][0] }}</h2>
                <p class="text-xs text-muted">{{ ArticleTag::GROUPS[$group][1] }}</p>
                <input type="search" x-model="find" placeholder="Find a tag" aria-label="Find a tag" class="field mt-2 w-full">
            </div>
            <ul class="divide-y divide-line">
                @forelse ($tags as $tag)
                    <li x-show="! find || @js(mb_strtolower($tag->path)).includes(find.toLowerCase())" @class(['bg-brand-50' => $selected->is($tag)])>
                        <div class="flex items-center justify-between gap-2 py-2 pr-3" style="padding-left: {{ 0.75 + $tag->depth * 1.75 }}rem">
                            <a href="{{ route('admin.articles.tags', ['group' => $group, 'tag' => $tag->id]) }}" class="flex min-w-0 items-center gap-2 hover:underline">
                                @if ($tag->depth) <span class="text-slate-300" aria-hidden="true">└</span> @endif
                                <span class="truncate font-medium">{{ $tag->name }}</span>
                                @if ($tag->type) <span class="badge-muted">{{ $types[$tag->type] ?? $tag->type }}</span> @endif
                            </a>
                            <span class="flex shrink-0 items-center gap-2 text-xs text-muted">
                                {{ $tag->articles_count }} {{ str('article')->plural($tag->articles_count) }}
                                @if ($canEdit)
                                    <a href="{{ route('admin.articles.tags', ['group' => $group, 'new' => 1, 'parent' => $tag->id]) }}" class="font-medium text-brand-600 hover:underline" title="Add a tag inside {{ $tag->name }}">+ Child</a>
                                @endif
                            </span>
                        </div>
                    </li>
                @empty
                    <li class="px-3 py-6 text-center text-sm text-muted">No {{ strtolower(ArticleTag::GROUPS[$group][0]) }} tags yet.</li>
                @endforelse
            </ul>
        </section>

        <form method="POST" action="{{ $editing ? route('admin.articles.tags.update', $selected) : route('admin.articles.tags.store') }}" class="card space-y-3 p-4 lg:sticky lg:top-20">
            @csrf
            @if ($editing) @method('PUT') @endif
            <input type="hidden" name="slug" value="{{ $selected->slug }}">
            <h2 class="font-display text-lg leading-6 font-bold">{{ $editing ? 'Edit tag' : 'New tag' }}</h2>

            <fieldset @disabled(! $canEdit) class="space-y-3">
                <x-admin.input name="name" label="Name" :value="old('name', $selected->name)" required maxlength="80" />

                <div>
                    <label for="group" class="mb-1 block text-sm font-medium">Group</label>
                    <select id="group" name="group" class="field w-full">
                        @foreach (ArticleTag::GROUPS as $key => $info)
                            <option value="{{ $key }}" @selected(old('group', $selected->group ?? $group) === $key)>{{ $info[0] }}</option>
                        @endforeach
                    </select>
                </div>

                @if ($types)
                    <div>
                        <label for="type" class="mb-1 block text-sm font-medium">Type</label>
                        <select id="type" name="type" class="field w-full">
                            <option value="">Not set</option>
                            @foreach ($types as $key => $label)
                                <option value="{{ $key }}" @selected(old('type', $selected->type) === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif

                <div>
                    <label for="parent_id" class="mb-1 block text-sm font-medium">Sits inside</label>
                    <select id="parent_id" name="parent_id" class="field w-full">
                        <option value="">None (top level)</option>
                        @foreach ($tags->reject(fn ($tag) => in_array($tag->id, $branch)) as $option)
                            <option value="{{ $option->id }}" @selected((string) old('parent_id', $selected->parent_id) === (string) $option->id)>{{ str_repeat('— ', $option->depth) }}{{ $option->name }}</option>
                        @endforeach
                    </select>
                    @error('parent_id') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>

                @if (in_array($group, ['venue', 'club']))
                    <div>
                        <label for="listing" class="mb-1 block text-sm font-medium">{{ $group === 'venue' ? 'Venue' : 'Club' }} page</label>
                        <input id="listing" name="listing" list="listings" value="{{ old('listing', $listingName) }}" maxlength="200" class="field w-full" placeholder="Start typing its name">
                        <datalist id="listings">@foreach ($listings as $listing) <option value="{{ $listing->name }}">{{ collect([$listing->suburb, $listing->state])->filter()->implode(', ') }}</option> @endforeach</datalist>
                        @error('listing') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                @endif

                @if ($editing)
                    <div class="rounded-lg bg-surface p-3 text-sm">
                        <p class="font-medium">Shows articles on</p>
                        @if ($link)
                            <a href="{{ $link }}" target="_blank" rel="noopener" data-reload class="font-mono text-xs break-all text-brand-700 hover:underline">{{ parse_url($link, PHP_URL_PATH) }}</a>
                            <p class="mt-1 text-xs text-muted">Linked to the matching directory page, so tagged articles appear there.</p>
                        @else
                            <p class="text-xs text-muted">
                                {{ match ($group) {
                                    'location' => 'Set the type (state, city, council or suburb), and put it inside its state, to link it to a /play page.',
                                    'venue', 'club' => 'Pick the '.$group.' above to link it to its page.',
                                    default => 'Used for filtering and related articles. This group doesn’t link to a page.',
                                } }}
                            </p>
                        @endif
                    </div>
                @endif

                <label class="flex items-start gap-2 text-sm">
                    <input type="hidden" name="show_on_parents" value="0">
                    <input type="checkbox" name="show_on_parents" value="1" class="mt-0.5 size-4 accent-brand-500" @checked(old('show_on_parents', $selected->show_on_parents ?? true))>
                    Articles tagged here also show on parent pages
                </label>
            </fieldset>

            @if ($canEdit)
                <div class="flex items-center justify-between gap-2 border-t border-line pt-3">
                    <button class="btn-gold"><x-icon name="check" class="size-4" /> Save tag</button>
                    @if ($editing)
                        <button form="delete-tag" class="text-sm font-medium text-red-600 hover:text-red-800"
                            @click="confirm(@js("Delete the tag {$selected->name}? Tags inside it move up a level, and articles lose this tag.")) || $event.preventDefault()">Delete</button>
                    @endif
                </div>
            @endif
        </form>
    </div>

    @if ($canEdit)
        @if ($editing)
            <form id="delete-tag" method="POST" action="{{ route('admin.articles.tags.destroy', $selected) }}">@csrf @method('DELETE')</form>
        @endif

        <dialog id="merge-dialog" class="m-auto w-[min(32rem,calc(100vw-2rem))] rounded-xl p-0 shadow-2xl backdrop:bg-ink-950/50">
            <form method="POST" action="{{ route('admin.articles.tags.merge') }}" class="space-y-3 p-5" x-data="{ find: '' }">
                @csrf
                <div class="flex items-center justify-between">
                    <h2 class="font-display text-lg leading-6 font-bold">Merge tags</h2>
                    <button type="button" class="grid size-8 place-items-center rounded-lg hover:bg-slate-100" @click="$el.closest('dialog').close()" aria-label="Close"><x-icon name="x" class="size-4" /></button>
                </div>
                <p class="text-sm text-muted">Tick the duplicates. Their articles move to the tag you keep, then they’re deleted.</p>
                <input type="search" x-model="find" placeholder="Find a tag" aria-label="Find a tag" class="field w-full">
                <ul class="max-h-56 space-y-0.5 overflow-y-auto rounded-lg border border-line p-2">
                    @foreach ($tags as $tag)
                        <li x-show="! find || @js(mb_strtolower($tag->path)).includes(find.toLowerCase())">
                            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="merge[]" value="{{ $tag->id }}" class="size-4 accent-brand-500"> {{ $tag->path }} <span class="text-xs text-muted">({{ $tag->articles_count }})</span></label>
                        </li>
                    @endforeach
                </ul>
                <div>
                    <label for="merge-into" class="mb-1 block text-sm font-medium">Keep this one</label>
                    <select id="merge-into" name="into" class="field w-full" required>
                        @foreach ($tags as $tag) <option value="{{ $tag->id }}" @selected($selected->is($tag))>{{ $tag->path }}</option> @endforeach
                    </select>
                </div>
                <div class="flex justify-end gap-2">
                    <button type="button" class="btn-outline" @click="$el.closest('dialog').close()">Cancel</button>
                    <button class="btn-gold">Merge</button>
                </div>
            </form>
        </dialog>
    @endif
</x-admin.layout>
