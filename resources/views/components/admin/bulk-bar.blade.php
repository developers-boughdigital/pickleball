{{--
    The bar above a list once rows are ticked: how many, "Select all N matching", Clear, and the
    actions (the slot). Rows join this form with form="{id}" because they have forms of their own.
    Needs a publishing($pageIds) x-data wrapper. "all" means every row matching the filters.
    $force adds the Platform admin's "even if not checked" box.
--}}
@props(['id', 'action', 'noun', 'paginator', 'force' => null])

<form id="{{ $id }}" method="POST" action="{{ $action }}"
    x-show="selected.length" x-cloak
    @submit="all && ! confirm(@js('Change every '.$noun.' that matches your filters ('.number_format($paginator->total()).')?')) && $event.preventDefault()"
    class="flex flex-wrap items-center gap-2 border-b border-line bg-brand-50 px-3 py-1.5 text-sm">
    @csrf
    <input type="hidden" name="all" value="1" :disabled="! all">

    <span class="font-medium" x-text="all ? @js('All '.number_format($paginator->total()).' matching '.str($noun)->plural()) : selected.length + ' selected'"></span>

    @if ($paginator->total() > $paginator->count())
        <button type="button" x-show="! all && selected.length === page.length" @click="all = true" class="font-medium text-brand-700 hover:underline">
            Select all {{ number_format($paginator->total()) }} matching
        </button>
    @endif
    <button type="button" @click="selected = []; all = false" class="text-muted hover:text-ink-950">Clear</button>

    @if ($force && auth()->user()->hasRole(\App\Models\Role::SUPER_ADMIN))
        <label class="flex items-center gap-1.5 rounded-md bg-white px-2 py-1 text-xs ring-1 ring-line" title="Only Platform admins see this">
            <input type="checkbox" name="force" value="1" class="size-3.5 accent-brand-500">
            {{ $force }}
        </label>
    @endif

    <span class="ml-auto flex flex-wrap gap-1.5">{{ $slot }}</span>
</form>
