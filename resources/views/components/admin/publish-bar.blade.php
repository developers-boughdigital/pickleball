{{-- Publish, hide or draft clubs or venues in bulk. Needs a publishing($pageIds) x-data wrapper. --}}
@props(['type', 'noun', 'paginator', 'filters' => []])

@can("{$type}.publish")
    <x-admin.bulk-bar :id="'bulk-'.$type" :action="route('admin.'.$type.'.status', array_filter($filters))" :noun="$noun" :paginator="$paginator"
        force="Publish even if not checked (marks them checked by you)">
        <button name="status" value="published" class="btn-outline text-emerald-700" title="Only checked {{ str($noun)->plural() }} are published; the rest are skipped">
            <x-icon name="globe" class="size-4" /> Publish
        </button>
        <button name="status" value="hidden" class="btn-outline text-amber-700">
            <x-icon name="eye-off" class="size-4" /> Hide
        </button>
        <button name="status" value="draft" class="btn-outline">
            <x-icon name="rotate-ccw" class="size-4" /> Back to draft
        </button>
    </x-admin.bulk-bar>
@endcan
