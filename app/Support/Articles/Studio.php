<?php

namespace App\Support\Articles;

use App\Http\Controllers\ComingSoonController;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/** Studio settings, and whether it runs inside the main dashboard or as its own. */
class Studio
{
    /** URL prefixes the site already uses. */
    public const RESERVED = [
        'admin', 'account', 'api', 'auth', 'build', 'calendar', 'claim', 'claims', 'contact', 'dashboard', 'explore', 'gear', 'install', 'login',
        'logout', 'manage', 'play', 'register', 'report', 'reports', 'sitemaps', 'storage', 'up', 'uploads', 'vendor',
    ];

    public const PATH_PATTERN = '/^[a-z0-9]+(?:-[a-z0-9]+)*$/';

    public const DEFAULT_SECTION = 'university';

    public const DEFAULT_FOLDER = 'articles';

    /** Author pages live at /{section}/authors/{slug}. */
    public const AUTHORS = 'authors';

    /** The Learn hub's own pages, /{section}/videos and /{section}/faqs. No category or folder can take these. */
    public const PAGES = ['videos', 'faqs'];

    /** Where the Learn hub started, before its address could be changed. Links to it still work. */
    public const FIRST_SECTION = 'learn';

    public static function section(): string
    {
        return static::usable(config('studio.public.section'), static::DEFAULT_SECTION, static::RESERVED);
    }

    public static function folder(): string
    {
        return static::usable(config('studio.public.folder'), static::DEFAULT_FOLDER, [static::AUTHORS]);
    }

    /**
     * Past addresses, newest first, so old links still 301 and links in article bodies are still recognised.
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

    public static function articlePrefix(): string
    {
        return '/'.static::section().'/'.static::folder().'/';
    }

    public static function videoPrefix(): string
    {
        return '/'.static::section().'/videos/';
    }

    /**
     * Section addresses the Learn hub had before. They forward to the current one.
     *
     * @return array<int, string>
     */
    public static function oldSections(): array
    {
        return collect([...array_column(static::history(), 'section'), self::FIRST_SECTION, self::DEFAULT_SECTION])
            ->reject(fn (string $section) => $section === static::section())
            ->unique()->values()->all();
    }

    /**
     * An address saved before the Learn hub moved, as it is now. With the section at "university",
     * /learn/videos is /university/videos; an old article folder becomes the current one.
     * Anything outside the Learn hub comes back as it was. Works with or without the leading slash.
     */
    public static function current(string $path): string
    {
        if (! preg_match('~^(/?)([a-z0-9-]+)(/[^?#]*)?([?#].*)?$~i', $path, $parts) || ! in_array(strtolower($parts[2]), static::oldSections(), true)) {
            return $path;
        }

        $rest = array_values(array_filter(explode('/', $parts[3] ?? ''), 'strlen'));
        $oldFolders = [...array_column(static::history(), 'folder'), self::DEFAULT_FOLDER];
        if ($rest && $rest[0] !== static::folder() && in_array($rest[0], $oldFolders, true)) {
            $rest[0] = static::folder();
        }

        return $parts[1].implode('/', [static::section(), ...$rest]).($parts[4] ?? '');
    }

    /** Regex fragment matching current and past article prefixes, for finding links between articles. */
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

    public static function reserved(): array
    {
        return [
            ...self::RESERVED,
            ...array_keys(ComingSoonController::PAGES),
            static::section(),
            ...static::oldSections(),
        ];
    }

    public static function path(): string
    {
        return static::usable(config('studio.path'), 'studio', static::reserved());
    }

    public static function prefix(): string
    {
        return static::separate() ? static::path() : 'admin';
    }

    /**
     * Roles allowed into the separate dashboard. The Platform admin always is.
     *
     * @return array<int, string>
     */
    public static function roles(): array
    {
        $roles = config('studio.roles');
        $roles = is_string($roles) ? json_decode($roles, true) : $roles;

        return array_values(array_filter((array) $roles, 'is_string'));
    }

    /** A separate studio also needs one of its roles. What they can do inside is still down to permissions. */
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

    /** Writers and editors with only article permissions go straight to a separate studio. */
    public static function onlyStudio(User $user): bool
    {
        if (! static::separate() || ! static::opens($user) || $user->hasRole(Role::SUPER_ADMIN) || ! $user->can('articles.view')) {
            return false;
        }

        return $user->getAllPermissions()->every(fn ($permission) => str_starts_with($permission->name, 'articles.') || $permission->name === 'dashboard.view');
    }

    /** The current page belongs to the separate studio. */
    public static function here(): bool
    {
        return static::separate() && request()->routeIs('admin.articles*', 'studio.home');
    }

    /**
     * Checked before publishing and passed to the AI.
     *
     * @return array<int, string>
     */
    public static function bannedWords(): array
    {
        return collect(preg_split('/[\r\n,]+/', (string) static::get('article_banned_words')))
            ->map(fn (string $word) => trim($word))->filter()->unique(fn ($word) => Str::lower($word))->values()->all();
    }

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
