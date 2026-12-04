{{-- Shared by the add form and each row's edit form. $item is null when adding. --}}
@php
    $prefix = $item ? "item-{$item->id}-" : 'new-';
    $isHeading = $item && $menu === 'footer' && $item->parent_id === null;
    // Every form on the page shares old input; only the one that was sent gets it back.
    $sent = old('form') === $prefix;
    $value = fn (string $field, $current = null) => $sent ? old($field, $current) : $current;
@endphp

<input type="hidden" name="form" value="{{ $prefix }}">

@if (! $item && $menu === 'footer')
    <div x-data="{ parent: @js((string) ($sent ? old('parent_id') : ($items->first()?->id ?? ''))) }" class="space-y-3">
        <div>
            <label for="{{ $prefix }}parent" class="mb-1 block text-sm font-bold">Goes in</label>
            <select id="{{ $prefix }}parent" name="parent_id" x-model="parent" class="field w-full">
                @foreach ($items as $column)
                    <option value="{{ $column->id }}">The “{{ $column->label }}” column</option>
                @endforeach
                <option value="">A new column (this is its heading)</option>
            </select>
        </div>
        <x-admin.input name="label" :id="$prefix.'label'" label="Text" :value="$value('label')" maxlength="60" required />
        <div x-show="parent !== ''">
            <x-admin.input name="url" :id="$prefix.'url'" label="Goes to" :value="$value('url')" placeholder="/play or https://..." hint="A page on this site starts with /, like /explore/clubs. Another site starts with https://." />
        </div>
    </div>
@else
    <x-admin.input name="label" :id="$prefix.'label'" label="Text" :value="$value('label', $item?->label)" maxlength="60" required />
    @unless ($isHeading)
        <x-admin.input name="url" :id="$prefix.'url'" label="Goes to" :value="$value('url', $item?->url)" placeholder="/play or https://..." hint="A page on this site starts with /, like /explore/clubs. Another site starts with https://." required />
    @endunless
    @if ($menu === 'main')
        <x-admin.input name="active_on" :id="$prefix.'active-on'" label="Also underline it on" :value="$value('active_on', $item?->active_on)" placeholder="explore/venues" hint="Other addresses where this link shows as the current page, separated by commas. Pages under its own address count already." optional />
    @endif
@endif

<div class="flex flex-wrap gap-x-5 gap-y-2 text-sm">
    @unless ($isHeading)
        <label class="flex items-center gap-2">
            <input type="hidden" name="new_tab" value="0">
            <input type="checkbox" name="new_tab" value="1" @checked($value('new_tab', $item?->new_tab)) class="size-4 accent-court">
            Open in a new tab
        </label>
    @endunless
    <label class="flex items-center gap-2">
        <input type="hidden" name="visible" value="0">
        <input type="checkbox" name="visible" value="1" @checked($value('visible', $item?->visible ?? true)) class="size-4 accent-court">
        Show on the site
    </label>
</div>
