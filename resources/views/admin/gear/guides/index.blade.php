<x-admin.layout title="Best paddles guides" :breadcrumb="['Gear', 'Best paddles']">
    <x-admin.page-header title="Best paddles" subtitle="Ranked lists for one kind of player, each paddle with its own write-up.">
        @can('gear.update')
            <a href="{{ route('admin.gear.guides.create') }}" class="btn-gold"><x-icon name="plus" class="size-4" /> Add guide</a>
        @endcan
    </x-admin.page-header>

    <div class="card mt-4 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full min-w-[680px] text-left">
                <thead class="border-b border-line text-muted">
                    <tr><th class="px-3 py-2 font-bold">Guide</th><th class="px-3 py-2 font-bold">Paddles</th><th class="px-3 py-2 font-bold">Updated</th><th class="px-3 py-2 font-bold">Status</th><th class="px-3 py-2 text-right font-bold">Actions</th></tr>
                </thead>
                <tbody class="divide-y divide-line">
                    @forelse ($guides as $guide)
                        <tr class="transition hover:bg-surface">
                            <td class="px-3 py-2">
                                <a href="{{ route('admin.gear.guides.edit', $guide) }}" class="font-medium hover:underline">{{ $guide->title }}</a>
                                <p class="text-xs text-muted">/gear/best/{{ $guide->slug }}</p>
                            </td>
                            <td class="px-3 py-2 tabular-nums">{{ $guide->items_count }}</td>
                            <td class="px-3 py-2 text-muted">{{ $guide->updated_at->format('j M Y') }}</td>
                            <td class="px-3 py-2"><span class="{{ $guide->status === 'published' ? 'badge-success' : 'badge-pending' }}">{{ \App\Models\Paddle::STATUSES[$guide->status] ?? $guide->status }}</span></td>
                            <td class="px-3 py-2">
                                <div class="flex justify-end gap-1.5">
                                    <a href="{{ $guide->url() }}" target="_blank" class="icon-btn-view" title="Open"><x-icon name="eye" class="size-4" /><span class="sr-only">Open {{ $guide->title }}</span></a>
                                    @can('gear.update')
                                        <a href="{{ route('admin.gear.guides.edit', $guide) }}" class="icon-btn-edit" title="Edit"><x-icon name="pencil" class="size-4" /><span class="sr-only">Edit {{ $guide->title }}</span></a>
                                    @endcan
                                    @can('gear.delete')
                                        <form method="POST" action="{{ route('admin.gear.guides.destroy', $guide) }}" @submit="confirm(@js('Delete '.$guide->short_title.'?')) || $event.preventDefault()">
                                            @csrf @method('DELETE')
                                            <button class="icon-btn-delete" title="Delete"><x-icon name="trash" class="size-4" /><span class="sr-only">Delete {{ $guide->title }}</span></button>
                                        </form>
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-3 py-6 text-center text-muted">No guides yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-admin.layout>
