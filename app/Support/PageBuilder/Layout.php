<?php

namespace App\Support\PageBuilder;

use App\Models\PageLayout;
use App\Support\Articles\Shortcodes;

/**
 * Puts a page together from its builder layout.
 *
 * A page's own view still renders as before; parts that can be moved are wrapped in
 * <x-block name="..." label="...">, which leaves a marker comment around them. When a
 * layout is published, its live-block placeholders are filled with those parts and the
 * rest of the layout is the editor's own HTML. A view with no markers is one block, "content".
 */
class Layout
{
    public const BLOCK_NAME = '~^[a-z0-9][a-z0-9.-]{0,60}$~';

    private const MARKED = '~<!--block:([a-z0-9][a-z0-9.-]*)\|(.*?)-->(.*?)<!--/block:\1-->~s';

    private const PLACEHOLDER = '~<div data-live-block="([a-z0-9][a-z0-9.-]*)"></div>~';

    public static function render(string $key, string $content): string
    {
        // The builder reads the page this way to show each block as it really looks.
        if (static::readingBlocks()) {
            return str_contains($content, '<!--block:') ? $content : '<!--block:content|Page content|this page’s lists, search and filters-->'.$content.'<!--/block:content-->';
        }

        [$layout, $draft] = static::layoutFor($key);
        if (! $layout) {
            return preg_replace('~<!--/?block:[^>]*-->~', '', $content);
        }

        $blocks = static::blocks($content);
        // Shortcodes typed into the layout ([contact-form id="..."] and the rest) become the real thing.
        // Only the editor's own HTML is read for them, never the live blocks filled in below.
        $html = preg_replace_callback(self::PLACEHOLDER, fn (array $match) => $blocks[$match[1]]['html'] ?? '', Shortcodes::render($layout['html']));

        return ($draft ? view('page-builder.draft-banner', ['key' => $key])->render() : '')
            .($layout['css'] !== '' ? '<style>'.$layout['css'].'</style>' : '')
            .$html;
    }

    /**
     * The movable parts of a page, in page order.
     *
     * @return array<string, array{label: string, html: string}>
     */
    public static function blocks(string $content): array
    {
        if (! preg_match_all(self::MARKED, $content, $matches, PREG_SET_ORDER)) {
            return ['content' => ['label' => 'Page content', 'html' => $content]];
        }

        $blocks = [];
        foreach ($matches as [, $name, $label, $html]) {
            // "Label|what it depends on"; only the label matters here.
            $blocks[$name] = ['label' => explode('|', $label)[0], 'html' => $html];
        }

        return $blocks;
    }

    /** @return array{0: ?array{html: string, css: string}, 1: bool} the layout, and whether it's the draft */
    private static function layoutFor(string $key): array
    {
        if (request()->query('layout') === 'draft' && auth()->user()?->can('pages.view')) {
            $saved = PageLayout::firstWhere('key', $key);
            if ($saved?->draft_html !== null) {
                return [['html' => $saved->draft_html, 'css' => (string) $saved->draft_css], true];
            }
        }

        return [PageLayout::published($key), false];
    }

    private static function readingBlocks(): bool
    {
        return request()->query('builder') === 'blocks' && auth()->user()?->can('pages.view');
    }
}
