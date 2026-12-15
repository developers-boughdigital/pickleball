<?php

namespace App\Http\Controllers;

use App\Models\Article;
use App\Models\ArticleCategory;
use App\Models\Club;
use App\Models\Faq;
use App\Models\Venue;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * The Resource hub at /{section} (System Settings, "Public article pages"): the way in to the guides (the articles section) and the Video hub.
 * A search here looks through both.
 */
class LearnController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q')) ?: null;

        return view('learn.index', [
            'search' => $search,
            'results' => $search ? $this->search($search) : null,
            // The same topics as the guides' own menu, with their descriptions.
            'topics' => ArticleCategory::whereNull('parent_id')->where('in_menu', true)->where('active', true)
                ->whereHas('articles', fn ($query) => $query->live()->text())
                ->orderBy('position')->get(),
            'guides' => Article::live()->text()->with('category.parent')->latest('published_at')->take(3)->get(),
            'videos' => Article::live()->videos()->with('category.parent')->latest('published_at')->take(3)->get(),
            'counts' => rescue(fn () => ['venues' => Venue::query()->visible()->count(), 'clubs' => Club::query()->visible()->count()], ['venues' => 0, 'clubs' => 0], report: false),
        ]);
    }

    /** The FAQs page: the questions from Content > FAQs, by topic, with a search. */
    public function faqs(Request $request): View
    {
        $search = trim((string) $request->string('q')->limit(80, '')) ?: null;

        return view('learn.faqs', [
            'search' => $search,
            'groups' => Faq::forFaqPage($search),
            // The topic list stays whole while searching, so it never jumps about.
            'topics' => $search ? Faq::forFaqPage()->keys() : null,
        ]);
    }

    /** @return array{guides: Collection, guideCount: int, videos: Collection, videoCount: int} */
    private function search(string $search): array
    {
        $like = '%'.mb_strtolower($search).'%';

        $guides = Article::live()->text()->with('category.parent')->whereRaw('lower(title) like ?', [$like])->latest('published_at');
        $videos = Article::live()->videos()->with('category.parent')
            ->where(fn ($query) => $query->whereRaw('lower(title) like ?', [$like])->orWhereRaw('lower(excerpt) like ?', [$like]))
            ->latest('published_at');

        return [
            'guides' => (clone $guides)->take(6)->get(),
            'guideCount' => $guides->count(),
            'videos' => (clone $videos)->take(6)->get(),
            'videoCount' => $videos->count(),
        ];
    }
}
