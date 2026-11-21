<?php

namespace App\Support\Articles;

use DOMDocument;
use DOMElement;
use DOMNode;
use Illuminate\Support\Str;

/**
 * Cleans article HTML before it is saved. The body is printed unescaped on the
 * public site, so only the tags below survive: anything else that arrives (a
 * paste from Word, a script, an embed from another site) is stripped here.
 *
 * YouTube is the one embed allowed. However it arrives (the editor's own video
 * block, YouTube's "Embed" code, or that code pasted as text from a Word file)
 * it is saved in one form, from youtube-nocookie.com.
 */
class Html
{
    private const ALLOWED = [
        'p', 'h2', 'h3', 'h4', 'ul', 'ol', 'li', 'blockquote', 'strong', 'b', 'em', 'i', 'u', 's', 'a', 'br', 'hr', 'code', 'pre',
        'table', 'caption', 'colgroup', 'col', 'thead', 'tbody', 'tfoot', 'tr', 'th', 'td', 'img', 'figure', 'figcaption',
    ];

    /** Removed along with everything inside them. */
    private const DROPPED = ['script', 'style', 'iframe', 'object', 'embed', 'form', 'noscript', 'template', 'svg', 'math', 'head', 'title', 'meta', 'link', 'video', 'audio'];

    private const YOUTUBE_ID = '~(?:youtube(?:-nocookie)?\.com/(?:embed/|watch\?(?:.*&)?v=|shorts/|live/)|youtu\.be/)([\w-]{11})~i';

    public static function clean(?string $html): string
    {
        if (blank($html)) {
            return '';
        }

        $dom = new DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8"?><div id="article-root">'.$html.'</div>', LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);
        $root = $dom->getElementById('article-root');

        if (! $root) {
            return e(strip_tags($html));
        }

        static::cleanChildren($root);

        $clean = '';
        foreach ($root->childNodes as $child) {
            $clean .= $dom->saveHTML($child);
        }

        return trim($clean);
    }

    /** The 11-character video id in a YouTube link or embed code, or null. */
    public static function youtubeId(?string $text): ?string
    {
        return preg_match(self::YOUTUBE_ID, (string) $text, $match) ? $match[1] : null;
    }

    /** A video block as the editor reads it and the site shows it. */
    public static function youtubeHtml(string $id, ?string $title = null): string
    {
        return '<div data-youtube-video=""><iframe src="https://www.youtube-nocookie.com/embed/'.$id.'" title="'.e($title ?: 'YouTube video').'"'
            .' width="640" height="360" loading="lazy" allowfullscreen="true"'
            .' allow="accelerometer; clipboard-write; encrypted-media; gyroscope; picture-in-picture"></iframe></div>';
    }

    private static function cleanChildren(DOMNode $parent): void
    {
        foreach (iterator_to_array($parent->childNodes) as $node) {
            if ($node->nodeType === XML_TEXT_NODE) {
                continue;
            }
            if (! $node instanceof DOMElement) {
                $parent->removeChild($node);

                continue;
            }

            $tag = strtolower($node->tagName);

            if ($video = static::videoIn($node, $tag)) {
                $parent->replaceChild(static::fragment($node->ownerDocument, static::youtubeHtml(...$video)), $node);

                continue;
            }

            if (in_array($tag, self::DROPPED)) {
                $parent->removeChild($node);

                continue;
            }

            static::cleanChildren($node);

            if (in_array($tag, self::ALLOWED)) {
                static::cleanAttributes($node, $tag) || $parent->removeChild($node);

                continue;
            }

            // An h1 would compete with the page title; anything else unknown is unwrapped and its text kept.
            $replacement = $tag === 'h1' ? $node->ownerDocument->createElement('h2') : $node->ownerDocument->createDocumentFragment();
            while ($node->firstChild) {
                $replacement->appendChild($node->firstChild);
            }
            $replacement->hasChildNodes() ? $parent->replaceChild($replacement, $node) : $parent->removeChild($node);
        }
    }

    /**
     * [id, title] when this element is a YouTube video in any of its forms:
     * an iframe, the editor's wrapper around one, or a paragraph that holds
     * nothing but YouTube's embed code as text.
     *
     * @return array{0: string, 1: ?string}|null
     */
    private static function videoIn(DOMElement $node, string $tag): ?array
    {
        $iframe = match (true) {
            $tag === 'iframe' => $node,
            $tag === 'div' && $node->hasAttribute('data-youtube-video') => $node->getElementsByTagName('iframe')->item(0),
            default => null,
        };

        if ($iframe instanceof DOMElement) {
            $id = static::youtubeId($iframe->getAttribute('src'));

            return $id ? [$id, $iframe->getAttribute('title') ?: null] : null;
        }

        if ($tag === 'p' && preg_match('~^\s*<iframe\b[^>]*\bsrc="([^"]+)"[^>]*>\s*</iframe>\s*$~i', $node->textContent, $code) && $id = static::youtubeId($code[1])) {
            preg_match('~\btitle="([^"]*)"~i', $node->textContent, $title);

            return [$id, $title[1] ?? null];
        }

        return null;
    }

    private static function fragment(DOMDocument $dom, string $html): DOMNode
    {
        $fragment = $dom->createDocumentFragment();
        $holder = new DOMDocument;
        @$holder->loadHTML('<?xml encoding="utf-8"?><div id="h">'.$html.'</div>', LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);
        foreach ($holder->getElementById('h')->childNodes as $child) {
            $fragment->appendChild($dom->importNode($child, true));
        }

        return $fragment;
    }

    /** Strips every attribute except the few each tag needs. False when the element should go altogether. */
    private static function cleanAttributes(DOMElement $node, string $tag): bool
    {
        $keep = [];

        if ($tag === 'a') {
            $href = trim($node->getAttribute('href'));
            // Links to web pages, email, phone, or a path on this site. No javascript: or data: links.
            if (preg_match('~^(https?://|mailto:|tel:|/(?!/)|#)~i', $href)) {
                $keep['href'] = $href;
                if (Str::startsWith(strtolower($href), 'http') && ! Str::startsWith($href, config('app.url'))) {
                    $keep += ['target' => '_blank', 'rel' => 'noopener'];
                }
            }
        }

        if ($tag === 'img') {
            $src = trim($node->getAttribute('src'));
            // Our own uploads, or an https image. Pasted images arrive as data: URLs and are dropped.
            if (! preg_match('~^(/uploads/|https://)~i', $src) || Str::contains($src, ['"', '<'])) {
                return false;
            }
            $keep = ['src' => $src, 'alt' => Str::limit(trim($node->getAttribute('alt')), 200, ''), 'loading' => 'lazy'];
        }

        if (in_array($tag, ['th', 'td'])) {
            foreach (['colspan', 'rowspan'] as $span) {
                $value = (int) $node->getAttribute($span);
                $value > 1 && $value <= 20 && $keep[$span] = (string) $value;
            }
        }

        foreach (iterator_to_array($node->attributes) as $attribute) {
            $node->removeAttribute($attribute->name);
        }
        foreach ($keep as $name => $value) {
            $node->setAttribute($name, $value);
        }

        return true;
    }
}
