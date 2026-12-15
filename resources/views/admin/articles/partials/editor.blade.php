@php
    use App\Models\Article;
    use App\Models\ArticleTag;

    $adding = ! $article->exists;
    $revisionCount ??= 0;
    $linkedFrom ??= 0;
    $canPublish = auth()->user()->can('articles.publish');
    $live = $article->isLive();
    $slugLocked = $article->status === 'published';
    // Writers can't change live or scheduled articles.
    $locked = ! $adding && in_array($article->status, ['published', 'scheduled']) && ! $canPublish;
    $chosenTags = collect(old('tags', $article->exists ? $article->tags->pluck('id')->all() : []))->map(fn ($id) => (int) $id);
    $chosenExtra = collect(old('extra_categories', $article->exists ? $article->extraCategories->pluck('id')->all() : []))->map(fn ($id) => (int) $id);
    $publishAt = old('publish_at', ($article->status === 'scheduled' && $article->published_at ? $article->published_at : now()->addDay()->setTime(9, 0))->format('Y-m-d\TH:i'));
    $faq = old('faq', $article->faq ?? []);
    $sources = old('sources', $article->sources ?? []);
    $checks = $article->checks($bannedWords);
    $notes = $article->brief ?? [];
    $tagGroups = $tags->groupBy('group');
    $type = old('type', $article->type ?? 'text');
    $videoSource = old('video_source', $article->video_source ?? 'youtube');
    $videoFile = $article->video_path ? asset($article->video_path) : null;
    $videoPrefix = \App\Support\Articles\Studio::videoPrefix();
    $statusLine = match (true) {
        $adding => 'Not saved yet',
        $live => 'Live since '.$article->published_at->format('D j M'),
        $article->status === 'scheduled' && $article->published_at => 'Goes live '.$article->published_at->format('D j M, g:i a'),
        $article->status === 'scheduled' => 'Goes live with the launch batch',
        $article->status === 'in_review' => 'Needs review',
        default => 'Draft',
    };
    $tools = [
        ['h2', 'Heading', 'H2'], ['h3', 'Smaller heading', 'H3'], null,
        ['bold', 'Bold', 'B', 'font-bold'], ['italic', 'Italic', 'I', 'italic'], ['underline', 'Underline', 'U', 'underline'], null,
        ['bullets', 'Bullet list', 'List'], ['numbers', 'Numbered list', '1. List'], ['quote', 'Quote', '“ ”'],
    ];
@endphp

