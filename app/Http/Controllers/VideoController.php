<?php

namespace App\Http\Controllers;

use App\Models\Article;
use App\Models\ArticleCategory;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The Video hub (/{section}/videos) and each video's page. Videos are articles whose type is "video". */
class VideoController extends Controller
{
    public function index(Request $request): View
    {
        $live = Article::live()->videos()->with('category.parent');
        $topics = ArticleCategory::where('active', true)
            ->whereIn('id', Article::live()->videos()->where('video_replay', false)->whereNotNull('article_category_id')->select('article_category_id'))
            ->orderBy('position')->orderBy('name')->get()
            ->filter->isOn()->values();
        $hasReplays = (clone $live)->where('video_replay', true)->exists();

        $topic = $request->query('topic') ? $topics->firstWhere('slug', $request->query('topic')) : null;
        $replays = $request->query('kind') === 'replay' && $hasReplays;
        $search = trim((string) $request->query('q')) ?: null;

        // A topic, the replays or a search: one list of everything that matches.
        if ($topic || $replays || $search) {
            $like = '%'.mb_strtolower((string) $search).'%';
            $videos = (clone $live)
                ->when($topic, fn ($query) => $query->where('article_category_id', $topic->id)->where('video_replay', false))
                ->when($replays, fn ($query) => $query->where('video_replay', true))
                ->when($search, fn ($query) => $query->where(fn ($query) => $query->whereRaw('lower(title) like ?', [$like])->orWhereRaw('lower(excerpt) like ?', [$like])))
                ->latest('published_at')->paginate(12)->withQueryString();
            abort_if($videos->isEmpty() && ! $videos->onFirstPage(), 404);

            return view('videos.index', compact('topics', 'hasReplays', 'topic', 'replays', 'search', 'videos') + ['featured' => null, 'sections' => []]);
        }

        // The hub: a featured video, then a row for each topic and one for the replays.
        $featured = (clone $live)->where('video_replay', false)->orderByDesc('video_featured')->latest('published_at')->first();
        $rest = (clone $live)->when($featured, fn ($query) => $query->whereKeyNot($featured->id))->latest('published_at')->get();
        $lessons = $rest->where('video_replay', false);

        $sections = $topics->map(fn (ArticleCategory $category) => [
            'title' => $category->name,
            'url' => route('videos', ['topic' => $category->slug]),
            'videos' => $lessons->where('article_category_id', $category->id)->take(3),
        ]);
        $sections->push([
            'title' => 'More videos',
            'url' => null,
            'videos' => $lessons->filter(fn (Article $video) => ! $topics->contains('id', $video->article_category_id))->take(3),
        ]);
        $sections->push([
            'title' => 'Tournament replays',
            'url' => route('videos', ['kind' => 'replay']),
            'videos' => $rest->where('video_replay', true)->take(3),
        ]);

        return view('videos.index', [
            'topics' => $topics,
            'hasReplays' => $hasReplays,
            'topic' => null,
            'replays' => false,
            'search' => null,
            'videos' => null,
            'featured' => $featured,
            'sections' => $sections->filter(fn (array $section) => $section['videos']->isNotEmpty())->values()->all(),
        ]);
    }

    public function show(Request $request, string $slug): View
    {
        $video = Article::videos()->with(['category.parent', 'author', 'guide', 'tags'])->where('slug', $slug)->firstOrFail();

        // Editors can watch a draft or scheduled video at its real address before it goes live.
        $preview = ! $video->isLive();
        abort_if($preview && ! $request->user()?->can('articles.view'), 404);

        [$body] = Article::withHeadingIds($video->renderedBody());

        // Up next: the same topic first, then the newest of the rest.
        $next = Article::live()->videos()->with('category.parent')->whereKeyNot($video->id)
            ->orderByRaw('case when article_category_id = ? and video_replay = ? then 0 else 1 end', [$video->article_category_id ?? 0, $video->video_replay])
            ->latest('published_at')->take(3)->get();

        return view('videos.show', [
            'video' => $video,
            'preview' => $preview,
            'body' => $body,
            'next' => $next,
            'guide' => $video->guide?->isLive() ? $video->guide : null,
        ]);
    }
}
