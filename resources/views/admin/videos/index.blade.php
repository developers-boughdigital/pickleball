<x-admin.layout title="Videos" :breadcrumb="['Learn', 'Videos']">
    <x-admin.page-header title="Videos" subtitle="YouTube videos and tournament replays for the Video hub at /learn/videos. The featured one leads the hub.">
        <a href="{{ route('videos') }}" target="_blank" class="btn-outline"><x-icon name="eye" class="size-4" /> Video hub</a>
        @can('videos.update')
            <a href="{{ route('admin.videos.create') }}" class="btn-gold"><x-icon name="plus" class="size-4" /> Add video</a>
        @endcan
    </x-admin.page-header>

    <form method="GET" class="mt-4 grid gap-3 md:grid-cols-[minmax(0,1fr)_12rem]">
        <x-admin.search :value="$search" name="q" placeholder="Search by title" />
        <x-admin.select name="status" :options="collect(\App\Models\Video::STATUSES)->map(fn ($label, $key) => $label.' ('.$counts[$key].')')->all()" :selected="$status" :placeholder="'Any status ('.$counts['all'].')'" />
    </form>

    <div class="card mt-3 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full min-w-[820px] text-left">
                <thead class="border-b border-line text-muted">
                    <tr>
                        <th class="px-3 py-2 font-bold">Video</th>
                        <th class="px-3 py-2 font-bold">Topic and level</th>
                        <th class="px-3 py-2 font-bold">Updated</th>
                        <th class="px-3 py-2 font-bold">Status</th>
                        <th class="px-3 py-2 text-right font-bold">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line">
                    @forelse ($videos as $video)
                        <tr class="transition hover:bg-surface">
                            <td class="px-3 py-2">
                                <div class="flex items-center gap-3">
                                    <img src="{{ $video->thumbnailUrl() }}" alt="" loading="lazy" class="aspect-video w-24 shrink-0 rounded-md bg-navy object-cover">
                                    <div class="min-w-0">
                                        <a href="{{ route('admin.videos.edit', $video) }}" class="font-medium hover:underline">{{ $video->title }}</a>
                                        @if ($video->featured) <span class="badge-success ml-1">Featured</span> @endif
                                        <p class="text-xs text-muted">{{ \App\Models\Video::KINDS[$video->kind] ?? $video->kind }} · /learn/videos/{{ $video->slug }}</p>
                                    </div>
                                </div>
                            </td>
                            <td class="px-3 py-2 text-muted">{{ collect([$video->category?->name, $video->levelLabel()])->filter()->implode(' · ') ?: '—' }}</td>
                            <td class="px-3 py-2 text-muted">{{ $video->updated_at->format('j M Y') }}</td>
                            <td class="px-3 py-2"><span class="{{ $video->status === 'published' ? 'badge-success' : 'badge-pending' }}">{{ \App\Models\Video::STATUSES[$video->status] ?? $video->status }}</span></td>
                            <td class="px-3 py-2">
                                <div class="flex justify-end gap-1.5">
                                    <a href="{{ $video->url() }}" target="_blank" class="icon-btn-view" title="Open"><x-icon name="eye" class="size-4" /><span class="sr-only">Open {{ $video->title }}</span></a>
                                    @can('videos.update')
                                        <a href="{{ route('admin.videos.edit', $video) }}" class="icon-btn-edit" title="Edit"><x-icon name="pencil" class="size-4" /><span class="sr-only">Edit {{ $video->title }}</span></a>
                                    @endcan
                                    @can('videos.delete')
                                        <form method="POST" action="{{ route('admin.videos.destroy', $video) }}" @submit="confirm(@js('Delete '.$video->title.'?')) || $event.preventDefault()">
                                            @csrf @method('DELETE')
                                            <button class="icon-btn-delete" title="Delete"><x-icon name="trash" class="size-4" /><span class="sr-only">Delete {{ $video->title }}</span></button>
                                        </form>
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-3 py-6 text-center text-muted">{{ $search || $status ? 'No videos match.' : 'No videos yet. Add the first one from its YouTube link.' }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <x-admin.pagination :paginator="$videos" noun="video" />
</x-admin.layout>
