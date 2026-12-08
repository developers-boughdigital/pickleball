<?php

namespace App\Support\PageBuilder;

use DOMDocument;
use DOMElement;
use DOMNode;

/**
 * Builder layouts are printed as they are, so the HTML and CSS are cleaned when saved.
 * Editors get any layout and styling they like, but nothing that runs code.
 */
class Sanitizer
{
    /** Removed with everything inside them. */
    private const DROPPED = [
        'script', 'style', 'link', 'meta', 'base', 'title', 'head', 'noscript', 'template',
        'object', 'embed', 'applet', 'frame', 'frameset', 'math',
    ];

    /** Icons and drawings: shapes only. No <use>, <image>, <foreignObject> or animation, which can load or run things. */
    private const SVG_TAGS = ['svg', 'g', 'path', 'circle', 'ellipse', 'line', 'polyline', 'polygon', 'rect', 'title', 'desc', 'defs', 'lineargradient', 'radialgradient', 'stop', 'clippath'];

    /** Attributes that hold an address, checked against SAFE_URL. */
    private const URL_ATTRIBUTES = ['href', 'src', 'xlink:href', 'poster', 'background', 'cite'];

    /** Embeds people actually put on a page: videos and maps. */
    private const IFRAME_HOSTS = ['www.youtube.com', 'youtube.com', 'www.youtube-nocookie.com', 'player.vimeo.com', 'maps.google.com', 'www.google.com'];

    private const SAFE_URL = '~^(?:https?:|mailto:|tel:|/|#|\?|\.|[\w-]+(?:[/?#.]|$))~i';

    private const SAFE_DATA_IMAGE = '~^data:image/(?:png|jpe?g|gif|webp);base64,[a-z0-9+/=\s]+$~i';

    public static function html(?string $html): string
    {
        if (blank($html)) {
            return '';
        }

        $dom = new DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8"?><div id="builder-root">'.$html.'</div>', LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);
        $root = $dom->getElementById('builder-root');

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

    public static function css(?string $css): string
    {
        $css = (string) $css;
        // Nothing may close the <style> tag the CSS is printed in.
        $css = str_replace('<', '', $css);
        $css = preg_replace('~/\*.*?\*/~s', '', $css);
        $css = preg_replace('~@(?:import|charset|namespace)[^;]*;?~i', '', $css);

        // A url() ends at the ")" before a separator, so "url(javascript:alert(1))" is taken whole.
        $css = preg_replace_callback('~url\((.*?)\)(?=\s*(?:[;,}!]|$))~is', function (array $match) {
            $url = trim($match[1], " \t\n\r'\"");

            return static::safeUrl($url) || preg_match(self::SAFE_DATA_IMAGE, $url) ? 'url("'.str_replace('"', '%22', $url).'")' : 'none';
        }, $css);

        // Old browser tricks for running script from CSS.
        $css = preg_replace('~expression\s*\(|javascript:|vbscript:|-moz-binding|behavior\s*:~i', '', $css);

        return trim($css);
    }

    private static function cleanChildren(DOMNode $parent, bool $inSvg = false): void
    {
        foreach (iterator_to_array($parent->childNodes) as $node) {
            if ($node->nodeType === XML_TEXT_NODE) {
                continue;
            }
            if (! $node instanceof DOMElement) {
                $parent->removeChild($node); // comments too: the page's own block markers use them

                continue;
            }

            $tag = strtolower($node->tagName);

            $unwanted = in_array($tag, self::DROPPED)
                || ($inSvg && ! in_array($tag, self::SVG_TAGS))
                || ($tag === 'iframe' && ! static::allowedIframe($node))
                || ($tag === 'form' && ! static::allowedForm($node));

            if ($unwanted) {
                $parent->removeChild($node);

                continue;
            }

            // A live block is a placeholder the server fills in; whatever is inside is dropped.
            if ($node->hasAttribute('data-live-block')) {
                $name = $node->getAttribute('data-live-block');
                if (! preg_match(Layout::BLOCK_NAME, $name)) {
                    $parent->removeChild($node);

                    continue;
                }
                $placeholder = $node->ownerDocument->createElement('div');
                $placeholder->setAttribute('data-live-block', $name);
                $parent->replaceChild($placeholder, $node);

                continue;
            }

            static::cleanAttributes($node);
            static::cleanChildren($node, $inSvg || $tag === 'svg');
        }
    }

    private static function cleanAttributes(DOMElement $element): void
    {
        foreach (iterator_to_array($element->attributes) as $attribute) {
            $name = strtolower($attribute->name);
            $value = trim($attribute->value);

            $unsafe = str_starts_with($name, 'on')
                // Alpine runs on every public page: x-data, @click and :class are code.
                || preg_match('~^(?:x-|@|:)~', $name)
                || in_array($name, ['srcdoc', 'formaction', 'srcset', 'data-live-block'])
                || ($name === 'action' && strtolower($element->tagName) !== 'form') // a form's own is checked in allowedForm()
                || (in_array($name, self::URL_ATTRIBUTES) && ! static::safeUrl($value) && ! ($name === 'src' && preg_match(self::SAFE_DATA_IMAGE, $value)));

            if ($unsafe) {
                $element->removeAttribute($attribute->name);
            } elseif ($name === 'style') {
                $element->setAttribute('style', static::css($value));
            }
        }

        // Links that open a new tab can't reach back into this one.
        if (strtolower($element->tagName) === 'a' && $element->getAttribute('target') === '_blank') {
            $element->setAttribute('rel', 'noopener');
        }
    }

    /**
     * Search forms only: they send people to a page on this site with what they typed in the
     * address. Nothing is posted, so there's no login or payment form to fake.
     */
    private static function allowedForm(DOMElement $form): bool
    {
        $action = trim($form->getAttribute('action'));
        $host = parse_url($action, PHP_URL_HOST);
        $sameSite = $action === '' || (str_starts_with($action, '/') && ! str_starts_with($action, '//')) || $host === request()->getHost();

        return strtolower($form->getAttribute('method') ?: 'get') === 'get' && $sameSite && static::safeUrl($action);
    }

    private static function allowedIframe(DOMElement $iframe): bool
    {
        $host = parse_url($iframe->getAttribute('src'), PHP_URL_HOST);

        return str_starts_with($iframe->getAttribute('src'), 'https://') && in_array($host, self::IFRAME_HOSTS, true);
    }

    private static function safeUrl(string $url): bool
    {
        // Browsers ignore tabs and newlines inside a scheme ("java\tscript:"), so judge it without them.
        $url = preg_replace('~[\x00-\x20]+~', '', $url);

        return $url === '' || (preg_match(self::SAFE_URL, $url) && ! preg_match('~^[\w+.-]*script:~i', $url) && ! str_starts_with(strtolower($url), 'data:'));
    }
}
