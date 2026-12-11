<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Article;
use App\Models\ArticleCategory;
use App\Models\ArticleRevision;
use App\Models\ArticleTag;
use App\Models\EditorialPlan;
use App\Models\User;
use App\Support\Articles\DraftWriter;
use App\Support\Articles\Html;
use App\Support\Articles\Images;
use App\Support\Articles\Shortcodes;
use App\Support\Articles\Studio;
use App\Support\Articles\Videos;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Writers save and send for review; publishing, scheduling and the bin need articles.publish/delete. */
class ArticleController extends Controller implements HasMiddleware
{
    /** Library tabs => label. "bin" lists deleted articles. */
    private const TABS = ['' => 'All', 'draft' => 'Drafts', 'in_review' => 'In review', 'scheduled' => 'Scheduled', 'published' => 'Published', 'bin' => 'Bin'];

    public static function middleware(): array
    {
        return [
            new Middleware('permission:articles.view', only: ['index', 'revisions']),
            new Middleware('permission:articles.create', only: ['create', 'store', 'claude', 'storeBrief']),
            new Middleware('permission:articles.update', only: ['edit', 'update', 'brief', 'write', 'restore']),
            new Middleware('permission:articles.delete', only: ['destroy']),
        ];
    }

    public function index(Request $request): View
    {
        Article::publishDue();

        $filters = [
            'type' => array_key_exists((string) $request->query('type'), Article::TYPES) ? (string) $request->query('type') : null,
            'status' => array_key_exists((string) $request->query('status'), self::TABS) ? (string) $request->query('status') : '',
            'search' => trim((string) $request->query('search')) ?: null,
            'category' => $request->integer('category') ?: null,
            'tag' => $request->integer('tag') ?: null,
            'level' => array_key_exists((string) $request->query('level'), Article::LEVELS) ? $request->query('level') : null,
        ];

        $articles = $this->filtered($filters)
            ->with(['category', 'author', 'tags'])
            // Newest first by the date in the Date column (Article::dateLabel): the publish date
            // for published and scheduled articles, the last edit otherwise, binning date in the bin.
            ->when(
                $filters['status'] === 'bin',
                fn (Builder $query) => $query->orderByDesc('deleted_at'),
                fn (Builder $query) => $query->orderByRaw("case when status in ('published', 'scheduled') and published_at is not null then published_at else updated_at end desc"),
            )
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        // The tabs count what's on screen: only videos when the list is showing videos.
        $counts = Article::query()->when($filters['type'], fn ($query, $type) => $query->where('type', $type))
            ->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return view('admin.articles.index', [
            'articles' => $articles,
            'filters' => $filters,
            'tabs' => collect(self::TABS)->map(fn (string $label, string $key) => [$label, match ($key) {
                '' => $counts->sum(),
                'bin' => Article::onlyTrashed()->when($filters['type'], fn ($query, $type) => $query->where('type', $type))->count(),
                default => $counts[$key] ?? 0,
            }]),
            'categories' => ArticleCategory::ordered(),
            'tags' => ArticleTag::tree(),
            'launch' => ['count' => Article::where('launch_batch', true)->where('status', 'scheduled')->count(), 'at' => Studio::launchAt()],
        ]);
    }

