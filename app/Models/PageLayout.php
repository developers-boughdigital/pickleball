<?php

namespace App\Models;

use App\Support\Articles\Studio;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;

/**
 * A page laid out in the page builder. Built-in pages (home, club, venue...) keep their design
 * until a layout is published for them; new pages are made entirely in the builder.
 * Rendering is in App\Support\PageBuilder\Layout.
 */
class PageLayout extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['published_at' => 'datetime'];
    }

    /**
     * The site's own pages that can be rebuilt, with a real address to show in the builder.
     * A key here is what the page's view passes to <x-site layout="...">.
     *
     * "shared": one layout serves many pages (every club, every area...). Its parts can be moved
     * but not turned into editable copies, or one club's details would show on every club's page.
     *
     * @return array<string, array{name: string, note: string, shared: bool, sample: callable(): ?string}>
     */
    public static function builtIn(): array
    {
        return [
            'home' => ['name' => 'Home', 'note' => 'The front page.', 'shared' => false, 'sample' => fn () => route('home')],
            'clubs' => ['name' => 'Clubs list', 'note' => '/explore/clubs and its filtered lists.', 'shared' => true, 'sample' => fn () => route('explore.clubs')],
            'venues' => ['name' => 'Courts and venues list', 'note' => '/explore/venues and its filtered lists.', 'shared' => true, 'sample' => fn () => route('explore.venues')],
            'coaches' => ['name' => 'Coaches', 'note' => '/explore/coaches.', 'shared' => false, 'sample' => fn () => route('explore.coaches')],
            'contact' => ['name' => 'Contact us', 'note' => '/contact. The form itself comes from Contact > Form and email.', 'shared' => false, 'sample' => fn () => route('contact')],
            'calendar' => ['name' => 'Calendar', 'note' => '/calendar and its state and city pages.', 'shared' => true, 'sample' => fn () => route('calendar')],
            'gear' => ['name' => 'Gear: Paddle Finder', 'note' => '/gear, where the Paddle Finder starts.', 'shared' => false, 'sample' => fn () => route('gear')],
            'gear-results' => ['name' => 'Gear: your top 3', 'note' => 'The Paddle Finder’s results, different for every search.', 'shared' => true, 'sample' => fn () => route('gear.results')],
            'paddle' => ['name' => 'Gear: paddle review', 'note' => 'One layout for every paddle’s review.', 'shared' => true, 'sample' => fn () => Paddle::published()->first()?->url()],
            'paddle-guide' => ['name' => 'Gear: best paddles guide', 'note' => 'One layout for every “best paddles” guide.', 'shared' => true, 'sample' => fn () => PaddleGuide::published()->first()?->url()],
            'location' => ['name' => 'Find play pages', 'note' => 'Every page under /play, from Australia down to a suburb.', 'shared' => true, 'sample' => fn () => route('play')],
            'club' => ['name' => 'Club page', 'note' => 'One layout for every club’s page.', 'shared' => true, 'sample' => fn () => ($club = Club::where('status', 'published')->first()) ? route('explore.club', $club) : null],
            'venue' => ['name' => 'Venue page', 'note' => 'One layout for every venue’s page.', 'shared' => true, 'sample' => fn () => ($venue = Venue::where('status', 'published')->first()) ? route('explore.venue', $venue) : null],
            'articles' => ['name' => 'Articles home', 'note' => 'The articles home and its topic pages.', 'shared' => true, 'sample' => fn () => url(Studio::section())],
            'article' => ['name' => 'Article page', 'note' => 'One layout for every article.', 'shared' => true, 'sample' => fn () => Article::live()->text()->latest('published_at')->first()?->url()],
            'soon' => ['name' => 'Coming soon pages', 'note' => 'Pages still being written, such as /rules and /privacy.', 'shared' => true, 'sample' => fn () => route('soon', 'rules')],
        ];
    }

    /** The layout visitors see for this page, if one has been published. */
    public static function published(string $key): ?array
    {
        $all = rescue(fn () => Cache::rememberForever('page_layouts', fn () => static::whereNotNull('published_at')->get(['key', 'html', 'css'])
            ->mapWithKeys(fn (self $layout) => [$layout->key => ['html' => (string) $layout->html, 'css' => (string) $layout->css]])
            ->all()), [], report: false);

        return $all[$key] ?? null;
    }

    public static function keyForPath(string $path): string
    {
        return 'page-'.$path;
    }

    /** Made in the builder from scratch, at an address of its own. */
    public function isNewPage(): bool
    {
        return $this->path !== null;
    }

    public function name(): string
    {
        return $this->isNewPage() ? (string) $this->title : (static::builtIn()[$this->key]['name'] ?? $this->key);
    }

    public function hasUnpublishedChanges(): bool
    {
        return $this->draft_html !== null && ($this->draft_html !== $this->html || $this->draft_css !== $this->css);
    }

    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    protected static function booted(): void
    {
        $forget = fn () => Cache::forget('page_layouts');
        static::saved($forget);
        static::deleted($forget);
    }
}
