@php
    use App\Models\Article;

    $bin = $filters['status'] === 'bin';
    $keep = array_filter(['type' => $filters['type'], 'search' => $filters['search'], 'category' => $filters['category'], 'tag' => $filters['tag'], 'level' => $filters['level']]);
    $videos = $filters['type'] === 'video';
    $canPublish = auth()->user()->can('articles.publish');
    $canDelete = auth()->user()->can('articles.delete');
    $canBulk = auth()->user()->can('articles.update') && ! $bin;
@endphp

<x-admin.layout :title="$videos ? 'Videos' : 'Articles'" :breadcrumb="['Articles', $videos ? 'Videos' : 'Library']">
    <x-admin.page-header :title="$videos ? 'Videos' : 'Articles'" :subtitle="$videos
        ? 'Video articles for the Video hub at '.rtrim(\App\Support\Articles\Studio::videoPrefix(), '/').': from YouTube, a link, or uploaded here. Click a title to edit it.'
        : 'Every article and video. Articles are on '.rtrim(\App\Support\Articles\Studio::articlePrefix(), '/').', videos on '.rtrim(\App\Support\Articles\Studio::videoPrefix(), '/').'. Click a title to edit it.'">
        @if ($videos)
            <a href="{{ route('videos') }}" target="_blank" class="btn-outline"><x-icon name="eye" class="size-4" /> Video hub</a>
            @can('articles.create')
                <a href="{{ route('admin.articles.create', ['type' => 'video']) }}" class="btn-gold"><x-icon name="plus" class="size-4" /> New video</a>
            @endcan
        @else
            <a href="{{ route('admin.articles.calendar') }}" class="btn-outline"><x-icon name="calendar" class="size-4" /> Open editorial calendar</a>
            @can('articles.create')
                <a href="{{ route('admin.articles.create', ['type' => 'video']) }}" class="btn-outline"><x-icon name="play" class="size-4" /> New video</a>
                <a href="{{ route('admin.articles.create') }}" class="btn-outline"><x-icon name="pencil" class="size-4" /> Write it myself</a>
                <a href="{{ route('admin.articles.claude') }}" class="btn-gold"><x-icon name="plus" class="size-4" /> New article</a>
            @endcan
        @endif
    </x-admin.page-header>

    @if ($launch['count'])
        <div class="mt-3 flex flex-wrap items-center justify-between gap-3 rounded-lg border border-brand-200 bg-brand-50 px-3 py-2 text-sm text-brand-800">
            <p>
                <span class="font-semibold">Launch batch: {{ $launch['count'] }} {{ str('article')->plural($launch['count']) }}</span>
                {{ $launch['at'] ? ($launch['count'] === 1 ? 'goes' : 'go').' live '.$launch['at']->format('D j M Y, g:i a').'.' : ($launch['count'] === 1 ? 'waits' : 'wait').' for the launch date.' }}
            </p>
            @if ($canPublish)
                <form method="POST" action="{{ route('admin.articles.launch') }}" class="flex flex-wrap items-center gap-2">
                    @csrf
                    <label for="launch_at" class="text-xs font-medium">{{ $launch['at'] ? 'Change the launch time' : 'Set the launch time' }}</label>
                    <input id="launch_at" type="datetime-local" name="launch_at" value="{{ $launch['at']?->format('Y-m-d\TH:i') }}" required class="field h-7 text-xs">
                    <button class="btn-gold h-7 px-2.5 text-xs">Save</button>
                </form>
            @endif
        </div>
        @error('launch_at') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
    @endif

    <nav class="mt-4 flex flex-wrap gap-2" aria-label="Article status">
        @foreach ($tabs as $key => [$label, $count])
            @php($on = $filters['status'] === (string) $key)
            <a href="{{ route('admin.articles.index', [...$keep, ...($key !== '' ? ['status' => $key] : [])]) }}" @class(['admin-tab', 'admin-tab-on' => $on]) @if ($on) aria-current="page" @endif>
                {{ $label }}
                <span class="font-normal tabular-nums">{{ $count }}</span>
            </a>
        @endforeach
    </nav>

    <form method="GET" class="card mt-3 grid gap-3 p-3 md:grid-cols-2 xl:grid-cols-[minmax(0,1fr)_9rem_13rem_13rem_10rem]">
        @if ($filters['status'] !== '') <input type="hidden" name="status" value="{{ $filters['status'] }}"> @endif
        <x-admin.select name="type" :options="['text' => 'Articles', 'video' => 'Videos']" :selected="$filters['type']" placeholder="Articles and videos" class="xl:order-2" />
        <x-admin.search :value="$filters['search']" placeholder="Title, keyword or ED number" class="xl:order-1" />
        <x-admin.select class="xl:order-3" name="category" :options="$categories->mapWithKeys(fn ($category) => [$category->id => ($category->depth ? '— ' : '').$category->name])" :selected="$filters['category']" placeholder="All categories" />
        <x-admin.select class="xl:order-4" name="tag" :options="$tags->mapWithKeys(fn ($tag) => [$tag->id => $tag->groupLabel().': '.$tag->path])" :selected="$filters['tag']" placeholder="Any tag" />
        <x-admin.select class="xl:order-5" name="level" :options="collect(Article::LEVELS)->map(fn ($level) => $level[0])" :selected="$filters['level']" placeholder="All levels" />
    </form>

    {{-- Row checkboxes join this form with form="bulk-articles". --}}
    <form id="bulk-articles" method="POST" action="{{ route('admin.articles.bulk') }}">@csrf</form>

    <div class="card mt-3 overflow-hidden" x-data="articleLibrary(@js($articles->pluck('id')))">
        @if ($canBulk)
            <div x-show="selected.length" x-cloak class="flex flex-wrap items-center gap-2 border-b border-brand-200 bg-brand-50 px-3 py-1.5 text-sm">
                <span class="font-semibold" x-text="selected.length + ' selected'"></span>
                <select name="bulk" form="bulk-articles" x-model="action" class="field h-7 text-xs" aria-label="What to do with the ticked articles">
                    <option value="">Choose an action…</option>
                    <option value="category">Change category</option>
                    <option value="tags">Add tags</option>
                    @if ($canPublish) <option value="schedule">Schedule</option> @endif
                    @if ($canDelete) <option value="bin">Move to bin</option> @endif
                </select>
                <select x-show="action === 'category'" x-cloak name="article_category_id" form="bulk-articles" class="field h-7 text-xs" aria-label="New category">
                    @foreach ($categories as $category) <option value="{{ $category->id }}">{{ $category->depth ? '— ' : '' }}{{ $category->name }}</option> @endforeach
                </select>
                <select x-show="action === 'tags'" x-cloak name="tags[]" form="bulk-articles" multiple size="4" class="field h-auto py-1 text-xs" aria-label="Tags to add (hold Ctrl to pick several)">
                    @foreach ($tags as $tag) <option value="{{ $tag->id }}">{{ $tag->groupLabel() }}: {{ $tag->path }}</option> @endforeach
                </select>
                <span x-show="action === 'schedule'" x-cloak class="flex flex-wrap items-center gap-2" x-data="{ batch: false }">
                    <input type="datetime-local" name="publish_at" form="bulk-articles" class="field h-7 text-xs" :disabled="batch" aria-label="Publish time" value="{{ now()->addDay()->setTime(9, 0)->format('Y-m-d\TH:i') }}">
                    <label class="flex items-center gap-1 text-xs"><input type="checkbox" name="launch_batch" value="1" form="bulk-articles" x-model="batch" class="size-4 accent-brand-500"> Launch batch instead</label>
                </span>
                <button form="bulk-articles" class="btn-gold h-7 px-2.5 text-xs" :disabled="! action"
                    @click="action === 'bin' && ! confirm('Move ' + selected.length + ' articles to the bin?') && $event.preventDefault()">Apply</button>
                <button type="button" class="text-xs font-medium text-muted hover:text-ink-950" @click="selected = []">Clear</button>
            </div>
        @endif
        @if ($errors->any()) <p class="border-b border-red-200 bg-red-50 px-3 py-1.5 text-sm text-red-700">{{ $errors->first() }}</p> @endif

        <div class="overflow-x-auto">
            <table class="w-full min-w-[960px] text-left">
                <thead class="border-b border-line text-muted">
                    <tr>
                        @if ($canBulk)
                            <th class="w-10 py-2 pl-3">
                                <input type="checkbox" class="size-4 accent-brand-500" aria-label="Select every article on this page"
                                    :checked="ids.length && selected.length === ids.length" @change="togglePage($event.target.checked)">
                            </th>
                        @endif
                        <th class="px-3 py-2 font-bold">Title and URL</th>
                        <th class="px-3 py-2 font-bold">Category</th>
                        <th class="px-3 py-2 font-bold">Tags</th>
                        <th class="px-3 py-2 font-bold">Level</th>
                        <th class="px-3 py-2 font-bold">Status</th>
                        <th class="px-3 py-2 font-bold">Date</th>
                        <th class="px-3 py-2 font-bold">Calendar</th>
                        <th class="px-3 py-2 text-right font-bold">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line border-t border-line">
                    @forelse ($articles as $article)
                        <tr class="transition hover:bg-surface" :class="selected.includes(@js((string) $article->id)) && 'bg-brand-50/60'">
                            @if ($canBulk)
                                <td class="py-2 pl-3">
                                    <input type="checkbox" form="bulk-articles" name="ids[]" value="{{ $article->id }}" x-model="selected" class="size-4 accent-brand-500" aria-label="Select {{ $article->title }}">
                                </td>
                            @endif
                            <td class="max-w-96 px-3 py-2">
                                @if ($bin)
                                    <span class="font-medium">{{ $article->title }}</span>
                                @else
                                    <a href="{{ route('admin.articles.edit', $article) }}" class="font-medium text-court hover:underline">{{ $article->title }}</a>
                                @endif
                                <p class="flex flex-wrap items-center gap-x-2 text-xs text-muted">
                                    @if ($article->isVideo())
                                        <span class="inline-flex items-center gap-1 rounded-full bg-navy px-1.5 py-px text-[11px] font-bold text-white"><x-icon name="play" class="size-2.5 fill-current" /> Video</span>
                                    @endif
                                    <span class="truncate font-mono">{{ $article->path() }}</span>
                                    @if ($article->isBeingWritten())
                                        <span class="badge-pending">{{ $ai }} is writing</span>
                                    @elseif ($article->writing_status === 'failed')
                                        <span class="badge-danger">Draft failed</span>
                                    @endif
                                </p>
                            </td>
                            <td class="px-3 py-2 text-navy">{{ $article->category?->name ?? '—' }}</td>
                            <td class="max-w-48 px-3 py-2">
                                <span class="flex flex-wrap gap-1">
                                    @forelse ($article->tags->take(3) as $tag) <span class="badge-muted">{{ $tag->name }}</span> @empty — @endforelse
                                    @if ($article->tags->count() > 3) <span class="text-xs text-muted">+{{ $article->tags->count() - 3 }}</span> @endif
                                </span>
                            </td>
                            <td class="px-3 py-2">
                                @if ($article->levelLabel())
                                    <span class="inline-flex rounded-full px-2 py-0.5 text-xs font-semibold whitespace-nowrap text-white" style="background: {{ $article->levelColour() }}">{{ $article->levelLabel() }}</span>
                                @else — @endif
                            </td>
                            <td class="px-3 py-2"><span class="{{ $article->statusBadge() }}">{{ $article->statusLabel() }}</span></td>
                            <td class="px-3 py-2 text-xs whitespace-nowrap text-muted">{{ $bin ? 'Binned '.$article->deleted_at->diffForHumans() : $article->dateLabel() }}</td>
                            <td class="px-3 py-2 font-mono text-xs text-muted">{{ $article->calendar_id ?? '—' }}</td>
                            <td class="px-3 py-2">
                                <div class="flex justify-end gap-1.5">
                                    @if ($bin)
                                        @if ($canDelete)
                                            <form method="POST" action="{{ route('admin.articles.unbin', $article) }}">@csrf <button class="btn-outline h-7 px-2 text-xs">Restore</button></form>
                                            <form method="POST" action="{{ route('admin.articles.purge', $article) }}" @submit="confirm(@js("Delete “{$article->title}” for good? This can’t be undone.")) || $event.preventDefault()">
                                                @csrf @method('DELETE')
                                                <button class="btn-outline h-7 px-2 text-xs text-red-600 hover:bg-red-50">Delete forever</button>
                                            </form>
                                        @endif
                                    @else
                                        <a href="{{ $article->url() }}" target="_blank" rel="noopener" data-reload class="icon-btn-view" title="{{ $article->isLive() ? 'View on the site' : 'Preview' }}">
                                            <x-icon name="eye" class="size-4" /><span class="sr-only">{{ $article->isLive() ? 'View' : 'Preview' }} {{ $article->title }}</span>
                                        </a>
                                        @can('articles.update')
                                            <a href="{{ route('admin.articles.edit', $article) }}" class="btn-outline h-7 px-2.5 text-xs">Edit</a>
                                        @endcan
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="px-3 py-6 text-center text-muted">
                                @if ($bin)
                                    The bin is empty.
                                @elseif ($videos && ! array_filter(array_diff_key($filters, ['type' => 1])))
                                    No videos yet. Press “New video” and paste a YouTube link, use your own link, or upload one.
                                @elseif (array_filter($filters))
                                    No articles match.
                                @else
                                    No articles yet. Press “New article” and {{ $ai }} writes the first draft, or “Write it myself”.
                                @endif
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <x-admin.pagination :paginator="$articles" noun="article" />
    </div>
</x-admin.layout>
