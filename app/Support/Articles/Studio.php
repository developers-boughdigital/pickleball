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
        'logout', 'manage', 'play', 'register', 'reports', 'sitemaps', 'storage', 'university', 'up', 'uploads', 'vendor',
    ];

    public const PATH_PATTERN = '/^[a-z0-9]+(?:-[a-z0-9]+)*$/';

    /** Its own dashboard, rather than a section of the main one. */
    public static function separate(): bool
    {
        return config('studio.mode') === 'separate';
    }

    /** Addresses a separate studio can't use: the reserved ones and the "Coming soon" pages. */
    public static function reserved(): array
    {
        return [...self::RESERVED, ...array_keys(\App\Http\Controllers\ComingSoonController::PAGES)];
    }

    /** The separate dashboard's address, "studio" unless a usable one is set. */
    public static function path(): string
    {
        $path = Str::lower(trim((string) config('studio.path'), '/ '));

        return preg_match(self::PATH_PATTERN, $path) && ! in_array($path, static::reserved()) ? $path : 'studio';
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