<form id="article-form" method="POST" action="{{ $adding ? route('admin.articles.store') : route('admin.articles.update', $article) }}" enctype="multipart/form-data"
    x-data="articleEditor(@js([
        'title' => old('title', $article->title),
        'metaTitle' => (string) old('meta_title', $article->meta_title),
        'metaText' => (string) old('meta_description', $article->meta_description),
        'image' => $article->imageUrl(),
        'faq' => array_values($faq),
        'sources' => array_values($sources),
        'uploadUrl' => route('admin.articles.images'),
        'credit' => (string) old('featured_image_credit', $article->featured_image_credit),
        // The AI needs a saved article to read, so a new one gets these after its first save.
        'imageUrls' => $adding ? null : [
            'generate' => route('admin.articles.featured-image.generate', $article),
            'search' => route('admin.articles.featured-image.search', $article),
            'pick' => route('admin.articles.featured-image.pick', $article),
        ],
        'token' => csrf_token(),
        'type' => $type,
        'video' => [
            'source' => $videoSource,
            'url' => (string) old('video_url', $article->video_url),
            'file' => $videoFile,
            'maxBytes' => $videoMaxBytes,
            'maxLabel' => $videoMax,
        ],
    ]))"
    @input="dirty = true" @change="dirty = true" @submit="syncSource()">
    @csrf
    @if ($adding)
        @if ($plan) <input type="hidden" name="plan_id" value="{{ $plan->id }}"> @endif
    @else
        @method('PUT')
    @endif
    {{-- First submit button, so Enter in a field saves and never publishes. --}}
    <button name="intent" value="save" class="hidden" tabindex="-1" aria-hidden="true"></button>
    <input type="hidden" name="remove_image" :value="removeImage ? 1 : 0" value="0">
    <input type="hidden" name="ai_image" :value="aiImage" value="">
    <input type="hidden" name="type" :value="type" value="{{ $type }}">

    {{-- Status and actions --}}
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="min-w-0">
            <a href="{{ route('admin.articles.index', $type === 'video' ? ['type' => 'video'] : []) }}" class="inline-flex items-center gap-1 text-sm text-muted hover:text-ink-950"><x-icon name="chevron-left" class="size-4" /> {{ $type === 'video' ? 'Back to videos' : 'Back to articles' }}</a>
            <p class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-1 text-sm text-muted">
                <span class="{{ $article->statusBadge() }}">{{ $article->statusLabel() }}</span>
                <span>{{ $statusLine }}</span>
                @if (($notes['written_at'] ?? null) && $revisionCount <= 2)
                    · <span>Written by {{ $ai }} {{ \Illuminate\Support\Carbon::parse($notes['written_at'])->diffForHumans() }}</span>
                @endif
                @if ($article->calendar_id) · <span class="font-mono">{{ $article->calendar_id }}</span> @endif
                <span x-show="dirty" x-cloak class="font-medium text-amber-700">· You have unsaved changes</span>
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            @if ($adding)
                <a href="{{ route('admin.articles.claude', $plan ? ['plan' => $plan->id] : []) }}" class="btn-outline"><x-icon name="bot" class="size-4" /> Have {{ $ai }} write it</a>
            @else
                <a href="{{ $article->url() }}" target="_blank" rel="noopener" data-reload class="btn-outline" title="{{ $live ? 'Open the live page' : 'Shows the last saved version. Only signed-in editors can see it.' }}">
                    {{ $live ? 'View live page' : 'Preview on site' }} <x-icon name="external-link" class="size-3.5" />
                </a>
            @endif

            @if ($locked)
                <span class="text-sm text-muted">Live or scheduled: only an editor can change it.</span>
            @elseif ($live)
                @if ($canPublish)
                    <button name="intent" value="unpublish" class="btn-outline text-red-600 hover:bg-red-50" @click="confirm('Take this article off the site? It goes back to draft.') || $event.preventDefault()">Unpublish</button>
                @endif
                <button name="intent" value="save" class="btn-gold"><x-icon name="check" class="size-4" /> Update live page</button>
            @else
                <button name="intent" value="save" class="btn-outline"><x-icon name="check" class="size-4" /> Save draft</button>
                @if ($canPublish)
                    <button type="button" class="btn-outline" @click="$refs.schedule.showModal()"><x-icon name="clock" class="size-4" /> {{ $article->status === 'scheduled' ? 'Reschedule' : 'Schedule' }}</button>
                    <button name="intent" value="publish" class="btn-gold"><x-icon name="globe" class="size-4" /> Publish now</button>
                @elseif ($article->status !== 'in_review')
                    <button name="intent" value="review" class="btn-gold" title="An editor checks it, then publishes or schedules it">Send for review</button>
                @endif
            @endif
        </div>
    </div>

    @if ($adding && $plan)
        <p class="mt-3 rounded-lg border border-brand-200 bg-brand-50 px-3 py-2 text-sm text-brand-700">
            From the calendar, planned for {{ $plan->planned_for->format('l j F') }}.@if ($plan->notes) Notes: {{ $plan->notes }} @endif
        </p>
    @endif

    @if ($article->writing_status === 'failed')
        <p class="mt-3 flex items-start gap-2 rounded-lg border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-800">
            <x-icon name="triangle-alert" class="mt-0.5 size-4 shrink-0" />
            <span>{{ $ai }}’s last attempt didn’t finish: {{ $article->writing_error }} What’s below is unchanged.</span>
        </p>
    @endif

    @if ($errors->any())
        <div class="mt-3 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">
            <p class="flex items-start gap-2 font-medium"><x-icon name="triangle-alert" class="mt-0.5 size-4 shrink-0" /> Not saved. Please fix:</p>
            <ul class="mt-1 list-disc pl-10">@foreach ($errors->all() as $message) <li>{{ $message }}</li> @endforeach</ul>
        </div>
    @endif

    <div class="mt-3 grid grid-cols-1 gap-3 xl:grid-cols-[minmax(0,1fr)_22rem]">
        {{-- Article --}}
        <div class="min-w-0 space-y-3">
            {{-- Article or video. A video gets everything an article has, plus the player. --}}
            <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
                <span class="inline-flex rounded-lg border border-line bg-white p-0.5 text-sm font-medium" role="radiogroup" aria-label="What are you making?">
                    @foreach (Article::TYPES as $key => $label)
                        <button type="button" role="radio" :aria-checked="type === '{{ $key }}'" @click="type = '{{ $key }}'; dirty = true"
                            class="inline-flex h-8 items-center gap-1.5 rounded-md px-3" :class="type === '{{ $key }}' ? 'bg-court text-white' : 'text-muted hover:text-ink-950'">
                            <x-icon :name="$key === 'video' ? 'play' : 'align-left'" class="size-4" /> {{ $label }}
                        </button>
                    @endforeach
                </span>
                <span class="text-xs text-muted" x-text="type === 'video' ? 'Shown in the video hub. The writing below goes under the player.' : 'A written guide in the articles hub.'">{{ $type === 'video' ? 'Shown in the video hub. The writing below goes under the player.' : 'A written guide in the articles hub.' }}</span>
            </div>

            <section class="card p-3 sm:p-4" x-show="type === 'video'" @if ($type !== 'video') x-cloak @endif>
                <input type="hidden" name="remove_video" :value="video.removed ? 1 : 0" value="0">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="font-display text-lg leading-6 font-bold">Video</h2>
                    <span class="inline-flex rounded-lg border border-line p-0.5 text-xs font-medium" role="radiogroup" aria-label="Where the video is">
                        @foreach (Article::VIDEO_SOURCES as $key => $label)
                            <label class="cursor-pointer rounded-md px-2.5 py-1" :class="video.source === '{{ $key }}' ? 'bg-court text-white' : 'text-muted hover:text-ink-950'">
                                <input type="radio" name="video_source" value="{{ $key }}" x-model="video.source" class="sr-only" @checked($videoSource === $key)> {{ $label }}
                            </label>
                        @endforeach
                    </span>
                </div>

                <div class="mt-3 grid gap-3 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
                    <div class="space-y-2">
                        {{-- YouTube or a link --}}
                        <div x-show="video.source !== 'upload'" @if ($videoSource === 'upload') x-cloak @endif>
                            <label for="video_url" class="mb-1 block text-sm font-medium" x-text="video.source === 'youtube' ? 'YouTube link' : 'Link to the video'">{{ $videoSource === 'url' ? 'Link to the video' : 'YouTube link' }}</label>
                            <input id="video_url" name="video_url" x-model="video.url" maxlength="500" inputmode="url" autocomplete="off" class="field w-full font-mono text-xs"
                                :placeholder="video.source === 'youtube' ? 'https://www.youtube.com/watch?v=…' : 'https://…/clip.mp4 or a Vimeo link'">
                            <p class="mt-1 text-xs text-muted" x-show="! videoHint" x-text="video.source === 'youtube' ? 'A watch, share, Shorts or live link all work.' : 'A link straight to an MP4, WebM or MOV file, or a Vimeo video.'"></p>
                            <p class="mt-1 text-xs text-amber-700" x-show="videoHint" x-cloak x-text="videoHint"></p>
                        </div>

                        {{-- Upload --}}
                        <div x-show="video.source === 'upload'" @if ($videoSource !== 'upload') x-cloak @endif>
                            <p class="mb-1 text-sm font-medium">Video file</p>
                            <div class="flex flex-wrap items-center gap-2">
                                <label class="btn-outline h-8 cursor-pointer px-3 text-xs">
                                    <x-icon name="upload" class="size-3.5" />
                                    <span x-text="video.file ? 'Replace the video' : 'Choose a video'">{{ $videoFile ? 'Replace the video' : 'Choose a video' }}</span>
                                    <input type="file" name="video_file" x-ref="videoFile" accept="video/mp4,video/webm,video/quicktime,.mp4,.m4v,.webm,.mov" class="sr-only" @change="pickVideo">
                                </label>
                                <button type="button" x-show="video.file" @click="clearVideo" class="h-8 px-2 text-xs font-medium text-red-600 hover:text-red-800" @if (! $videoFile) x-cloak @endif>Remove</button>
                            </div>
                            <p class="mt-1 text-xs text-muted" x-show="video.picked" x-cloak x-text="video.picked + ' · uploads when you save'"></p>
                            <p class="mt-1 text-xs text-muted">MP4 plays everywhere. Up to {{ $videoMax }} on this server. Bigger than that, put it on YouTube.</p>
                            <p class="mt-1 rounded-md bg-amber-50 p-2 text-xs text-amber-900" x-show="video.error" x-cloak x-text="video.error"></p>
                        </div>
                        @error('video_url') <p class="text-xs text-red-600">{{ $message }}</p> @enderror
                        @error('video_file') <p class="text-xs text-red-600">{{ $message }}</p> @enderror

                        <div class="grid gap-2 sm:grid-cols-2">
                            <x-admin.input name="video_presenter" label="Presenter" :value="old('video_presenter', $article->video_presenter)" maxlength="255" placeholder="Coach name" />
                            <div>
                                <label for="guide_id" class="mb-1 block text-sm font-medium">Full guide</label>
                                <select id="guide_id" name="guide_id" class="field w-full">
                                    <option value="">None</option>
                                    @foreach ($guides as $id => $guideTitle)
                                        @continue($id === $article->id)
                                        <option value="{{ $id }}" @selected((string) old('guide_id', $article->guide_id) === (string) $id)>{{ Str::limit($guideTitle, 60) }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <div class="flex flex-wrap gap-x-4 gap-y-1 text-sm">
                            <label class="flex items-center gap-2"><input type="hidden" name="video_featured" value="0"><input type="checkbox" name="video_featured" value="1" class="size-4 accent-brand-500" @checked(old('video_featured', $article->video_featured))> Feature at the top of the hub</label>
                            <label class="flex items-center gap-2"><input type="hidden" name="video_replay" value="0"><input type="checkbox" name="video_replay" value="1" class="size-4 accent-brand-500" @checked(old('video_replay', $article->video_replay))> Event replay</label>
                        </div>
                    </div>

                    {{-- Preview --}}
                    <div class="overflow-hidden rounded-lg bg-ink-950">
                        <template x-if="type === 'video' && videoEmbed">
                            <iframe :src="videoEmbed" title="Video preview" class="aspect-video w-full" allow="encrypted-media; picture-in-picture; fullscreen" loading="lazy"></iframe>
                        </template>
                        <template x-if="type === 'video' && ! videoEmbed && videoSrc">
                            <video :src="videoSrc" controls preload="metadata" class="aspect-video w-full"></video>
                        </template>
                        <div x-show="! videoEmbed && ! videoSrc" class="grid aspect-video place-items-center p-4 text-center text-sm text-white/60">
                            <span><x-icon name="play" class="mx-auto mb-2 size-8 text-white/40" /> The video shows here.</span>
                        </div>
                    </div>
                </div>

                <details class="mt-3 border-t border-line pt-3" @if ($article->video_chapters || filled($article->video_transcript) || $errors->hasAny(['video_chapters', 'video_transcript'])) open @endif>
                    <summary class="cursor-pointer text-sm font-medium">Chapters and transcript</summary>
                    <div class="mt-2 grid gap-3 lg:grid-cols-2">
                        <div>
                            <label for="video_chapters" class="mb-1 block text-sm font-medium">Chapters</label>
                            <textarea id="video_chapters" name="video_chapters" rows="5" maxlength="5000" class="field h-auto w-full py-2 font-mono text-xs" placeholder="0:00 Introduction&#10;1:05 Soft hands">{{ old('video_chapters', $article->chapterText()) }}</textarea>
                            <p class="mt-1 text-xs text-muted">One a line: the time, then the title. Viewers jump to them.</p>
                        </div>
                        <div>
                            <label for="video_transcript" class="mb-1 block text-sm font-medium">Transcript</label>
                            <textarea id="video_transcript" name="video_transcript" rows="5" maxlength="100000" class="field h-auto w-full py-2 text-xs" placeholder="Paste what's said in the video">{{ old('video_transcript', $article->video_transcript) }}</textarea>
                            <p class="mt-1 text-xs text-muted">Helps people who can’t play sound, and search engines.</p>
                        </div>
                    </div>
                </details>
            </section>

            <section class="card">
                {{-- Sticky toolbar. No overflow-hidden on the card or it won't stick. --}}
                <div class="sticky top-14 z-10 flex flex-wrap items-center gap-1 rounded-t-xl border-b border-line bg-white px-2 py-1.5" x-show="ready" x-cloak role="toolbar" aria-label="Formatting">
                    <template x-if="mode === 'visual'">
                        {{-- min-w-0 lets the buttons wrap on phones instead of widening the card. --}}
                        <div class="flex w-full min-w-0 flex-wrap items-center gap-1 sm:w-auto sm:flex-1">
                            @foreach ($tools as $tool)
                                @if ($tool === null)
                                    <span class="mx-1 h-5 w-px bg-slate-200"></span>
                                @else
                                    <button type="button" @click="run('{{ $tool[0] }}')" title="{{ $tool[1] }}" aria-label="{{ $tool[1] }}"
                                        class="h-7 min-w-7 rounded-md px-1.5 text-sm text-navy hover:bg-slate-100 {{ $tool[3] ?? '' }}"
                                        :class="active.{{ $tool[0] }} && 'bg-brand-100 text-ink-950'" :aria-pressed="active.{{ $tool[0] }} ? 'true' : 'false'">{{ $tool[2] }}</button>
                                @endif
                            @endforeach
                            <span class="mx-1 h-5 w-px bg-slate-200"></span>
                            <button type="button" @click="run('table')" title="Insert a table" class="h-7 rounded-md px-1.5 text-sm text-navy hover:bg-slate-100" :class="active.table && 'bg-brand-100 text-ink-950'">Table</button>
                            <button type="button" @click="link()" title="Add or change a link" class="inline-flex h-7 items-center gap-1 rounded-md px-1.5 text-sm text-navy hover:bg-slate-100" :class="active.link && 'bg-brand-100 text-ink-950'"><x-icon name="link" class="size-4" /> Link</button>
                            <label class="inline-flex h-7 cursor-pointer items-center gap-1 rounded-md px-1.5 text-sm text-navy hover:bg-slate-100" title="Upload images, or drag them into the article">
                                <x-icon name="image" class="size-4" /> Image
                                <input type="file" accept="image/png,image/jpeg,image/webp,image/gif" multiple class="sr-only" @change="pickImages">
                            </label>
                            <button type="button" @click="youtube()" title="Add a YouTube video from its link or embed code" class="inline-flex h-7 items-center gap-1 rounded-md px-1.5 text-sm text-navy hover:bg-slate-100"><x-icon name="play" class="size-4" /> YouTube</button>
                            <div class="relative" @click.outside="picker = false">
                                <button type="button" @click="picker = ! picker" :aria-expanded="picker" class="inline-flex h-7 items-center gap-1 rounded-md px-1.5 text-sm text-navy hover:bg-slate-100"><x-icon name="code" class="size-4" /> Shortcode <x-icon name="chevron-down" class="size-3" /></button>
                                <div x-show="picker" x-cloak class="card absolute left-0 z-20 mt-1 max-h-96 w-80 overflow-y-auto p-1.5">
                                    @foreach ($shortcodes as $name => $code)
                                        @php($on = \App\Support\Articles\Shortcodes::isOn($name))
                                        <button type="button" @click="insert(@js($code['insert']))" class="block w-full rounded-lg px-2.5 py-2 text-left hover:bg-surface">
                                            <span class="flex items-center justify-between gap-2 text-sm font-medium">{{ $code['label'] }}
                                                @unless ($on) <span class="badge-muted">{{ $code['built'] ? 'Off' : 'Coming soon' }}</span> @endunless
                                            </span>
                                            <span class="block font-mono text-[11px] text-muted">{{ $code['insert'] }}</span>
                                            <span class="block text-xs text-muted">{{ $code['about'] }}{{ $on ? '' : ' Shows a waitlist card for now.' }}</span>
                                        </button>
                                    @endforeach
                                </div>
                            </div>
                            <span class="mx-1 h-5 w-px bg-slate-200"></span>
                            <button type="button" @click="run('undo')" title="Undo" aria-label="Undo" class="grid size-7 place-items-center rounded-md text-navy hover:bg-slate-100"><x-icon name="rotate-ccw" class="size-4" /></button>
                            <button type="button" @click="run('redo')" title="Redo" aria-label="Redo" class="grid size-7 place-items-center rounded-md text-navy hover:bg-slate-100"><x-icon name="rotate-ccw" class="size-4 -scale-x-100" /></button>
                        </div>
                    </template>
                    <span class="ml-auto flex items-center gap-2">
                        <span class="text-xs text-muted tabular-nums" x-show="mode === 'visual'" x-text="words.toLocaleString() + (words === 1 ? ' word' : ' words')"></span>
                        <span class="inline-flex rounded-lg border border-line p-0.5 text-xs font-medium" role="group" aria-label="Editor view">
                            <button type="button" class="rounded-md px-2 py-1" :class="mode === 'visual' ? 'bg-court text-white' : 'text-muted'" @click="mode === 'html' && toggleMode()">Visual</button>
                            <button type="button" class="rounded-md px-2 py-1" :class="mode === 'html' ? 'bg-court text-white' : 'text-muted'" @click="mode === 'visual' && toggleMode()">HTML</button>
                        </span>
                    </span>
                </div>

                {{-- Table tools, while the cursor is in a table --}}
                <div x-show="ready && mode === 'visual' && active.table" x-cloak class="flex flex-wrap items-center gap-1 border-b border-line bg-surface px-2 py-1 text-xs">
                    <span class="mr-1 font-medium text-muted">Table:</span>
                    @foreach (['rowAfter' => 'Add row', 'columnAfter' => 'Add column', 'headerRow' => 'Header row on/off', 'deleteRow' => 'Delete row', 'deleteColumn' => 'Delete column', 'deleteTable' => 'Delete table'] as $command => $label)
                        <button type="button" @click="run('{{ $command }}')" @class(['rounded px-1.5 py-1 hover:bg-white', 'text-red-600' => str_starts_with($command, 'delete')])>{{ $label }}</button>
                    @endforeach
                </div>

                <div class="px-4 pt-4 sm:px-4">
                    <p class="text-xs text-muted"><span x-text="type === 'video' ? 'Videos' : 'University'">{{ $type === 'video' ? 'Videos' : 'University' }}</span>{{ $article->category ? ' / '.$article->category->name : '' }}</p>
                    <label for="title" class="sr-only">Title (H1)</label>
                    <textarea id="title" name="title" x-model="title" required maxlength="255" rows="1" placeholder="Title (H1), in sentence case"
                        @input="$el.style.height = 'auto'; $el.style.height = $el.scrollHeight + 'px'" x-init="$nextTick(() => { $el.style.height = $el.scrollHeight + 'px' })"
                        class="mt-1 w-full resize-none overflow-hidden border-0 bg-transparent p-0 text-3xl leading-tight font-bold tracking-tight placeholder:text-slate-300 focus:ring-0 focus:outline-none">{{ old('title', $article->title) }}</textarea>

                    <label for="key_answer" class="mt-3 block text-xs font-semibold tracking-wide text-muted uppercase">Key answer <span class="font-normal normal-case">· 2 to 3 sentences at the top, used for Google’s featured snippets</span></label>
                    <textarea id="key_answer" name="key_answer" rows="3" maxlength="1000" placeholder="Answer the title in two or three sentences."
                        class="field mt-1 h-auto w-full border-l-4 border-l-brand-500 bg-brand-50/50 py-2 text-base">{{ old('key_answer', $article->key_answer) }}</textarea>
                </div>

                <div x-ref="editor" x-show="ready && mode === 'visual'" x-cloak class="mt-2"></div>

                <div x-show="mode === 'html'" x-cloak class="px-4 pb-4 sm:px-4">
                    <p class="mb-1 text-xs text-muted">The article as HTML. Paste embed code here, or check the markup. Only safe tags are kept when you save.</p>
                    <textarea x-ref="source" x-model="html" rows="24" spellcheck="false" class="field h-auto w-full py-2 font-mono text-xs" aria-label="Article HTML"></textarea>
                </div>

                {{-- This is what gets submitted. Only visible if the editor fails to load. --}}
                <label for="body" class="sr-only">Article body</label>
                <textarea id="body" name="body" x-ref="body" x-show="! ready" rows="18" class="block w-full rounded-xl border-0 p-4 font-mono text-xs focus:ring-0 focus:outline-none" placeholder="Loading the editor…">{{ old('body', $article->body) }}</textarea>
            </section>
            @error('body') <p class="text-sm text-red-600">{{ $message }}</p> @enderror

            {{-- FAQ (an accordion on the page, plus FAQ schema) --}}
            <section class="card p-3 sm:p-4">
                <div class="flex items-center justify-between gap-2">
                    <h2 class="font-display text-lg leading-6 font-bold">Questions people ask <span class="font-normal text-muted">(FAQ)</span></h2>
                    <button type="button" class="btn-outline h-7 px-2.5 text-xs" @click="addFaq()"><x-icon name="plus" class="size-3.5" /> Add a question</button>
                </div>
                <p class="mt-0.5 text-xs text-muted">Shown near the end of the article as questions that open and close.</p>
                <div class="mt-3 space-y-2">
                    <template x-for="(item, i) in faq" :key="i">
                        <div class="rounded-lg border border-line p-3">
                            <div class="flex items-start gap-2">
                                <span class="mt-1.5 w-5 shrink-0 text-xs font-semibold text-line-strong" x-text="i + 1"></span>
                                <div class="min-w-0 flex-1 space-y-2">
                                    <input :name="`faq[${i}][question]`" x-model="item.question" maxlength="300" placeholder="Question" class="field w-full font-medium" :aria-label="`Question ${i + 1}`">
                                    <textarea :name="`faq[${i}][answer]`" x-model="item.answer" rows="2" maxlength="3000" placeholder="Answer, in one to three sentences" class="field h-auto w-full py-2" :aria-label="`Answer ${i + 1}`"></textarea>
                                </div>
                                <div class="flex shrink-0 flex-col">
                                    <button type="button" @click="move('faq', i, -1)" class="grid size-7 place-items-center text-line-strong hover:text-ink-950" title="Move up" aria-label="Move up"><x-icon name="chevron-down" class="size-4 rotate-180" /></button>
                                    <button type="button" @click="move('faq', i, 1)" class="grid size-7 place-items-center text-line-strong hover:text-ink-950" title="Move down" aria-label="Move down"><x-icon name="chevron-down" class="size-4" /></button>
                                    <button type="button" @click="remove('faq', i)" class="icon-btn-delete size-7" title="Remove" aria-label="Remove this question"><x-icon name="trash" class="size-4" /></button>
                                </div>
                            </div>
                        </div>
                    </template>
                    <p x-show="! faq.length" class="text-sm text-muted">No questions yet.</p>
                </div>
            </section>

            {{-- Sources --}}
            <section class="card p-3 sm:p-4">
                <div class="flex items-center justify-between gap-2">
                    <h2 class="font-display text-lg leading-6 font-bold">Sources</h2>
                    <button type="button" class="btn-outline h-7 px-2.5 text-xs" @click="addSource()"><x-icon name="plus" class="size-3.5" /> Add a source</button>
                </div>
                <p class="mt-0.5 text-xs text-muted">Everything the article relies on, listed at the end with links.</p>
                <div class="mt-3 space-y-2">
                    <template x-for="(item, i) in sources" :key="i">
                        <div class="flex flex-col gap-2 sm:flex-row sm:items-center">
                            <input :name="`sources[${i}][title]`" x-model="item.title" maxlength="300" placeholder="Title of the source" class="field min-w-0 flex-1" :aria-label="`Source ${i + 1} title`">
                            <input :name="`sources[${i}][url]`" x-model="item.url" type="url" maxlength="500" placeholder="https://" class="field min-w-0 flex-1 font-mono text-xs" :aria-label="`Source ${i + 1} link`">
                            <button type="button" @click="remove('sources', i)" class="icon-btn-delete shrink-0" title="Remove" aria-label="Remove this source"><x-icon name="trash" class="size-4" /></button>
                        </div>
                    </template>
                    <p x-show="! sources.length" class="text-sm text-muted">No sources yet.</p>
                </div>
            </section>

            <section class="card p-3 sm:p-4">
                <label for="excerpt" class="mb-1 flex items-baseline justify-between gap-2 text-sm font-semibold">Card summary <span class="text-xs font-normal text-line-strong">Optional</span></label>
                <textarea id="excerpt" name="excerpt" rows="2" maxlength="500" class="field h-auto w-full py-2" placeholder="One sentence for article cards. The key answer is used when this is blank.">{{ old('excerpt', $article->excerpt) }}</textarea>
            </section>
        </div>

        {{-- Page settings and checks --}}
        <aside class="space-y-3">
            @unless ($adding)
                <section class="card p-4">
                    <h2 class="font-display text-lg leading-6 font-bold">Checks before publishing</h2>
                    <ul class="mt-2 space-y-1.5 text-sm">
                        @foreach ($checks as $check)
                            <li class="flex items-start justify-between gap-2">
                                <span>{{ $check['label'] }}</span>
                                <span class="{{ $check['pass'] ? 'badge-success' : 'badge-pending' }} shrink-0">{{ $check['pass'] ? 'Pass' : 'Check' }}</span>
                            </li>
                        @endforeach
                    </ul>
                    <p class="mt-2 text-xs text-muted">Worked out from the last save. None of them stop you publishing.</p>
                </section>
            @endunless

            @if (! empty($notes['facts']) || ! empty($notes['images']))
                <section class="card p-4" x-data="{ open: true }">
                    <button type="button" class="flex w-full items-center justify-between text-sm font-semibold" @click="open = ! open" :aria-expanded="open">
                        <span class="inline-flex items-center gap-2"><x-icon name="bot" class="size-4 text-muted" /> From {{ $ai }}</span>
                        <x-icon name="chevron-down" class="size-4 text-muted transition" ::class="open && 'rotate-180'" />
                    </button>
                    <div x-show="open" class="mt-2 space-y-3 text-sm">
                        @if (! empty($notes['facts']))
                            <div>
                                <p class="font-medium">Facts to check</p>
                                <ul class="mt-1 list-disc space-y-1 pl-5 text-navy">@foreach ($notes['facts'] as $fact) <li>{{ $fact }}</li> @endforeach</ul>
                            </div>
                        @endif
                        @if (! empty($notes['images']))
                            <div>
                                <p class="font-medium">Images needed</p>
                                <ul class="mt-1 list-disc space-y-1 pl-5 text-navy">
                                    @foreach ($notes['images'] as $image)
                                        <li>{{ $image['brief'] ?? '' }}@if (filled($image['alt'] ?? null)) <span class="block text-xs text-muted">Alt text: {{ $image['alt'] }}</span> @endif</li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif
                        @if (! empty($notes['model'])) <p class="text-xs text-muted">Written with {{ $notes['model'] }}.</p> @endif
                    </div>
                </section>
            @endif

            <section class="card space-y-3 p-4">
                <h2 class="font-display text-lg leading-6 font-bold">Page settings</h2>

                <div>
                    <label for="slug" class="mb-1 block text-sm font-medium">URL</label>
                    <div class="flex items-center gap-1 text-xs">
                        <span class="font-mono text-muted" x-text="type === 'video' ? @js($videoPrefix) : @js(\App\Support\Articles\Studio::articlePrefix())">{{ $type === 'video' ? $videoPrefix : \App\Support\Articles\Studio::articlePrefix() }}</span>
                        <input id="slug" name="slug" value="{{ old('slug', $article->slug) }}" maxlength="120" @readonly($slugLocked) placeholder="made-from-the-title"
                            class="field h-7 min-w-0 flex-1 font-mono text-xs read-only:bg-surface read-only:text-muted">
                    </div>
                    <p class="mt-1 text-xs text-muted">
                        {{ $slugLocked ? 'Locked. Published URLs never change.' : 'Locked forever once published.' }}
                        @if ($linkedFrom) Linked from {{ $linkedFrom }} {{ str('article')->plural($linkedFrom) }}. @endif
                    </p>
                </div>

                <div>
                    <x-admin.input name="meta_title" label="Meta title" x-model="metaTitle" :maxlength="Article::META_TITLE_MAX" :placeholder="$article->title ?: 'Uses the title when blank'" />
                    <p class="mt-0.5 text-right text-xs" :class="(metaTitle || title).length > {{ Article::META_TITLE_MAX }} ? 'text-red-600' : 'text-line-strong'"
                        x-text="(metaTitle || title).length + ' of {{ Article::META_TITLE_MAX }} characters' + (metaTitle ? '' : ' (the title)')"></p>
                </div>
                <div>
                    <label for="meta_description" class="mb-1 block text-sm font-medium">Meta description</label>
                    <textarea id="meta_description" name="meta_description" rows="3" maxlength="{{ Article::META_DESCRIPTION_MAX }}" x-model="metaText" class="field h-auto w-full py-2"></textarea>
                    <p class="mt-0.5 text-right text-xs text-line-strong" x-text="metaText.length + ' of {{ Article::META_DESCRIPTION_MAX }} characters'"></p>
                </div>
                <div class="rounded-lg border border-line bg-white p-3" aria-hidden="true">
                    <p class="truncate text-xs text-muted">{{ url('/') }}<span x-text="type === 'video' ? @js($videoPrefix) : @js(\App\Support\Articles\Studio::articlePrefix())">{{ $type === 'video' ? $videoPrefix : \App\Support\Articles\Studio::articlePrefix() }}</span>{{ $article->slug ?: '…' }}</p>
                    <p class="truncate text-base leading-snug text-[#1a0dab]" x-text="metaTitle || title || 'Title'"></p>
                    <p class="line-clamp-2 text-xs text-muted" x-text="metaText || 'The key answer is used when this is blank.'"></p>
                </div>
            </section>

            <section class="card space-y-3 p-4">
                <div>
                    <div class="mb-1 flex items-center justify-between gap-2">
                        <label for="article_category_id" class="text-sm font-medium">Category <span class="font-normal text-muted">(main)</span></label>
                        <a href="{{ route('admin.articles.categories') }}" class="text-xs font-medium text-brand-600 hover:underline">Manage</a>
                    </div>
                    <select id="article_category_id" name="article_category_id" class="field w-full">
                        <option value="">No category</option>
                        @foreach ($categories as $category)
                            <option value="{{ $category->id }}" @selected((string) old('article_category_id', $article->article_category_id) === (string) $category->id)>{{ $category->depth ? '— ' : '' }}{{ $category->name }}{{ $category->isOn() ? '' : ' (disabled)' }}</option>
                        @endforeach
                    </select>
                </div>
                <details @if ($chosenExtra->isNotEmpty()) open @endif>
                    <summary class="cursor-pointer text-sm font-medium text-brand-600">+ Also show in other categories{{ $chosenExtra->isNotEmpty() ? ' ('.$chosenExtra->count().')' : '' }}</summary>
                    <ul class="mt-2 max-h-40 space-y-0.5 overflow-y-auto">
                        @foreach ($categories as $category)
                            <li style="padding-left: {{ $category->depth * 1.1 }}rem">
                                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="extra_categories[]" value="{{ $category->id }}" class="size-4 accent-brand-500" @checked($chosenExtra->contains($category->id))> {{ $category->name }}</label>
                            </li>
                        @endforeach
                    </ul>
                </details>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label for="level" class="mb-1 block text-sm font-medium">Level</label>
                        <select id="level" name="level" class="field w-full">
                            <option value="">Not set</option>
                            @foreach (Article::LEVELS as $key => [$label])
                                <option value="{{ $key }}" @selected(old('level', $article->level) === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="format" class="mb-1 block text-sm font-medium">Format</label>
                        <input id="format" name="format" list="formats" value="{{ old('format', $article->format) }}" maxlength="40" class="field w-full" placeholder="Guide">
                        <datalist id="formats">@foreach (Article::FORMATS as $format) <option value="{{ $format }}"> @endforeach</datalist>
                    </div>
                    <div>
                        <label for="author_id" class="mb-1 block text-sm font-medium">Author</label>
                        <select id="author_id" name="author_id" class="field w-full">
                            @foreach ($authors as $author)
                                <option value="{{ $author->id }}" @selected((string) old('author_id', $article->author_id) === (string) $author->id)>{{ $author->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="calendar_id" class="mb-1 block text-sm font-medium">Calendar ID</label>
                        <input id="calendar_id" name="calendar_id" value="{{ old('calendar_id', $article->calendar_id) }}" maxlength="12" class="field w-full font-mono" placeholder="ED-001">
                    </div>
                </div>

                <details @if ($article->primary_keyword) open @endif>
                    <summary class="cursor-pointer text-sm font-medium">Keywords</summary>
                    <div class="mt-2 space-y-2">
                        <x-admin.input name="primary_keyword" label="Primary keyword" :value="old('primary_keyword', $article->primary_keyword)" maxlength="150" />
                        <div>
                            <label for="secondary_keywords" class="mb-1 block text-sm font-medium">Secondary keywords</label>
                            <textarea id="secondary_keywords" name="secondary_keywords" rows="2" maxlength="2000" class="field h-auto w-full py-2" placeholder="Separate with semicolons">{{ old('secondary_keywords', $article->secondary_keywords) }}</textarea>
                        </div>
                    </div>
                </details>
            </section>

            <section class="card p-4">
                <div class="mb-2 flex items-center justify-between gap-2">
                    <h2 class="font-display text-lg leading-6 font-bold">Tags</h2>
                    <a href="{{ route('admin.articles.tags') }}" class="text-xs font-medium text-brand-600 hover:underline">Manage</a>
                </div>
                @if ($chosenTags->isNotEmpty())
                    <p class="mb-2 flex flex-wrap gap-1">
                        @foreach ($tags->whereIn('id', $chosenTags) as $tag) <span class="badge-muted">{{ $tag->label() }}</span> @endforeach
                    </p>
                @endif
                @if ($tags->isEmpty())
                    <p class="text-sm text-muted">No tags yet. Add some under Articles › Tags.</p>
                @else
                    <input type="search" x-model="tagFilter" @input.stop @change.stop placeholder="Find a tag" aria-label="Find a tag" class="field mb-2 w-full">
                    <div class="max-h-72 space-y-2 overflow-y-auto">
                        @foreach (ArticleTag::GROUPS as $group => [$groupLabel])
                            @continue(! $tagGroups->has($group))
                            <div x-show="{{ $tagGroups[$group]->map(fn ($tag) => 'tagMatches('.Js::from($tag->path).')')->implode(' || ') }}">
                                <p class="text-xs font-semibold tracking-wide text-muted uppercase">{{ $groupLabel }}</p>
                                <ul class="mt-0.5 space-y-0.5">
                                    @foreach ($tagGroups[$group] as $tag)
                                        <li x-show="tagMatches(@js($tag->path))" style="padding-left: {{ $tag->depth * 1.1 }}rem">
                                            <label class="flex cursor-pointer items-center gap-2 rounded px-1 py-0.5 text-sm hover:bg-surface">
                                                <input type="checkbox" name="tags[]" value="{{ $tag->id }}" class="size-4 accent-brand-500" @checked($chosenTags->contains($tag->id))>
                                                {{ $tag->name }}
                                            </label>
                                        </li>
                                    @endforeach
                                </ul>
                            </div>
                        @endforeach
                    </div>
                @endif
            </section>

            <section class="card p-4">
                <h2 class="mb-2 font-display text-lg leading-6 font-bold">Featured image</h2>
                <img x-show="image" :src="image" alt="" class="mb-2 aspect-[1200/630] w-full rounded-lg object-cover" @if (! $article->imageUrl()) x-cloak @endif src="{{ $article->imageUrl() }}">
                <div class="flex items-center gap-2">
                    <label class="btn-outline h-7 cursor-pointer px-2.5 text-xs">
                        <x-icon name="upload" class="size-3.5" />
                        <span x-text="image ? 'Replace' : 'Choose an image'">Choose an image</span>
                        <input type="file" name="featured_image" x-ref="image" accept="image/png,image/jpeg,image/webp" class="sr-only" @change="pickImage">
                    </label>
                    <button type="button" x-show="image" @click="clearImage" class="h-7 px-2 text-xs font-medium text-red-600 hover:text-red-800" @if (! $article->imageUrl()) x-cloak @endif>Remove</button>
                </div>
                <div class="mt-2" x-show="image" @if (! $article->imageUrl()) x-cloak @endif>
                    <x-admin.input name="featured_image_alt" label="Alt text" :value="old('featured_image_alt', $article->featured_image_alt)" maxlength="200" placeholder="What the image shows" hint="Required. Read out to people who can’t see the image." />
                    <label for="featured_image_credit" class="mt-2 mb-1 flex items-baseline justify-between text-sm font-medium">Credit <span class="text-xs font-normal text-line-strong">Shown under the image</span></label>
                    <input id="featured_image_credit" name="featured_image_credit" x-model="credit" maxlength="300" class="field w-full text-sm" placeholder="Photo: name, licence">
                    @error('featured_image_credit') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>

                {{-- Let the AI read the article and make or find the image. --}}
                <div class="mt-3 border-t border-line pt-3">
                    @if ($adding)
                        <p class="text-xs text-muted">Save the article once, then the AI can read it and make or find an image.</p>
                    @else
                        <div class="flex flex-wrap gap-2">
                            <button type="button" class="btn-outline h-7 px-2.5 text-xs" @click="generateImage" :disabled="imageBusy !== ''">
                                <x-icon name="image" class="size-3.5" />
                                <span x-text="imageBusy === 'generate' ? 'Gemini is drawing…' : 'Generate with Gemini'">Generate with Gemini</span>
                            </button>
                            <button type="button" class="btn-outline h-7 px-2.5 text-xs" @click="findPhotos()" :disabled="imageBusy !== ''">
                                <x-icon name="search" class="size-3.5" />
                                <span x-text="imageBusy === 'search' ? 'Searching…' : 'Find a photo'">Find a photo</span>
                            </button>
                        </div>
                        <p class="mt-1 text-xs text-muted">The AI reads the article first. Saving the article keeps the image.</p>
                        <p x-show="imageError" x-cloak x-text="imageError" class="mt-2 rounded-md bg-amber-50 p-2 text-xs text-amber-900"></p>

                        <div x-show="photos !== null" x-cloak class="mt-2 space-y-2">
                            <div class="flex gap-1.5">
                                <input x-model="photoSearch" @keydown.enter.prevent="findPhotos(photoSearch)" class="field h-7 min-w-0 flex-1 text-xs" aria-label="Search words" maxlength="80">
                                <button type="button" class="btn-outline h-7 px-2 text-xs" @click="findPhotos(photoSearch)" :disabled="imageBusy !== ''">Search</button>
                                <button type="button" class="h-7 px-1.5 text-xs text-muted hover:text-ink-950" @click="photos = null" aria-label="Close the photo results">✕</button>
                            </div>
                            <p x-show="photos && ! photos.length" class="text-xs text-muted">No photos found. Try other words.</p>
                            <div class="grid grid-cols-2 gap-1.5">
                                <template x-for="photo in photos ?? []" :key="photo.id">
                                    <button type="button" @click="pickPhoto(photo)" :disabled="imageBusy !== ''" :title="photo.credit"
                                        class="relative overflow-hidden rounded-md bg-surface ring-brand-500 hover:ring-2 disabled:opacity-60">
                                        {{-- A preview the source won't serve would leave a blank tile, so hide that photo. --}}
                                        <img :src="photo.thumb" :alt="photo.title" loading="lazy" class="aspect-video w-full object-cover"
                                            x-on:error="$el.closest('button').classList.add('hidden')">
                                        <span x-show="imageBusy === photo.id" class="absolute inset-0 grid place-items-center bg-white/75 text-xs font-medium">Saving…</span>
                                    </button>
                                </template>
                            </div>
                            <p class="text-xs text-muted">Openly licensed photos from Openverse that allow commercial use. The credit the licence asks for is filled in and shown under the photo.</p>
                        </div>
                    @endif
                </div>
                <p class="mt-1 text-xs text-muted">Saved as WebP, with a 1200 × 630 crop for sharing.</p>
                @error('featured_image') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
            </section>

            @unless ($adding)
                <section class="card space-y-2 p-4 text-sm">
                    <a href="{{ route('admin.articles.revisions', $article) }}" class="flex items-center justify-between gap-2 font-semibold hover:text-brand-600">
                        <span class="inline-flex items-center gap-2"><x-icon name="clock" class="size-4 text-muted" /> Revision history</span>
                        <span class="text-xs font-normal text-muted">{{ $revisionCount }} saved {{ str('version')->plural($revisionCount) }} <x-icon name="chevron-right" class="inline size-3.5" /></span>
                    </a>
                    @can('articles.update')
                        <button type="button" class="flex items-center gap-2 font-semibold hover:text-brand-600" @click="$dispatch('write-again')"><x-icon name="bot" class="size-4 text-muted" /> {{ $article->brief ? 'Write again with '.$ai : 'Ask '.$ai.' for a draft' }}</button>
                    @endcan
                    @can('articles.delete')
                        <button form="delete-article" class="flex items-center gap-2 font-semibold text-red-600 hover:text-red-800"
                            @click="confirm(@js("Move “{$article->title}” to the bin?".($live ? ' It is live and will disappear from the site.' : ''))) || $event.preventDefault()">
                            <x-icon name="trash" class="size-4" /> Move to bin
                        </button>
                    @endcan
                </section>
            @endunless
        </aside>
    </div>

    <div class="mt-3" @if ($locked) hidden @endif>
        <x-admin.form-actions>
            <button name="intent" value="save" class="btn-gold"><x-icon name="check" class="size-4" /> {{ $live ? 'Update live page' : 'Save draft' }}</button>
        </x-admin.form-actions>
    </div>

    {{-- Schedule: a date and time, or the launch batch --}}
    @if ($canPublish && ! $live)
        <dialog x-ref="schedule" class="m-auto w-[min(28rem,calc(100vw-2rem))] rounded-xl p-0 shadow-2xl backdrop:bg-ink-950/50">
            <div class="space-y-3 p-5" x-data="{ batch: {{ old('launch_batch', $article->launch_batch) ? 'true' : 'false' }} }">
                <div class="flex items-center justify-between">
                    <h2 class="font-display text-lg leading-6 font-bold">Schedule this article</h2>
                    <button type="button" class="grid size-8 place-items-center rounded-lg hover:bg-slate-100" @click="$el.closest('dialog').close()" aria-label="Close"><x-icon name="x" class="size-4" /></button>
                </div>
                <div :class="batch && 'opacity-40'">
                    <label for="publish_at" class="mb-1 block text-sm font-medium">Date and time</label>
                    <input id="publish_at" name="publish_at" type="datetime-local" value="{{ $publishAt }}" class="field w-full" :disabled="batch">
                    <p class="mt-1 text-xs text-muted">{{ str_replace('_', ' ', config('app.timezone')) }} time. It goes live on its own at this time.</p>
                    @error('publish_at') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>
                <label class="flex items-start gap-2 text-sm">
                    <input type="hidden" name="launch_batch" value="0">
                    <input type="checkbox" name="launch_batch" value="1" x-model="batch" class="mt-0.5 size-4 accent-brand-500">
                    <span>Add to the launch batch instead (goes live with the site{{ $launchAt ? ', '.$launchAt->format('D j M, g:i a') : '; the launch date isn’t set yet' }})</span>
                </label>
                <div class="flex justify-end gap-2">
                    <button type="button" class="btn-outline" @click="$el.closest('dialog').close()">Cancel</button>
                    <button name="intent" value="schedule" class="btn-gold"><x-icon name="clock" class="size-4" /> <span x-text="batch ? 'Add to launch batch' : 'Schedule'">Schedule</span></button>
                </div>
            </div>
        </dialog>
    @endif
</form>

@unless ($adding)
    @can('articles.delete')
        <form id="delete-article" method="POST" action="{{ route('admin.articles.destroy', $article) }}">
            @csrf
            @method('DELETE')
        </form>
    @endcan

    {{-- Outside the article form: it sends the brief, not the article. --}}
    @can('articles.update')
        <form id="write-again" method="POST" action="{{ route('admin.articles.brief', $article) }}" class="card mt-3 scroll-mt-20 p-3 sm:p-4" @write-again.window="open = true; $nextTick(() => $el.scrollIntoView({ behavior: 'smooth' }))" x-data="{ open: {{ $errors->hasAny(['topic', 'sources.*', 'instructions', 'pasted']) ? 'true' : 'false' }} }"
            @submit="{{ filled($article->body) ? 'confirm('.Js::from('Replace the article with a new draft from '.$ai.'? The current version is kept in the revision history.').') || $event.preventDefault()' : '' }}">
            @csrf
            @method('PUT')
            <button type="button" class="flex w-full items-center justify-between gap-2 text-left" @click="open = ! open" :aria-expanded="open">
                <span>
                    <span class="flex items-center gap-2 text-sm font-semibold"><x-icon name="bot" class="size-4 text-muted" /> {{ $article->brief ? 'Write again with '.$ai : 'Ask '.$ai.' for a draft' }}</span>
                    <span class="text-xs text-muted">{{ $article->brief ? 'Change the brief and get a fresh draft. The current version stays in the revision history.' : 'Give '.$ai.' a title, sources and instructions, and it writes this article.' }}</span>
                </span>
                <x-icon name="chevron-down" class="size-4 shrink-0 text-muted transition" ::class="open && 'rotate-180'" />
            </button>
            <div x-show="open" x-cloak class="mt-4 space-y-3">
                @include('admin.articles.partials.brief-fields', ['brief' => $article->brief ?? ['topic' => $article->title, 'primary_keyword' => $article->primary_keyword, 'secondary_keywords' => $article->secondary_keywords]])
                <button class="btn-gold" @disabled(! $aiReady)><x-icon name="bot" class="size-4" /> {{ filled($article->body) ? 'Write a new draft' : 'Write the draft' }}</button>
                @unless ($aiReady) <p class="text-xs text-amber-700">{{ $ai }} isn’t connected. Add the API key in System Settings › AI for writing articles.</p> @endunless
            </div>
        </form>
    @endcan
@endunless