    public function create(Request $request): View
    {
        $plan = $this->openPlan($request);

        return view('admin.articles.edit', [
            // "New video" opens the same editor with Video already chosen.
            'article' => new Article([
                'status' => 'draft', 'title' => $plan?->topic, 'article_category_id' => $plan?->article_category_id, 'author_id' => $request->user()->id,
                'type' => $request->query('type') === 'video' ? 'video' : 'text', 'video_source' => 'youtube',
            ]),
            'plan' => $plan,
            ...$this->editorData(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        return $this->save($request, new Article(['status' => 'draft', 'author_id' => $request->user()->id]));
    }

    public function claude(Request $request): View
    {
        return view('admin.articles.claude', [
            'plan' => $this->openPlan($request),
            'categories' => ArticleCategory::ordered(),
            'tags' => ArticleTag::tree(),
        ]);
    }

    public function storeBrief(Request $request): RedirectResponse
    {
        $data = $request->validate([
            ...$this->briefRules(),
            'article_category_id' => ['nullable', Rule::exists('article_categories', 'id')],
            'level' => ['nullable', Rule::in(array_keys(Article::LEVELS))],
            'format' => ['nullable', 'string', 'max:40'],
            'tags' => ['array'],
            'tags.*' => [Rule::exists('article_tags', 'id')],
            'plan_id' => ['nullable', Rule::exists('editorial_plans', 'id')->whereNull('article_id')],
        ], [], $this->briefLabels());

        $article = Article::create([
            'title' => $data['topic'],
            'status' => 'draft',
            'author_id' => $request->user()->id,
            'article_category_id' => $data['article_category_id'] ?? null,
            'level' => $data['level'] ?? null,
            'format' => $data['format'] ?? null,
            'primary_keyword' => $data['primary_keyword'] ?? null,
            'secondary_keywords' => $data['secondary_keywords'] ?? null,
            'brief' => $this->briefFrom($data),
            'writing_status' => 'pending',
        ]);
        $article->tags()->sync($data['tags'] ?? []);

        if ($data['plan_id'] ?? null) {
            EditorialPlan::whereKey($data['plan_id'])->update(['article_id' => $article->id]);
        }

        ActivityLog::record('article.created', "Asked Claude to draft the article “{$article->title}”", $article, $article->title);

        // The editor page starts Claude writing as soon as it opens.
        return redirect()->route('admin.articles.edit', $article);
    }

    public function edit(Article $article): View
    {
        if ($article->writingStalled()) {
            $article->update(['writing_status' => 'failed', 'writing_error' => 'The draft stopped part-way, most likely because the server cut the request off. Try again.']);
        }

        return view('admin.articles.edit', [
            'article' => $article->load(['tags', 'category', 'extraCategories', 'author']),
            'plan' => null,
            'revisionCount' => $article->revisions()->count(),
            'linkedFrom' => $article->linkedFromCount(),
            ...$this->editorData(),
        ]);
    }

    /** Streams progress as NDJSON so the editor can show the draft as it's written. */
    public function write(Request $request, Article $article, DraftWriter $writer): StreamedResponse|JsonResponse
    {
        // Claim the job in one query, so a second tab or a double click can't start a second draft.
        $claimed = Article::whereKey($article->id)
            ->where(fn ($query) => $query->whereIn('writing_status', ['pending', 'failed'])
                ->orWhere(fn ($query) => $query->where('writing_status', 'writing')->where('writing_started_at', '<', now()->subMinutes(12))))
            ->update(['writing_status' => 'writing', 'writing_started_at' => now()]);

        if (! $claimed) {
            return response()->json(['message' => 'This draft is already being written, or is finished.'], 409);
        }

        $user = $request->user();

        return response()->stream(function () use ($writer, $article, $user) {
            // Keep writing if the tab is closed; the finished draft is waiting in the library.
            ignore_user_abort(true);
            set_time_limit(0);

            $send = function (string $type, string $text) {
                echo json_encode(['type' => $type, 'text' => $text])."\n";
                ob_get_level() > 0 && @ob_flush();
                flush();
            };

            if ($writer->write($article->fresh(), $user, $send)) {
                $send('done', route('admin.articles.edit', $article));
            }
        }, 200, [
            'Content-Type' => 'application/x-ndjson',
            'Cache-Control' => 'no-cache, no-transform',
            // Otherwise nginx buffers the whole stream.
            'X-Accel-Buffering' => 'no',
        ]);
    }

    /** Update the brief and queue a fresh draft. */
    public function brief(Request $request, Article $article): RedirectResponse
    {
        if ($article->writing_status === 'writing' && ! $article->writingStalled()) {
            return back()->with('status', 'Claude is still writing this one.');
        }

        $data = $request->validate($this->briefRules(), [], $this->briefLabels());

        // A rewrite replaces the words, so keep what's there now where it can be brought back.
        filled($article->body) && $article->keepRevision('Before Claude rewrote it', $request->user());

        $article->update(['brief' => $this->briefFrom($data), 'writing_status' => 'pending', 'writing_error' => null]);

        return redirect()->route('admin.articles.edit', $article);
    }

    public function update(Request $request, Article $article): RedirectResponse
    {
        return $this->save($request, $article);
    }

    private function save(Request $request, Article $article): RedirectResponse
    {
        $adding = ! $article->exists;

        $data = $request->validate([
            'plan_id' => ['nullable', Rule::exists('editorial_plans', 'id')->whereNull('article_id')],
            'title' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:120', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/'],
            'excerpt' => ['nullable', 'string', 'max:500'],
            'key_answer' => ['nullable', 'string', 'max:1000'],
            'body' => ['nullable', 'string', 'max:600000'],
            'faq' => ['array', 'max:40'],
            'faq.*.question' => ['nullable', 'string', 'max:300'],
            'faq.*.answer' => ['nullable', 'required_with:faq.*.question', 'string', 'max:3000'],
            'sources' => ['array', 'max:40'],
            'sources.*.title' => ['nullable', 'string', 'max:300'],
            'sources.*.url' => ['nullable', 'url:http,https', 'max:500'],
            'article_category_id' => ['nullable', Rule::exists('article_categories', 'id')],
            'extra_categories' => ['array'],
            'extra_categories.*' => [Rule::exists('article_categories', 'id')],
            'tags' => ['array'],
            'tags.*' => [Rule::exists('article_tags', 'id')],
            'level' => ['nullable', Rule::in(array_keys(Article::LEVELS))],
            'format' => ['nullable', 'string', 'max:40'],
            'calendar_id' => ['nullable', 'regex:/^ED-\d{3,4}$/', Rule::unique('articles', 'calendar_id')->ignore($article->id)],
            'primary_keyword' => ['nullable', 'string', 'max:150'],
            'secondary_keywords' => ['nullable', 'string', 'max:2000'],
            'author_id' => ['nullable', Rule::exists('users', 'id')],
            'meta_title' => ['nullable', 'string', 'max:'.Article::META_TITLE_MAX],
            'meta_description' => ['nullable', 'string', 'max:'.Article::META_DESCRIPTION_MAX],
            // No SVG: it can carry scripts and is served from our own domain.
            'featured_image' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:8192'],
            'featured_image_alt' => ['nullable', 'string', 'max:200'],
            // An image the AI made or found: its saved path, checked below. Becomes featured on save.
            'ai_image' => ['nullable', 'string', 'max:200'],
            'featured_image_credit' => ['nullable', 'string', 'max:300'],
            'remove_image' => ['boolean'],
            'intent' => ['required', Rule::in(['save', 'review', 'publish', 'schedule', 'unpublish'])],
            'launch_batch' => ['boolean'],
            'publish_at' => ['nullable', Rule::requiredIf(fn () => $request->input('intent') === 'schedule' && ! $request->boolean('launch_batch')), 'date', 'after:now'],
            // Text or video. A video plays from YouTube, a link (a video file or Vimeo) or a file uploaded here.
            'type' => ['nullable', Rule::in(array_keys(Article::TYPES))],
            'video_source' => ['nullable', Rule::in(array_keys(Article::VIDEO_SOURCES))],
            'video_url' => ['nullable', 'string', 'max:500'],
            'video_file' => ['nullable', 'file', 'mimetypes:video/mp4,video/webm,video/quicktime,video/ogg,video/x-m4v', 'max:'.Videos::maxKb()],
            'remove_video' => ['boolean'],
            'video_presenter' => ['nullable', 'string', 'max:255'],
            'video_chapters' => ['nullable', 'string', 'max:5000'],
            'video_transcript' => ['nullable', 'string', 'max:100000'],
            'video_replay' => ['boolean'],
            'video_featured' => ['boolean'],
            'guide_id' => ['nullable', Rule::exists('articles', 'id')->whereNull('deleted_at')],
        ], [
            'video_file.mimetypes' => 'Upload an MP4, WebM or MOV video.',
            'video_file.max' => 'That video is bigger than this server takes ('.Videos::maxLabel().'). Put it on YouTube and paste the link instead.',
            'video_file.uploaded' => 'That video didn’t upload. It may be bigger than this server takes ('.Videos::maxLabel().').',
            'slug.regex' => 'The address can only have lowercase letters, numbers and hyphens.',
            'calendar_id.regex' => 'Calendar IDs look like ED-001.',
            'calendar_id.unique' => 'Another article already has that calendar ID.',
            'publish_at.after' => 'Pick a time in the future, or use Publish now.',
            'publish_at.required' => 'Pick the date and time to publish, or add it to the launch batch.',
            'faq.*.answer.required_with' => 'Each FAQ question needs an answer.',
        ], ['publish_at' => 'publish time', 'article_category_id' => 'category', 'faq.*.question' => 'question', 'sources.*.url' => 'source link', 'featured_image_alt' => 'alt text']);

        $action = $data['intent'];
        $data['body'] = Html::clean($data['body'] ?? '');
        $data['faq'] = collect($data['faq'] ?? [])->filter(fn ($item) => filled($item['question'] ?? null))
            ->map(fn ($item) => ['question' => trim($item['question']), 'answer' => trim((string) ($item['answer'] ?? ''))])->values()->all() ?: null;
        $data['sources'] = collect($data['sources'] ?? [])->filter(fn ($item) => filled($item['title'] ?? null) || filled($item['url'] ?? null))
            ->map(fn ($item) => ['title' => trim((string) ($item['title'] ?? '')) ?: (string) $item['url'], 'url' => $item['url'] ?? null])->values()->all() ?: null;

        if (in_array($action, ['publish', 'schedule', 'unpublish'])) {
            abort_unless($request->user()->can('articles.publish'), 403);
        }
        // Writers can't touch anything live or scheduled.
        if (! $adding && in_array($article->status, ['published', 'scheduled']) && ! $request->user()->can('articles.publish')) {
            throw ValidationException::withMessages(['intent' => 'This article is live or scheduled, so only an editor can change it.']);
        }
        $type = $data['type'] ?? $article->type ?? 'text';
        $video = $type === 'video' ? $this->videoFrom($request, $data, $article) : null;
        if (in_array($action, ['publish', 'schedule']) && $type === 'text' && blank(strip_tags($data['body'], '<img>'))) {
            throw ValidationException::withMessages(['body' => 'Write the article before publishing it.']);
        }
        if (in_array($action, ['publish', 'schedule']) && $video && ! $video['ready']) {
            throw ValidationException::withMessages(['video_url' => 'Add the video before publishing it.']);
        }

        $aiImage = Images::isOurs($data['ai_image'] ?? null, 'featured') ? $data['ai_image'] : null;
        $hasImage = $request->hasFile('featured_image') || $aiImage || ($article->featured_image && ! $request->boolean('remove_image'));
        if ($hasImage && blank($data['featured_image_alt'] ?? null)) {
            throw ValidationException::withMessages(['featured_image_alt' => 'Describe the featured image for people who can’t see it (alt text).']);
        }

        $article->fill(collect($data)->only([...Article::CONTENT, 'article_category_id', 'level', 'format', 'calendar_id', 'primary_keyword', 'secondary_keywords', 'featured_image_alt', 'featured_image_credit'])->all());
        $article->author_id = $data['author_id'] ?? $article->author_id ?? $request->user()->id;
        filled($data['slug'] ?? null) && $article->slug = $data['slug'];
        $article->type = $type;
        if ($video) {
            $article->fill($video['fields']);
            $this->saveVideoFile($request, $article, $video['fields']['video_source']);
        }

        if ($request->hasFile('featured_image')) {
            try {
                $path = Images::store($request->file('featured_image'), 'featured', withShareCrop: true);
            } catch (RuntimeException $error) {
                throw ValidationException::withMessages(['featured_image' => $error->getMessage()]);
            }
            Images::delete($article->featured_image);
            $article->featured_image = $path;
        } elseif ($aiImage && $aiImage !== $article->featured_image) {
            Images::delete($article->featured_image);
            $article->featured_image = $aiImage;
        } elseif ($request->boolean('remove_image')) {
            Images::delete($article->featured_image);
            $article->featured_image = null;
            $article->featured_image_alt = null;
            $article->featured_image_credit = null;
        }

        $wasLive = $article->isLive();
        $launchAt = Studio::launchAt();

        match ($action) {
            // Republishing a live article keeps its original date.
            'publish' => $article->fill(['status' => 'published', 'published_at' => $wasLive ? $article->published_at : now(), 'launch_batch' => false]),
            'schedule' => $request->boolean('launch_batch')
                ? $article->fill(['status' => 'scheduled', 'launch_batch' => true, 'published_at' => $launchAt?->isFuture() ? $launchAt : null])
                : $article->fill(['status' => 'scheduled', 'launch_batch' => false, 'published_at' => $data['publish_at']]),
            'unpublish' => $article->fill(['status' => 'draft', 'published_at' => null, 'launch_batch' => false]),
            'review' => in_array($article->status, ['draft', 'in_review']) ? $article->status = 'in_review' : null,
            default => null,
        };

        [$note, $message] = match ($action) {
            'publish' => ['Published', 'Published. It’s live on the site.'],
            'schedule' => ['Scheduled', match (true) {
                $article->launch_batch && $article->published_at !== null => 'Added to the launch batch, going live '.$article->published_at->format('D j M, g:i a').'.',
                $article->launch_batch => 'Added to the launch batch. It goes live when the launch date is set.',
                default => 'Scheduled for '.Carbon::parse($article->published_at)->format('D j M, g:i a').'.',
            }],
            'unpublish' => ['Unpublished', 'Taken off the site and back to draft.'],
            'review' => ['Sent for review', 'Sent for review. An editor can now publish or schedule it.'],
            default => match (true) {
                $adding => ['Created', ($type === 'video' ? 'Video' : 'Article').' added as a draft.'],
                $wasLive => ['Updated live page', 'Saved. The live page shows the changes now.'],
                default => ['Saved', 'Saved.'],
            },
        };

        // Saved by hand, so any failed Claude attempt no longer matters.
        if ($article->writing_status === 'failed') {
            $article->fill(['writing_status' => null, 'writing_error' => null]);
        }

        $article->save();
        $article->tags()->sync($data['tags'] ?? []);
        $article->extraCategories()->sync(collect($data['extra_categories'] ?? [])->reject(fn ($id) => (int) $id === (int) $article->article_category_id)->all());
        $article->keepRevision($note, $request->user());

        if ($adding && ($data['plan_id'] ?? null)) {
            EditorialPlan::whereKey($data['plan_id'])->update(['article_id' => $article->id]);
        }

        $logged = ['save' => $adding ? 'created' : 'updated', 'review' => 'sent_for_review', 'publish' => 'published', 'schedule' => 'scheduled', 'unpublish' => 'unpublished'][$action];
        ActivityLog::record("article.{$logged}", "{$note}: “{$article->title}”", $article, $article->title);

        return redirect()->route('admin.articles.edit', $article)->with('status', $message);
    }

    /** Soft delete, restorable from the Bin tab. */
    public function destroy(Article $article): RedirectResponse
    {
        $article->delete();
        ActivityLog::record('article.binned', "Moved “{$article->title}” to the bin", $article, $article->title);

        return redirect()->route('admin.articles.index')->with('status', 'Moved to the bin. You can bring it back from the Bin tab.');
    }

    public function unbin(Article $article): RedirectResponse
    {
        $article->restore();
        // Back as a draft: nothing goes live again without a person choosing to publish it.
        $article->update(['status' => 'draft', 'published_at' => null, 'launch_batch' => false]);
        ActivityLog::record('article.unbinned', "Brought “{$article->title}” back from the bin", $article, $article->title);

        return back()->with('status', 'Brought back as a draft.');
    }

    public function purge(Article $article): RedirectResponse
    {
        abort_unless($article->trashed(), 404);

        Images::delete($article->featured_image);
        Videos::delete($article->video_path);
        $article->forceDelete();
        ActivityLog::record('article.deleted', "Deleted “{$article->title}” for good", null, $article->title);

        return back()->with('status', 'Deleted for good.');
    }

    public function bulk(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'max:500'],
            'ids.*' => ['integer'],
            'bulk' => ['required', Rule::in(['category', 'tags', 'schedule', 'bin'])],
            'article_category_id' => ['required_if:bulk,category', 'nullable', Rule::exists('article_categories', 'id')],
            'tags' => ['required_if:bulk,tags', 'array'],
            'tags.*' => [Rule::exists('article_tags', 'id')],
            'launch_batch' => ['boolean'],
            'publish_at' => ['nullable', Rule::requiredIf(fn () => $request->input('bulk') === 'schedule' && ! $request->boolean('launch_batch')), 'date', 'after:now'],
        ], ['ids.required' => 'Tick the articles first.', 'publish_at.required' => 'Pick the date and time, or the launch batch.'], ['article_category_id' => 'category']);

