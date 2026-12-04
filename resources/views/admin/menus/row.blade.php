{{-- One link in the menu list: what it shows, with arrows, edit and remove. --}}
@php
    $bag = $errors->getBag("item{$item->id}");
    $heading = $nests && ! $child;
@endphp

<li x-data="{ editing: @js($bag->any()) }" @class(['py-2.5 pr-4', 'pl-12 bg-surface/50' => $child, 'pl-4' => ! $child])>
    <div x-show="! editing" class="flex items-center gap-3">
        @if ($canEdit)
            <div class="flex shrink-0 flex-col">
                @foreach (['up', 'down'] as $direction)
                    @php($disabled = $direction === 'up' ? $siblings->first()->is($item) : $siblings->last()->is($item))
                    <form method="POST" action="{{ route('admin.menus.move', $item) }}">
                        @csrf
                        <input type="hidden" name="direction" value="{{ $direction }}">
                        <button @disabled($disabled) class="grid h-4 w-6 place-items-center rounded text-muted hover:bg-surface hover:text-navy disabled:opacity-25" title="Move {{ $direction }}">
                            <span @class(['grid', 'rotate-180' => $direction === 'up'])><x-icon name="chevron-down" class="size-4" /></span>
                            <span class="sr-only">Move {{ $direction }}</span>
                        </button>
                    </form>
                @endforeach
            </div>
        @endif

        <div class="min-w-0 flex-1">
            <p class="flex flex-wrap items-center gap-2">
                <span @class(['font-bold', 'font-display text-base uppercase tracking-wide' => $heading, 'text-muted line-through' => ! $item->visible])>{{ $item->label }}</span>
                @if ($heading) <span class="badge-muted">Column heading</span> @endif
                @unless ($item->visible) <span class="badge-pending">Hidden</span> @endunless
                @if ($item->new_tab) <span class="badge-muted">New tab</span> @endif
            </p>
            @if ($item->url)
                <a href="{{ \App\Models\MenuItem::href($item->url) }}" target="_blank" data-reload class="block truncate font-mono text-xs text-muted hover:underline">{{ $item->url }}</a>
            @endif
            @if ($item->active_on)
                <p class="text-xs text-muted">Also underlined on: {{ $item->active_on }}</p>
            @endif
        </div>

        @if ($canEdit)
            <div class="flex shrink-0 gap-1.5">
                <button type="button" @click="editing = true" class="icon-btn-edit" title="Edit">
                    <x-icon name="pencil" class="size-4" /><span class="sr-only">Edit {{ $item->label }}</span>
                </button>
                <form method="POST" action="{{ route('admin.menus.destroy', $item) }}" @submit="confirm(@js($heading && $item->children->isNotEmpty() ? 'Remove this column and the links in it?' : 'Remove this link?')) || $event.preventDefault()">
                    @csrf
                    @method('DELETE')
                    <button class="icon-btn-delete" title="Remove"><x-icon name="trash" class="size-4" /><span class="sr-only">Remove {{ $item->label }}</span></button>
                </form>
            </div>
        @endif
    </div>

    @if ($canEdit)
        <form x-show="editing" x-cloak method="POST" action="{{ route('admin.menus.update', $item) }}" class="space-y-3">
            @csrf
            @method('PUT')
            @if ($bag->any())
                <ul class="rounded-md bg-red-50 p-2.5 text-xs font-bold text-[#b42318]">
                    @foreach ($bag->all() as $message) <li>{{ $message }}</li> @endforeach
                </ul>
            @endif
            @include('admin.menus.fields', ['item' => $item])
            <div class="flex gap-2">
                <button class="btn-gold">Save</button>
                <button type="button" @click="editing = false" class="btn-outline">Cancel</button>
            </div>
        </form>
    @endif
</li>
