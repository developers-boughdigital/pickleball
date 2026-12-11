<?php

namespace App\Http\Controllers;

use App\Models\Article;
use App\Models\Club;
use App\Models\Paddle;
use App\Models\PaddleGuide;
use App\Models\PageLayout;
use App\Models\Venue;
use App\Support\Area;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/** Cached against the directory version, so listing changes show up straight away. */
class SitemapController extends Controller
{
    public const TYPES = ['pages', 'locations', 'venues', 'clubs', 'articles', 'gear'];

    public function index(): Response
    {
        $lastmod = $this->lastModified();
        $body = view('sitemap.index', [
            'sitemaps' => collect(self::TYPES)->map(fn (string $type) => ['loc' => route('sitemap.type', $type), 'lastmod' => $lastmod]),
        ])->render();

        return $this->xml($body);
    }

    public function show(string $type): Response
    {
        abort_unless(in_array($type, self::TYPES), 404);

        // Articles can go live on a schedule, so they aren't cached with the directory.
        if ($type === 'articles') {
            return $this->xml(view('sitemap.urls', ['urls' => $this->articles()])->render());
        }
        // Gear pages change with paddle edits, not the directory, so they aren't cached either.
        if ($type === 'gear') {
            return $this->xml(view('sitemap.urls', ['urls' => $this->gear()])->render());
        }

        $body = Cache::remember("sitemap:{$type}:{$this->fingerprint()}", now()->addDay(), fn () => view('sitemap.urls', [
            'urls' => match ($type) {
                'pages' => $this->pages(),
                'locations' => $this->locations(),
                'venues' => $this->listings(Venue::class, 'explore.venue'),
                'clubs' => $this->listings(Club::class, 'explore.club'),
            },
        ])->render());

        return $this->xml($body);
    }

    public function robots(): Response
    {
        // Keep staging and local copies out of search results.
        $lines = app()->isProduction()
            ? ['User-agent: *', 'Disallow: /admin', 'Disallow: /dashboard', 'Disallow: /install', 'Disallow: /reports', '', 'Sitemap: '.route('sitemap')]
            : ['User-agent: *', 'Disallow: /'];

        return response(implode("\n", $lines)."\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    /** @return Collection<int, array{loc: string, lastmod?: ?string}> */
    private function pages(): Collection
    {
        return collect(['home', 'play', 'learn', 'calendar', 'contact', 'explore.clubs', 'explore.venues'])->map(fn (string $route) => ['loc' => route($route), 'lastmod' => $this->lastModified()])
            // Pages made in the page builder.
            ->concat(PageLayout::whereNotNull('path')->whereNotNull('published_at')->get()->map(fn (PageLayout $page) => ['loc' => url($page->path), 'lastmod' => $this->w3c((string) $page->published_at)]));
    }

    /** Every state, city, council and suburb that has something published in it. */
    private function locations(): Collection
    {
        $rows = collect([Venue::class, Club::class])->flatMap(fn (string $model) => $model::query()->visible()->whereNotNull('state')
            ->select('state', 'city', 'council', 'suburb')->selectRaw('max(updated_at) as updated_at')
            ->groupBy('state', 'city', 'council', 'suburb')->toBase()->get());

        $areas = [];
        foreach ($rows as $row) {
            // Each level only exists when the one above it does.
            $levels = [$row->state, $row->city, $row->city ? $row->council : null, $row->city && $row->council ? $row->suburb : null];
            for ($depth = 1; $depth <= 4 && $levels[$depth - 1] !== null; $depth++) {
                $url = Area::make(...array_pad(array_slice($levels, 0, $depth), 4, null))->url();
                $areas[$url] = max($areas[$url] ?? '', (string) $row->updated_at);
            }
        }

        return collect($areas)->map(fn (string $updated, string $url) => ['loc' => $url, 'lastmod' => $this->w3c($updated)])->sortKeys()->values();
    }

    private function listings(string $model, string $route): Collection
    {
        return $model::query()->visible()->orderBy('slug')->get(['slug', 'updated_at'])
            ->map(fn ($listing) => ['loc' => route($route, $listing), 'lastmod' => $listing->updated_at?->toW3cString()]);
    }

    private function gear(): Collection
    {
        $paddles = Paddle::published()->get(['slug', 'updated_at']);
        $guides = PaddleGuide::published()->get(['slug', 'updated_at']);
        $latest = $paddles->concat($guides)->max('updated_at')?->toW3cString();

        return collect(['gear', 'gear.paddles', 'gear.guides', 'gear.brands', 'gear.scoring'])->map(fn (string $route) => ['loc' => route($route), 'lastmod' => $latest])
            ->concat($paddles->map(fn (Paddle $paddle) => ['loc' => route('gear.paddle', $paddle), 'lastmod' => $paddle->updated_at?->toW3cString()]))
            ->concat($guides->map(fn (PaddleGuide $guide) => ['loc' => route('gear.guide', $guide), 'lastmod' => $guide->updated_at?->toW3cString()]));
    }

    private function articles(): Collection
    {
        $articles = Article::live()->text()->latest('published_at')->get(['slug', 'type', 'updated_at']);

        // The videos sit with the guides: both are the Resource hub's.
        $videos = Article::live()->videos()->latest('published_at')->get(['slug', 'type', 'updated_at']);

        return $articles->map(fn (Article $article) => ['loc' => $article->url(), 'lastmod' => $article->updated_at?->toW3cString()])
            ->when($articles->isNotEmpty(), fn (Collection $urls) => $urls->prepend(['loc' => route('university'), 'lastmod' => $articles->max('updated_at')?->toW3cString()]))
            ->when($videos->isNotEmpty(), fn (Collection $urls) => $urls->push(['loc' => route('videos'), 'lastmod' => $videos->max('updated_at')?->toW3cString()]))
            ->concat($videos->map(fn (Article $video) => ['loc' => $video->url(), 'lastmod' => $video->updated_at?->toW3cString()]));
    }

    /** Directory version plus counts, to catch changes made without model events. */
    private function fingerprint(): string
    {
        return md5(Venue::directoryVersion().collect([Venue::class, Club::class])->map(fn (string $model) => $model::withTrashed()
            ->selectRaw("count(*) as total, sum(case when status = 'published' and deleted_at is null then 1 else 0 end) as live, max(updated_at) as updated, max(deleted_at) as deleted")
            ->toBase()->first())->toJson().PageLayout::max('updated_at'));
    }

    private function lastModified(): ?string
    {
        return $this->w3c(collect([Venue::class, Club::class])->map(fn (string $model) => (string) $model::query()->visible()->max('updated_at'))->max());
    }

    private function w3c(?string $timestamp): ?string
    {
        return $timestamp ? Carbon::parse($timestamp)->toW3cString() : null;
    }

    private function xml(string $body): Response
    {
        return response($body, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }
}