        abort_if($data['bulk'] === 'schedule' && ! $request->user()->can('articles.publish'), 403);
        abort_if($data['bulk'] === 'bin' && ! $request->user()->can('articles.delete'), 403);

        $articles = Article::whereIn('id', $data['ids'])->get();
        $done = 0;
        $skipped = 0;

        foreach ($articles as $article) {
            match ($data['bulk']) {
                'category' => $article->update(['article_category_id' => $data['article_category_id']]),
                'tags' => $article->tags()->syncWithoutDetaching($data['tags']),
                'bin' => $article->delete(),
                'schedule' => null,
            };

            if ($data['bulk'] === 'schedule') {
                // Skip empty drafts, ones Claude is still writing, and anything already live.
                if (blank(strip_tags((string) $article->body, '<img>')) || $article->isBeingWritten() || $article->isLive()) {
                    $skipped++;

                    continue;
                }
                $launchAt = Studio::launchAt();
                $article->update($request->boolean('launch_batch')
                    ? ['status' => 'scheduled', 'launch_batch' => true, 'published_at' => $launchAt?->isFuture() ? $launchAt : null]
                    : ['status' => 'scheduled', 'launch_batch' => false, 'published_at' => $data['publish_at']]);
                $article->keepRevision('Scheduled', $request->user());
            }
            $done++;
        }

