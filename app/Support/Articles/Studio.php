<?php

namespace App\Support\Articles;

use App\Models\Setting;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/** The studio's own settings (Articles › Studio settings), kept in the settings table. */
class Studio
{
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
