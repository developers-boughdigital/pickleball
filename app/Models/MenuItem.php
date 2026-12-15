<?php

namespace App\Models;

use App\Support\Articles\Studio;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Once;

class MenuItem extends Model
{
    protected $guarded = ['id'];

    /** Key => [name, where it shows, whether links nest under headings]. */
    public const MENUS = [
        'main' => ['Main menu', 'The links across the top of every page. On phones they fold into "Menu".', false],
        'header_link' => ['Header link', 'The link beside Sign in at the top right, on wide screens.', false],
        'footer' => ['Footer', 'The columns at the foot of every page. Top-level items are the column headings and the links go under them.', true],
    ];

    /** What each menu starts with: [label, address, also highlighted on, links under it]. */
    public const DEFAULTS = [
        'main' => [
            ['Find play', '/play', 'explore/venues'],
            ['Clubs', '/explore/clubs'],
            ['Coaches', '/explore/coaches'],
            ['Calendar', '/calendar'],
            ['Learn', '/learn'],
            ['Gear', '/gear'],
        ],
        'header_link' => [
            ['For clubs', '/for-clubs'],
            ['For coaches', '/for-coaches'],
        ],
        'footer' => [
            ['Play', null, null, [['Courts', '/explore/venues'], ['Sessions', '/sessions'], ['Calendar', '/calendar'], ['Find my level', '/find-my-level']]],
            ['Clubs and coaches', null, null, [['Clubs', '/explore/clubs'], ['Coaches', '/explore/coaches'], ['For clubs', '/for-clubs'], ['For coaches', '/for-coaches']]],
            ['Learn and gear', null, null, [['Learn', '/learn'], ['Guides', '/learn/articles'], ['Videos', '/learn/videos'], ['FAQs', '/learn/faqs'], ['Rules', '/rules'], ['Gear', '/gear']]],
            ['Help', null, null, [['Contact', '/contact'], ['Report a mistake', '/play#tell-us'], ['Privacy', '/privacy'], ['Terms', '/terms']]],
        ],
    ];

    protected function casts(): array
    {
        return ['new_tab' => 'boolean', 'visible' => 'boolean'];
    }

    protected static function booted(): void
    {
        $forget = function () {
            Cache::forget('menus');
            Once::flush();
        };
        static::saved($forget);
        static::deleted($forget);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('position')->orderBy('id');
    }

    /**
     * The visible links in one menu, for the site header and footer. Read on every page,
     * so cached as plain arrays (the cache won't unserialize objects).
     *
     * @return list<array{label: string, url: ?string, new_tab: bool, active_on: list<string>, children: list<array>}>
     */
    public static function tree(string $menu): array
    {
        $menus = once(fn () => rescue(fn () => Cache::rememberForever('menus', function () {
            $items = static::where('visible', true)->orderBy('position')->orderBy('id')->get();
            $build = fn ($parentId) => $items->where('parent_id', $parentId)->values();

            return $items->whereNull('parent_id')->groupBy('menu')->map(fn ($top) => $top->map(fn (self $item) => [
                ...$item->toLink(),
                'children' => $build($item->id)->map(fn (self $child) => [...$child->toLink(), 'children' => []])->all(),
            ])->values()->all())->all();
        }), null, report: false));

        // No table yet (before install or migrate): show the built-in menus.
        return $menus === null ? static::defaultTree($menu) : ($menus[$menu] ?? []);
    }

    /**
     * "/play" and "/#for-clubs" become full addresses; outside links and "#..." stay as written.
     * A link into the Learn hub follows it when System Settings moves it (/learn becomes /university).
     */
    public static function href(?string $url): ?string
    {
        if (blank($url) || preg_match('~^(https?:|mailto:|tel:|#)~i', $url)) {
            return $url ?: null;
        }

        return url(Studio::current($url));
    }

    /** Is this link the page being viewed? Its own address or one of its "also highlighted on" ones. */
    public static function isActive(array $link, string $path): bool
    {
        if (! $link['url'] || str_contains($link['url'], '#') || preg_match('~^[a-z]+:~i', $link['url'])) {
            return false;
        }

        $path = PageMeta::normalise($path);

        foreach ([$link['url'], ...$link['active_on']] as $address) {
            $address = PageMeta::normalise(Studio::current($address));
            if ($address === '/' ? $path === '/' : ($path === $address || str_starts_with($path, $address.'/'))) {
                return true;
            }
        }

        return false;
    }

    /** Put a menu back to how it shipped. */
    public static function restoreDefaults(string $menu): void
    {
        static::where('menu', $menu)->whereNull('parent_id')->get()->each->delete();

        foreach (self::DEFAULTS[$menu] ?? [] as $position => $item) {
            $parent = static::create(static::fromDefault($menu, $item, $position));

            foreach ($item[3] ?? [] as $childPosition => $child) {
                static::create([...static::fromDefault($menu, $child, $childPosition), 'parent_id' => $parent->id]);
            }
        }
    }

    private function toLink(): array
    {
        return [
            'label' => $this->label,
            'url' => $this->url,
            'new_tab' => $this->new_tab,
            'active_on' => array_values(array_filter(array_map('trim', explode(',', (string) $this->active_on)))),
        ];
    }

    private static function fromDefault(string $menu, array $item, int $position): array
    {
        return ['menu' => $menu, 'label' => $item[0], 'url' => $item[1] ?? null, 'active_on' => $item[2] ?? null, 'position' => $position];
    }

    private static function defaultTree(string $menu): array
    {
        $link = fn (array $item) => ['label' => $item[0], 'url' => $item[1] ?? null, 'new_tab' => false, 'active_on' => array_filter([$item[2] ?? null])];

        return array_map(fn (array $item) => [...$link($item), 'children' => array_map(fn ($child) => [...$link($child), 'children' => []], $item[3] ?? [])], self::DEFAULTS[$menu] ?? []);
    }
}
