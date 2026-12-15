<?php

namespace App\Support;

/**
 * The site's logo, the words after it and the browser-tab icon (System Settings > Logo and name).
 * The settings page shows a live copy of this; resources/js/forms.js has the same rules.
 */
class Brand
{
    /** The name for screen readers and the admin sidebar: the words after the logo, else the app name. */
    public static function text(): string
    {
        return trim((string) config('app.logo_text')) ?: (string) config('app.name');
    }

    /** True when no words are typed in Settings, so the logo stands alone. */
    public static function logoOnly(): bool
    {
        return trim((string) config('app.logo_text')) === '';
    }

    /**
     * The typed words stacked a line each: the last one darkest, the one before it coloured,
     * any earlier ones small. All three are empty when nothing is typed.
     *
     * @return array{small: string, middle: string, last: string}
     */
    public static function lines(): array
    {
        $words = preg_split('/\s+/', trim((string) config('app.logo_text')), -1, PREG_SPLIT_NO_EMPTY);

        $last = (string) array_pop($words);
        $middle = (string) array_pop($words);

        return ['small' => implode(' ', $words), 'middle' => $middle, 'last' => $last];
    }

    /** The browser-tab icon: the one uploaded in Settings, else the site's mark (images/favicon.png). */
    public static function favicon(): string
    {
        return asset(config('app.favicon') ?: 'images/favicon.png');
    }
}
