@php
    use App\Models\Paddle;
@endphp

<x-admin.layout title="Paddles" :breadcrumb="['Gear', 'Paddles']">
    <x-admin.page-header title="Paddles" subtitle="Paddle reviews, their specs and scores, and where each one is sold in Australia.">
        <a href="{{ route('gear') }}" target="_blank" class="btn-outline">
            <x-icon name="external-link" class="size-4" />
            Paddle Finder
        </a>
        @can('gear.update')
            <a href="{{ route('admin.gear.paddles.create') }}" class="btn-gold">
                <x-icon name="plus" class="size-4" />
                Add paddle
            </a>
        @endcan
    </x-admin.page-header>

    <div class="mt-4 grid grid-cols-2 gap-3 xl:grid-cols-3">
        <x-admin.stat label="Paddles" :value="number_format($stats['total'])" note="All, including drafts" />
        <x-admin.stat label="Published" :value="number_format($stats['published'])" note="In the Paddle Finder" note-class="text-emerald-600" />
        <x-admin.stat label="No price yet" :value="number_format($stats['unpriced'])" note="Not shown in results until a shop sells it" note-class="text-amber-600" />
    </div>

    <form method="GET" class="mt-4 grid gap-3 md:grid-cols-[minmax(0,1fr)_12rem_10rem]">
        <x-admin.search :value="$filters['search']" placeholder="Search by paddle or brand" />
        <x-admin.select name="brand" :options="$brands" :selected="$filters['brand']" placeholder="All brands" />
        <x-admin.select name="status" :options="Paddle::STATUSES" :selected="$filters['status']" placeholder="Any status" />
    </form>

    <div class="card mt-3 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full min-w-[760px] text-left">
                <thead class="border-b border-line text-muted">
                    <tr>
                        <th class="px-3 py-2 font-bold">Paddle</th>
                        <th class="px-3 py-2 font-bold">Specs</th>
                        <th class="px-3 py-2 font-bold">From</th>
                        <th class="px-3 py-2 font-bold">Status</th>
                        <th class="px-3 py-2 text-right font-bold">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line">
                    @forelse ($paddles as $paddle)
                        <tr class="transition hover:bg-surface">
                            <td class="px-3 py-2">
                                @can('gear.update')
                                    <a href="{{ route('admin.gear.paddles.edit', $paddle) }}" class="font-medium hover:underline">{{ $paddle->fullName() }}</a>
                                @else
                                    <span class="font-medium">{{ $paddle->fullName() }}</span>
                                @endcan
                                <p class="text-xs text-muted">/gear/paddles/{{ $paddle->slug }} · {{ $paddle->prices_count }} {{ str('price')->plural($paddle->prices_count) }}</p>
                            </td>
                            <td class="px-3 py-2 text-muted">{{ $paddle->specLine(false) ?: '—' }}</td>
                            <td class="px-3 py-2 tabular-nums">{{ Paddle::dollars($paddle->rrp_cents) ?? '—' }} <span class="text-xs text-muted">RRP</span></td>
                            <td class="px-3 py-2"><span class="{{ $paddle->isPublished() ? 'badge-success' : 'badge-pending' }}">{{ Paddle::STATUSES[$paddle->status] ?? $paddle->status }}</span></td>
                            <td class="px-3 py-2">
                                <div class="flex justify-end gap-1.5">
                                    <a href="{{ $paddle->url() }}" target="_blank" class="icon-btn-view" title="Open {{ $paddle->fullName() }}">
                                        <x-icon name="eye" class="size-4" /><span class="sr-only">Open {{ $paddle->fullName() }}</span>
                                    </a>
                                    @can('gear.update')
                                        <a href="{{ route('admin.gear.paddles.edit', $paddle) }}" class="icon-btn-edit" title="Edit {{ $paddle->fullName() }}">
                                            <x-icon name="pencil" class="size-4" /><span class="sr-only">Edit {{ $paddle->fullName() }}</span>
                                        </a>
                                    @endcan
                                    @can('gear.delete')
                                        <form method="POST" action="{{ route('admin.gear.paddles.destroy', $paddle) }}" @submit="confirm(@js('Delete '.$paddle->fullName().' and its prices?')) || $event.preventDefault()">
                                            @csrf
                                            @method('DELETE')
                                            <button class="icon-btn-delete" title="Delete {{ $paddle->fullName() }}">
                                                <x-icon name="trash" class="size-4" /><span class="sr-only">Delete {{ $paddle->fullName() }}</span>
                                            </button>
                                        </form>
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-3 py-6 text-center text-muted">
                                {{ array_filter($filters) ? 'No paddles match your filters.' : 'No paddles yet. Add a brand first, then the paddle.' }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <x-admin.pagination :paginator="$paddles" noun="paddle" />
    </div>
</x-admin.layout>