        $what = ['category' => 'Moved to the new category', 'tags' => 'Tags added to', 'schedule' => 'Scheduled', 'bin' => 'Moved to the bin'][$data['bulk']];
        ActivityLog::record("article.bulk_{$data['bulk']}", "{$what}: {$done} ".Str::plural('article', $done));

        return back()->with('status', "{$what}: {$done} ".Str::plural('article', $done).'.'
            .($skipped ? " {$skipped} skipped: empty, still being written, or already live." : ''));
    }

    /** Moves every article in the launch batch to the new time. */
    public function launch(Request $request): RedirectResponse
    {
        $at = Carbon::parse($request->validate(['launch_at' => ['required', 'date', 'after:now']], ['launch_at.after' => 'The launch time has to be in the future.'], ['launch_at' => 'launch time'])['launch_at']);

        Studio::put(['article_launch_at' => $at->toDateTimeString()]);
        $count = Article::where('launch_batch', true)->where('status', 'scheduled')->update(['published_at' => $at]);
        ActivityLog::record('article.launch_set', "Set the launch batch ({$count} ".Str::plural('article', $count).") to go live {$at->format('j M Y, g:i a')}");

        return back()->with('status', "{$count} ".Str::plural('article', $count).' will go live '.$at->format('D j M Y, g:i a').'.');
    }

    /** Editor image uploads, resized and saved as WebP. */
    public function uploadImage(Request $request): JsonResponse
    {
        $request->validate(['image' => ['required', 'image', 'mimes:png,jpg,jpeg,webp,gif', 'max:8192']]);

        try {
            $path = Images::store($request->file('image'), 'body');
        } catch (RuntimeException $error) {
            return response()->json(['message' => $error->getMessage()], 422);
        }

        return response()->json(['url' => '/'.$path]);
    }

    public function settings(): View
    {
        return view('admin.articles.settings', [
            'shortcodes' => Shortcodes::ALL,
            'bannedWords' => implode("\n", Studio::bannedWords()),
            'launchAt' => Studio::launchAt(),
            'launchCount' => Article::where('launch_batch', true)->where('status', 'scheduled')->count(),
        ]);
    }

    public function saveSettings(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'shortcodes' => ['array'],
            'shortcodes.*' => ['boolean'],
            'banned_words' => ['nullable', 'string', 'max:10000'],
        ]);

        Shortcodes::save(collect($data['shortcodes'] ?? [])->map(fn ($on) => (bool) $on)->all());
        Studio::put(['article_banned_words' => $data['banned_words'] ?? null]);
        ActivityLog::record('article.studio_settings', 'Changed the article studio settings');

        return back()->with('status', 'Studio settings saved.');
    }

    public function revisions(Request $request, Article $article): View
    {
        $revisions = $article->revisions()->with('user')->get();

        return view('admin.articles.revisions', [
            'article' => $article,
            'revisions' => $revisions,
            'shown' => $revisions->firstWhere('id', $request->integer('revision')) ?? $revisions->first(),
        ]);
    }

    public function restore(Request $request, Article $article, ArticleRevision $revision): RedirectResponse
    {
        abort_unless($revision->article_id === $article->id, 404);

        // What's there now is itself kept, so a restore can be undone.
        $article->keepRevision('Before a restore', $request->user());
        $article->update($revision->only(Article::CONTENT));
        $article->keepRevision('Restored from '.$revision->created_at->format('j M, g:i A'), $request->user());

        ActivityLog::record('article.restored', "Restored “{$article->title}” to its {$revision->created_at->format('j M Y, g:i A')} version", $article, $article->title);

        return redirect()->route('admin.articles.edit', $article)
            ->with('status', 'Restored.'.($article->isLive() ? ' The article is live, so readers see this version now.' : ''));
    }

    private function filtered(array $filters): Builder
    {
        $search = $filters['search'] ? '%'.Str::lower($filters['search']).'%' : null;
        $category = $filters['category'] ? ArticleCategory::find($filters['category']) : null;
        $categoryIds = $category ? [$category->id, ...$category->children()->pluck('id')] : [];

        return Article::query()
            ->when($filters['status'] === 'bin', fn ($query) => $query->onlyTrashed())
            ->when(! in_array($filters['status'], ['', 'bin']), fn ($query) => $query->where('status', $filters['status']))
            ->when($filters['type'] ?? null, fn ($query, $type) => $query->where('type', $type))
            ->when($category, fn ($query) => $query->where(fn ($query) => $query->whereIn('article_category_id', $categoryIds)
                ->orWhereHas('extraCategories', fn ($query) => $query->whereIn('article_categories.id', $categoryIds))))
            ->when($filters['tag'], fn ($query, $id) => $query->whereHas('tags', fn ($query) => $query->whereIn('article_tags.id', ArticleTag::find($id)?->branchIds() ?? [0])))
            ->when($filters['level'], fn ($query, $level) => $query->where('level', $level))
            ->when($search, fn ($query) => $query->where(fn ($query) => $query
                ->whereRaw('lower(title) like ?', [$search])
                ->orWhereRaw('lower(slug) like ?', [$search])
                ->orWhereRaw('lower(calendar_id) like ?', [$search])
                ->orWhereRaw('lower(primary_keyword) like ?', [$search])));
    }

    /** The calendar row behind a "Create article" link, if it's still unwritten. */
    private function openPlan(Request $request): ?EditorialPlan
    {
        return $request->integer('plan') ? EditorialPlan::whereNull('article_id')->find($request->integer('plan')) : null;
    }

    private function editorData(): array
    {
        return [
            'categories' => ArticleCategory::ordered(),
            'tags' => ArticleTag::tree(),
            'shortcodes' => Shortcodes::ALL,
            'authors' => User::whereHas('roles')->orderBy('name')->get(['id', 'name']),
            'bannedWords' => Studio::bannedWords(),
            'launchAt' => Studio::launchAt(),
            // For "Read the full guide" under a video.
            'guides' => Article::live()->text()->orderBy('title')->pluck('title', 'id'),
            'videoMax' => Videos::maxLabel(),
            'videoMaxBytes' => Videos::maxKb() * 1024,
        ];
    }

    /**
     * The video fields from the form, checked. "ready" says whether there's a video to play,
     * counting a file being uploaded now.
     *
     * @return array{fields: array<string, mixed>, ready: bool}
     */
    private function videoFrom(Request $request, array $data, Article $article): array
    {
        $source = $data['video_source'] ?? $article->video_source ?? 'youtube';
        $url = trim((string) ($data['video_url'] ?? ''));

        if ($source === 'youtube' && $url !== '') {
            $id = Article::parseYoutube($url) ?? throw ValidationException::withMessages(['video_url' => 'That doesn’t look like a YouTube link. Copy it from the video’s Share button.']);
            $url = 'https://www.youtube.com/watch?v='.$id;
        }
        if ($source === 'url' && $url !== '' && ! Article::parseVimeo($url)) {
            $extension = strtolower(pathinfo((string) parse_url($url, PHP_URL_PATH), PATHINFO_EXTENSION));
            if (! preg_match('~^https://~i', $url) || ! array_key_exists($extension, Article::VIDEO_FILES)) {
                throw ValidationException::withMessages(['video_url' => 'Use a secure (https) link straight to a video file, ending in .mp4, .webm or .mov, or a Vimeo link.']);
            }
        }

        $hasFile = $request->hasFile('video_file') || ($article->video_path && ! $request->boolean('remove_video'));

        return [
            'fields' => [
                'video_source' => $source,
                'video_url' => $source === 'upload' ? null : ($url ?: null),
                'video_presenter' => $data['video_presenter'] ?? null,
                'video_chapters' => Article::parseChapters($data['video_chapters'] ?? null) ?: null,
                'video_transcript' => $data['video_transcript'] ?? null,
                'video_replay' => $request->boolean('video_replay'),
                'video_featured' => $request->boolean('video_featured'),
                'guide_id' => (int) ($data['guide_id'] ?? 0) !== (int) $article->id ? ($data['guide_id'] ?? null) : null,
            ],
            'ready' => $source === 'upload' ? $hasFile : $url !== '',
        ];
    }

    /** A new upload replaces the old file; choosing YouTube or a link, or Remove, deletes it. */
    private function saveVideoFile(Request $request, Article $article, string $source): void
    {
        if ($source === 'upload' && $request->hasFile('video_file')) {
            $path = Videos::store($request->file('video_file'));
            Videos::delete($article->video_path);
            $article->video_path = $path;
        } elseif ($article->video_path && ($source !== 'upload' || $request->boolean('remove_video'))) {
            Videos::delete($article->video_path);
            $article->video_path = null;
        }
    }

    private function briefRules(): array
    {
        return [
            'mode' => ['nullable', Rule::in(['keyword', 'urls', 'paste'])],
            'topic' => ['required', 'string', 'min:3', 'max:200'],
            'primary_keyword' => ['nullable', 'string', 'max:150'],
            'secondary_keywords' => ['nullable', 'string', 'max:2000'],
            'sources' => ['array', 'max:3'],
            'sources.*' => ['nullable', 'url:http,https', 'max:500'],
            'pasted' => ['nullable', 'string', 'max:30000'],
            'instructions' => ['nullable', 'string', 'max:3000'],
            'length' => ['nullable', Rule::in(array_keys(Article::LENGTHS))],
            'include' => ['array'],
            'include.*' => [Rule::in(array_keys(DraftWriter::INCLUDES))],
        ];
    }

    private function briefLabels(): array
    {
        return ['topic' => 'title or keyword', 'sources.*' => 'source link', 'article_category_id' => 'category', 'pasted' => 'pasted text'];
    }

    private function briefFrom(array $data): array
    {
        return [
            'mode' => $data['mode'] ?? 'keyword',
            'topic' => $data['topic'],
            'primary_keyword' => $data['primary_keyword'] ?? null,
            'secondary_keywords' => $data['secondary_keywords'] ?? null,
            'sources' => collect($data['sources'] ?? [])->filter()->unique()->values()->all(),
            'pasted' => $data['pasted'] ?? null,
            'instructions' => $data['instructions'] ?? null,
            'length' => $data['length'] ?? 'standard',
            // Unticking everything is a choice too, so an empty list stays empty.
            'include' => array_values($data['include'] ?? []),
        ];
    }
}
