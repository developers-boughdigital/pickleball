<?php

namespace App\Http\Controllers;

use App\Models\Article;
use App\Models\ArticleCategory;
use App\Models\ArticleTag;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The public side of the article studio, the resources section:
 * /university, /university/{category} and /university/articles/{slug}.
 */
class UniversityController extends Controller
{
    public function index(Request $request): View
    {
        $tag = $request->query('tag') ? ArticleTag::where('slug', $request->query('tag'))->first() : null;
        $search = trim((string) $request->query('q')) ?: null;

        return view('university.index', [
            'articles' => $this->listing($request, null, $tag, $search),
            'category' => null,
            'tag' => $tag,
            'search' => $search,
            'categories' => $this->menu(),
        ]);
    }

    public function category(Request $request, string $category, ?string $child = null): View
    {
        $parent = ArticleCategory::whereNull('parent_id')->where('slug', $category)->firstOrFail();
        $current = $child ? $parent->children()->where('slug', $child)->firstOrFail() : $parent;

        return view('university.index', [
            'articles' => $this->listing($request, $current),
            'category' => $current,
            'tag' => null,
            'search' => null,
            'categories' => $this->menu(),
        ]);
    }

    public function article(Request $request, string $slug): View
    {
        $article = Article::with(['category.parent', 'author', 'tags'])->where('slug', $slug)->firstOrFail();

        // Editors can read a draft or scheduled article at its real address before it goes live.
        $preview = ! $article->isLive();
        abort_if($preview && ! $request->user()?->can('articles.view'), 404);

        [$body, $contents] = Article::withHeadingIds($article->renderedBody());

        // Related articles come from shared tags, then the same category.
        $tagIds = $article->tags->pluck('id');
        $related = Article::live()->whereKeyNot($article->id)
            ->when($tagIds->isNotEmpty(), fn ($query) => $query->whereHas('tags', fn ($query) => $query->whereIn('article_tags.id', $tagIds)))
            ->when($tagIds->isEmpty() && $article->article_category_id, fn ($query) => $query->where('article_category_id', $article->article_category_id))
            ->latest('published_at')->take(3)->get();

        return view('university.show', compact('article', 'preview', 'body', 'contents', 'related'));
    }

    /** The old /learn addresses, kept working. */
    public function learn(?string $slug = null): RedirectResponse
    {
        return redirect()->to($slug ? route('university.article', $slug) : route('university'), 301);
    }

    private function listing(Request $request, ?ArticleCategory $category = null, ?ArticleTag $tag = null, ?string $search = null)
    {
        $level = array_key_exists((string) $request->query('level'), Article::LEVELS) ? $request->query('level') : null;
        $categoryIds = $category ? [$category->id, ...$category->children()->pluck('id')] : [];

        return Article::live()
            ->with(['category.parent', 'author'])
            // A category page shows its own articles, its sub-categories' articles, and articles that list it as another category.
            ->when($category, fn ($query) => $query->where(fn ($query) => $query->whereIn('article_category_id', $categoryIds)
                ->orWhereHas('extraCategories', fn ($query) => $query->whereIn('article_categories.id', $categoryIds))))
            ->when($tag, fn ($query) => $query->whereHas('tags', fn ($query) => $query->whereIn('article_tags.id', $tag->branchIds())))
            ->when($level, fn ($query) => $query->where('level', $level))
            ->when($search, fn ($query) => $query->whereRaw('lower(title) like ?', ['%'.mb_strtolower($search).'%']))
            ->latest('published_at')
            ->paginate(12)
            ->withQueryString();
    }

    private function menu()
    {
        return ArticleCategory::whereNull('parent_id')->where('in_menu', true)
            ->whereHas('articles', fn ($query) => $query->live())
            ->orderBy('position')->get();
    }
}
