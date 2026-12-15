<?php

namespace App\Models;

use App\Support\Articles\Studio;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/** Custom search title and description for one page, keyed by path. */
class PageMeta extends Model
{
    protected $table = 'page_meta';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['noindex' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::saved(fn () => Cache::forget('page_meta'));
        static::deleted(fn () => Cache::forget('page_meta'));
    }

    /** "/play/vic/", "play/vic" and "https://site/play/vic" all become "play/vic"; the home page is "/". */
    public static function normalise(string $path): string
    {
        $path = trim((string) parse_url($path, PHP_URL_PATH), '/');

        return $path === '' ? '/' : strtolower($path);
    }

    public static function forPath(string $path): ?self
    {
        // Read on every public page, so cached. Plain arrays because the cache
        // won't unserialize objects (see serializable_classes in config/cache.php).
        $all = rescue(fn () => Cache::rememberForever('page_meta', fn () => static::all(['path', 'title', 'description', 'noindex'])
            ->mapWithKeys(fn (self $page) => [$page->path => $page->only(['path', 'title', 'description', 'noindex'])])
            ->all()), [], report: false);

        $path = static::normalise($path);
        // A page in the Learn hub keeps its settings when System Settings moves the hub.
        $row = $all[$path] ?? collect($all)->first(fn (array $row, string $key) => static::normalise(Studio::current($key)) === $path);

        return $row ? (new static)->forceFill($row) : null;
    }
}
