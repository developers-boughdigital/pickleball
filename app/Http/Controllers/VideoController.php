<?php

namespace App\Http\Controllers;

use App\Models\ArticleCategory;
use App\Models\Video;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The Video hub (/learn/videos) and each video's page. */
class VideoController extends Controller
{
    public function index(Request $request): View
    {
        $live = Video::live()->with('category.parent');
        $topics = ArticleCategory::where('active', true)
            ->whereIn('id', Video::live()->whereNotNull('article_category_id')->where('kind', 'video')->select('article_category_id'))
            ->orderBy('position')->orderBy('name')->get()
            ->filter->isOn()->values();
        $hasReplays = (clone $live)->where('kind', 'replay')->exists();

        $topic = $request->query('topic') ? $topics->firstWhere('slug', $request->query('topic')) : null;
        $replays = $request->query('kind') === 'replay' && $hasReplays;
        $search = trim((string) $request->query('q')) ?: null;

        // A topic, the replays or a search: one list of everything that matches.
        if ($topic || $replays || $search) {
            $videos = (clone $live)
                ->when($topic, fn ($query) => $query->where('article_category_id', $topic->id)->where('kind', 'video'))
                ->when($replays, fn ($query) => $query->where('kind', 'replay'))
                ->when($search, fn ($query) => $query->where(fn ($query) => $query->whereRaw('lower(title) like ?', ['%'.mb_strtolower($search).'%'])
                    ->orWhereRaw('lower(summary) like ?', ['%'.mb_strtolower($search).'%'])))
                ->latest('published_at')->paginate(12)->withQueryString();
            abort_if($videos->isEmpty() && ! $videos->onFirstPage(), 404);

            return view('videos.index', compact('topics', 'hasReplays', 'topic', 'replays', 'search', 'videos') + ['featured' => null, 'sections' => []]);
        }

        // The hub: a featured video, then a row for each topic and one for the replays.
        $featured = (clone $live)->where('kind', 'video')->orderByDesc('featured')->latest('published_at')->first();
        $rest = (clone $live)->when($featured, fn ($query) => $query->whereKeyNot($featured->id))->latest('published_at')->get();

        $sections = $topics->map(fn (ArticleCategory $category) => [
            'title' => $category->name,
            'url' => route('videos', ['topic' => $category->slug]),
            'videos' => $rest->where('kind', 'video')->where('article_category_id', $category->id)->take(3),
        ]);
        $sections->push([
            'title' => 'More videos',
            'url' => null,
            'videos' => $rest->where('kind', 'video')->filter(fn (Video $video) => ! $topics->contains('id', $video->article_category_id))->take(3),
        ]);
        $sections->push([
            'title' => 'Tournament replays',
            'url' => route('videos', ['kind' => 'replay']),
            'videos' => $rest->where('kind', 'replay')->take(3),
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

    public function show(Request $request, Video $video): View
    {
        // Editors can watch a draft at its real address before it goes live.
        $preview = ! $video->isLive();
        abort_if($preview && ! $request->user()?->can('videos.view'), 404);

        $video->load(['category.parent', 'article']);

        // Up next: the same topic first, then the newest of the rest.
        $next = Video::live()->with('category.parent')->whereKeyNot($video->id)
            ->orderByRaw('case when article_category_id = ? and kind = ? then 0 else 1 end', [$video->article_category_id ?? 0, $video->kind])
            ->latest('published_at')->take(3)->get();

        return view('videos.show', [
            'video' => $video,
            'preview' => $preview,
            'next' => $next,
            'guide' => $video->article?->isLive() ? $video->article : null,
        ]);
    }
}
