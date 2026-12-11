@php
    use App\Models\Article;
    use App\Models\Video;

    $editing = $video->exists;
    $value = fn (string $field) => old($field, $video->getAttribute($field));
    $canPublish = auth()->user()->can('videos.publish');
    $textarea = 'field h-auto w-full py-2';
    $areas = [
        'summary' => ['Summary', 4, 3000, 'What the video covers and who it’s for, 60 to 120 words. Shown under the title. Leave a blank line for a new paragraph.', $value('summary')],
        'chapters' => ['Chapters', 5, 5000, 'One a line: the time, then the name, e.g. “1:05 Soft hands and the lift”. Players click one to jump to it.', old('chapters', $video->chapterText())],
        'transcript' => ['Transcript', 8, 100000, 'Helps search, and players who can’t use sound in a noisy hall. YouTube gives you one under “Show transcript”.', $value('transcript')],
    ];
@endphp

<x-admin.layout :title="$editing ? 'Edit '.$video->title : 'Add video'" :breadcrumb="['Learn', 'Videos', $editing ? $video->title : 'Add video']">
    <a href="{{ route('admin.videos') }}" class="inline-flex items-center gap-1 text-sm text-muted hover:text-ink-950">
        <x-icon name="chevron-left" class="size-4" /> Videos
    </a>

    <form method="POST" action="{{ $editing ? route('admin.videos.update', $video) : route('admin.videos.store') }}"
        x-data="{ title: @js($value('title') ?? '') }" class="mt-3 space-y-3">
        @csrf
        @if ($editing) @method('PUT') @endif

        <x-admin.form-heading icon="play">
            <h1 class="truncate font-display text-2xl leading-7 font-bold sm:text-[28px] sm:leading-8" x-text="title || 'New video'">{{ $video->title ?: 'New video' }}</h1>
            <p class="truncate text-sm text-muted">
                @if ($editing)
                    <a href="{{ $video->url() }}" target="_blank" class="font-mono hover:underline">/learn/videos/{{ $video->slug }}</a> · {{ Video::STATUSES[$video->status] ?? $video->status }}
                @else
                    Paste the YouTube link, give it a title and a topic.
                @endif
            </p>
        </x-admin.form-heading>

        <section class="card p-3 sm:p-4">
            <h2 class="mb-3 font-display text-lg leading-6 font-bold">The video</h2>
            <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                <div class="sm:col-span-2">
                    <x-admin.input name="youtube" label="YouTube link" :value="old('youtube', $editing ? $video->watchUrl() : null)" required maxlength="255"
                        placeholder="https://www.youtube.com/watch?v=..." hint="From the video’s Share button. Watch, share, Shorts and live links all work." />
                </div>
                <div class="sm:col-span-2">
                    <x-admin.input name="title" label="Title" :value="$value('title')" x-model="title" required maxlength="255" placeholder="How to dink at the kitchen line" />
                </div>
                <x-admin.field-select name="kind" label="Kind" :options="Video::KINDS" :selected="$value('kind')" :placeholder="false" />
                <div>
                    <x-admin.field-select name="status" label="Status" :options="Video::STATUSES" :selected="$value('status')" :placeholder="false" :disabled="! $canPublish" />
                    @unless ($canPublish) <input type="hidden" name="status" value="{{ $value('status') }}"> @endunless
                </div>
                <x-admin.input name="slug" label="Web address" :value="$value('slug')" maxlength="140" class="font-mono" :hint="$editing ? 'Changing it breaks old links.' : 'Leave blank to make one from the title.'" optional />
                <div class="flex items-end">
                    <label class="flex min-h-9 w-full items-center gap-2 rounded-md border border-line-strong bg-white px-2.5 text-sm font-bold">
                        <input type="hidden" name="featured" value="0">
                        <input type="checkbox" name="featured" value="1" @checked(old('featured', $video->featured)) class="accent-brand-500"> Feature it at the top of the Video hub
                    </label>
                </div>
            </div>
            @if ($editing)
                <img src="{{ $video->thumbnailUrl() }}" alt="The video’s still from YouTube" class="mt-3 aspect-video w-full max-w-xs rounded-md bg-navy object-cover">
            @endif
        </section>

        <section class="card p-3 sm:p-4">
            <h2 class="mb-1 font-display text-lg leading-6 font-bold">Where it sits</h2>
            <p class="mb-3 text-sm text-muted">Topics are the article categories, so a video shows beside the guides on the same subject.</p>
            <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                <x-admin.field-select name="article_category_id" label="Topic" :options="$categories" :selected="$value('article_category_id')" placeholder="No topic" />
                <x-admin.field-select name="level" label="Level" :options="collect(Article::LEVELS)->map(fn ($level) => $level[0])->all()" :selected="$value('level')" placeholder="No level" />
                <x-admin.input name="presenter" label="Coach or presenter" :value="$value('presenter')" maxlength="255" placeholder="For a replay, the event and state" optional />
                <x-admin.field-select name="article_id" label="Read the full guide" :options="$articles" :selected="$value('article_id')" placeholder="No guide" />
            </div>
        </section>

        <section class="card p-3 sm:p-4">
            <h2 class="mb-3 font-display text-lg leading-6 font-bold">On the page</h2>
            <div class="space-y-3">
                @foreach ($areas as $field => [$label, $rows, $max, $hint, $current])
                    <div>
                        <label for="{{ $field }}" class="mb-1 block text-sm font-bold text-navy">{{ $label }} <span class="font-normal text-muted">(optional)</span></label>
                        <textarea id="{{ $field }}" name="{{ $field }}" rows="{{ $rows }}" maxlength="{{ $max }}" class="{{ $textarea }}">{{ $current }}</textarea>
                        @error($field) <p class="mt-1 text-xs font-bold text-[#b42318]">{{ $message }}</p> @else <p class="mt-1 text-xs text-muted">{{ $hint }}</p> @enderror
                    </div>
                @endforeach
            </div>
        </section>

        <x-admin.form-actions>
            <a href="{{ route('admin.videos') }}" class="btn-outline">Cancel</a>
            <button class="btn-gold"><x-icon name="check" class="size-4" /> {{ $editing ? 'Save changes' : 'Add video' }}</button>
        </x-admin.form-actions>
    </form>
</x-admin.layout>
