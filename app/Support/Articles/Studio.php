<?php

namespace App\Support\Articles;

use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * The studio's own settings (Articles › Studio settings), kept in the settings table,
 * and where the studio lives: in the main dashboard, or as a dashboard of its own at
 * an address the Platform admin picks (System Settings › Article studio dashboard).
 */
class Studio
{
    /** First parts of addresses the site already uses, which a separate studio can't take. */
    public const RESERVED = [
        'admin', 'account', 'api', 'auth', 'build', 'claim', 'claims', 'dashboard', 'explore', 'install', 'learn', 'login',
        'logout', 'manage', 'play', 'register', 'reports', 'sitemaps', 'storage', 'up', 'uploads', 'vendor',
    ];

    public const PATH_PATTERN = '/^[a-z0-9]+(?:-[a-z0-9]+)*$/';

    /** The public addresses in the brief: /university, /university/{category}, /university/articles/{slug}. */
    public const DEFAULT_SECTION = 'university';

    public const DEFAULT_FOLDER = 'articles';

    /** Author pages sit beside the articles: /university/authors/{slug}. */
    public const AUTHORS = 'authors';

    /** The public section's first address part: "university" in /university/articles/{slug}. */
    public static function section(): string
    {
        return static::usable(config('studio.public.section'), static::DEFAULT_SECTION, static::RESERVED);
    }

    /** The part before an article's slug: "articles" in /university/articles/{slug}. */
    public static function folder(): string
    {
        return static::usable(config('studio.public.folder'), static::DEFAULT_FOLDER, [static::AUTHORS]);
    }

    /**
     * Addresses the section had before, newest first, so old links still land
     * (301) and links inside article bodies are still recognised.
     *
     * @return array<int, array{section: string, folder: string}>
     */
    public static function history(): array
    {
        $history = config('studio.public.history');
        $history = is_string($history) ? json_decode($history, true) : $history;

        return collect((array) $history)
            ->filter(fn ($row) => is_array($row) && is_string($row['section'] ?? null) && is_string($row['folder'] ?? null))
            ->reject(fn ($row) => $row['section'] === static::section() && $row['folder'] === static::folder())
            ->unique(fn ($row) => $row['section'].'/'.$row['folder'])
            ->values()->all();
    }

    /** "/university/articles/": what an article's address starts with. */
    public static function articlePrefix(): string
    {
        return '/'.static::section().'/'.static::folder().'/';
    }

    /**
     * A regex part matching the start of any article address, now or before,
     * for finding links between articles in their HTML.
     */
    public static function articleLinkPattern(): string
    {
        $prefixes = collect([['section' => static::section(), 'folder' => static::folder()], ...static::history()])
            ->map(fn ($row) => preg_quote('/'.$row['section'].'/'.$row['folder'].'/', '~'));

        return '(?:'.$prefixes->implode('|').')';
    }

    private static function usable(mixed $value, string $default, array $taken): string
    {
        $value = Str::lower(trim((string) $value, '/ '));

        return preg_match(self::PATH_PATTERN, $value) && ! in_array($value, $taken) ? $value : $default;
    }

    /** Its own dashboard, rather than a section of the main one. */
    public static function separate(): bool
    {
        return config('studio.mode') === 'separate';
    }

    /**
     * First address parts nothing new can take: the site's own, the "Coming soon"
     * pages, and the public article section's addresses, now and before.
     */
    public static function reserved(): array
    {
        return [
            ...self::RESERVED,
            ...array_keys(\App\Http\Controllers\ComingSoonController::PAGES),
            static::section(),
            ...array_column(static::history(), 'section'),
        ];
    }

    /** The separate dashboard's address, "studio" unless a usable one is set. */
    public static function path(): string
    {
        return static::usable(config('studio.path'), 'studio', static::reserved());
    }

    /** The first part of every studio address: /admin/articles or /studio/articles. */
    public static function prefix(): string
    {
        return static::separate() ? static::path() : 'admin';
    }

    /**
     * Roles picked to open the separate dashboard. The Platform admin always can.
     *
     * @return array<int, string>
     */
    public static function roles(): array
    {
        $roles = config('studio.roles');
        $roles = is_string($roles) ? json_decode($roles, true) : $roles;

        return array_values(array_filter((array) $roles, 'is_string'));
    }

    /**
     * Whether someone may open the studio at all. Inside the main dashboard that's
     * down to their Articles permissions alone; a separate dashboard also needs one
     * of the roles picked for it. What they can do there is still their permissions.
     */
    public static function opens(?User $user): bool
    {
        if (! $user) {
            return false;
        }
        if (! static::separate() || $user->hasRole(Role::SUPER_ADMIN)) {
            return true;
        }

        return $user->roles->pluck('name')->intersect(static::roles())->isNotEmpty();
    }

    /**
     * Someone whose admin work is all articles (a writer or editor), so with a
     * separate studio they go straight there instead of the main dashboard.
     */
    public static function onlyStudio(User $user): bool
    {
        if (! static::separate() || ! static::opens($user) || $user->hasRole(Role::SUPER_ADMIN) || ! $user->can('articles.view')) {
            return false;
        }

        return $user->getAllPermissions()->every(fn ($permission) => str_starts_with($permission->name, 'articles.') || $permission->name === 'dashboard.view');
    }

    /** This page is a screen of the separate studio (its own menu and look). */
    public static function here(): bool
    {
        return static::separate() && request()->routeIs('admin.articles*', 'studio.home');
    }

    /**
     * Words and phrases the house style rules out. Checked before publishing
     * and given to Claude. The team owns the list; it starts empty.
     *
     * @return array<int, string>
     */
    public static function bannedWords(): array
    {
        return collect(preg_split('/[\r\n,]+/', (string) static::get('article_banned_words')))
            ->map(fn (string $word) => trim($word))->filter()->unique(fn ($word) => Str::lower($word))->values()->all();
    }

    /** When the launch batch goes live, once someone has set it. */
    public static function launchAt(): ?Carbon
    {
        $value = static::get('article_launch_at');

        return $value ? rescue(fn () => Carbon::parse($value), null, report: false) : null;
    }

    public static function put(array $values): void
    {
        Setting::put($values);
    }

    private static function get(string $key): ?string
    {
        return rescue(fn () => Setting::values()[$key] ?? null, null, report: false);
    }
}
