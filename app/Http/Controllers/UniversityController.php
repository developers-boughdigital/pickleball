<?php

namespace App\Http\Controllers;

use App\Models\Article;
use App\Models\ArticleCategory;
use App\Models\ArticleTag;
use App\Support\Articles\Studio;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/** The guides: the full list, topic pages and articles, under the Learn hub's address (System Settings). */
class UniversityController extends Controller
{
    public const SORTS = ['newest' => 'Newest', 'oldest' => 'Oldest', 'title' => 'A to Z'];

    public function index(Request $request): View
    {
        $tag = $request->query('tag') ? ArticleTag::where('slug', $request->query('tag'))->first() : null;
        $search = trim((string) $request->query('q')) ?: null;

        return view('university.index', $this->listing($request, null, $tag, $search));
    }

    public function category(Request $request, string $category, ?string $child = null): View|RedirectResponse
    {
        // A category that's switched off (or sits under one that is) has no page.
        $parent = ArticleCategory::whereNull('parent_id')->where('slug', $category)->where('active', true)->first();
        // The first articles were at /learn/{slug}; with the hub back at /learn, those links land here.
        if (! $parent && ! $child && ($article = Article::where('slug', $category)->first())) {
            return redirect()->to($article->url(), 301);
        }
        abort_unless($parent, 404);
        $current = $child ? $parent->children()->where('slug', $child)->where('active', true)->firstOrFail() : $parent;

        return view('university.index', $this->listing($request, $current));
    }

    public function article(Request $request, string $slug): View|RedirectResponse
    {
        $article = Article::with(['category.parent', 'author', 'tags'])->where('slug', $slug)->firstOrFail();

        // Videos live in the video hub. An old link, or one typed by hand, goes there.
        if ($article->isVideo()) {
            return redirect()->to($article->url(), 301);
        }

        // Editors can read a draft or scheduled article at its real address before it goes live.
        $preview = ! $article->isLive();
        abort_if($preview && ! $request->user()?->can('articles.view'), 404);

        [$body, $contents] = Article::withHeadingIds($article->renderedBody());

        // Related articles come from shared tags, then the same category.
        $tagIds = $article->tags->pluck('id');
        $related = Article::live()->text()->whereKeyNot($article->id)
            ->when($tagIds->isNotEmpty(), fn ($query) => $query->whereHas('tags', fn ($query) => $query->whereIn('article_tags.id', $tagIds)))
            ->when($tagIds->isEmpty() && $article->article_category_id, fn ($query) => $query->where('article_category_id', $article->article_category_id))
            ->latest('published_at')->take(3)->get();

        return view('university.show', compact('article', 'preview', 'body', 'contents', 'related'));
    }

    /**
     * An address from before the Learn hub moved (see Studio::current()). The first articles were at
     * /learn/{slug}, so a lone slug that's an article, not a topic, goes straight to that article.
     */
    public function moved(Request $request): RedirectResponse
    {
        // Read by name: Laravel hands route values to the method in order, and {rest} may be missing.
        $old = (string) $request->route('old');
        $parts = array_values(array_filter(explode('/', (string) $request->route('rest')), 'strlen'));
        $article = count($parts) === 1 && ! in_array($parts[0], Studio::PAGES, true)
            && ! ArticleCategory::whereNull('parent_id')->where('slug', $parts[0])->exists()
            ? Article::where('slug', $parts[0])->first() : null;

        $to = $article ? $article->url() : url(Studio::current('/'.$old.'/'.implode('/', $parts)));
        $query = $request->getQueryString();

        return redirect()->to($to.($query && ! $article ? '?'.$query : ''), 301);
    }

    private function listing(Request $request, ?ArticleCategory $category = null, ?ArticleTag $tag = null, ?string $search = null): array
    {
        $level = array_key_exists((string) $request->query('level'), Article::LEVELS) ? $request->query('level') : null;
        $sort = array_key_exists((string) $request->query('sort'), self::SORTS) ? $request->query('sort') : 'newest';
        $categoryIds = $category ? [$category->id, ...$category->children()->pluck('id')] : [];

        $matching = Article::live()->text()
            ->with(['category.parent', 'author'])
            // Includes sub-categories, and articles that have it as an extra category.
            ->when($category, fn ($query) => $query->where(fn ($query) => $query->whereIn('article_category_id', $categoryIds)
                ->orWhereHas('extraCategories', fn ($query) => $query->whereIn('article_categories.id', $categoryIds))))
            ->when($tag, fn ($query) => $query->whereHas('tags', fn ($query) => $query->whereIn('article_tags.id', $tag->branchIds())))
            ->when($level, fn ($query) => $query->where('level', $level))
            ->when($search, fn ($query) => $query->whereRaw('lower(title) like ?', ['%'.mb_strtolower($search).'%']));

        // The newest article leads the page. It stays out of the grid on every page,
        // so paging doesn't repeat it. Search results are a plain list.
        $featured = $search ? null : (clone $matching)->latest('published_at')->first();

        $articles = (clone $matching)->when($featured, fn ($query) => $query->whereKeyNot($featured->id));
        match ($sort) {
            'oldest' => $articles->oldest('published_at'),
            'title' => $articles->orderBy('title'),
            default => $articles->latest('published_at'),
        };
        $articles = $articles->paginate(12)->withQueryString();
        abort_if($articles->isEmpty() && ! $articles->onFirstPage(), 404);

        $points = $featured && $articles->onFirstPage()
            ? array_slice(Article::withHeadingIds($featured->renderedBody())[1], 0, 3)
            : [];

        return [
            'articles' => $articles,
            'featured' => $articles->onFirstPage() ? $featured : null,
            'points' => $points,
            'shown' => ($articles->lastItem() ?? 0) + ($featured ? 1 : 0),
            'total' => $articles->total() + ($featured ? 1 : 0),
            'more' => $this->keepReading($categoryIds, $tag, $level, $search, [$featured?->id, ...$articles->pluck('id')]),
            'category' => $category,
            'tag' => $tag,
            'search' => $search,
            'level' => $level,
            'sort' => $sort,
            'categories' => $this->menu(),
        ];
    }

    /**
     * Three articles for the band at the foot of the list: beginner guides on the
     * home page, the newest from other categories on a category page, otherwise the
     * newest that aren't already on the page.
     *
     * @param  array<int, int|string>  $categoryIds
     * @param  array<int, int|string|null>  $shown
     * @return array{articles: Collection<int, Article>, beginners: bool}
     */
    private function keepReading(array $categoryIds, ?ArticleTag $tag, ?string $level, ?string $search, array $shown): array
    {
        $beginners = ! $categoryIds && ! $tag && ! $level && ! $search;

        $articles = Article::live()->text()->with('category')
            ->whereNotIn('id', array_filter($shown))
            ->when($categoryIds, fn ($query) => $query->where(fn ($query) => $query->whereNull('article_category_id')->orWhereNotIn('article_category_id', $categoryIds)))
            ->when($beginners, fn ($query) => $query->where('level', 'beginner'))
            ->latest('published_at')->take(3)->get();

        return ['articles' => $articles, 'beginners' => $beginners];
    }

    private function menu()
    {
        return ArticleCategory::whereNull('parent_id')->where('in_menu', true)->where('active', true)
            ->whereHas('articles', fn ($query) => $query->live()->text())
            ->orderBy('position')->get();
    }
}
