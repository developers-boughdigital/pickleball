<?php

namespace App\Support\Email;

use App\Models\EmailTemplate;
use App\Support\Articles\Studio;
use TijsVerkoyen\CssToInlineStyles\CssToInlineStyles;

/**
 * Turns an email template into an email that looks right in Gmail, Outlook, Apple Mail and on
 * phones:
 *
 *  1. tags are filled in: [name] with the answer (escaped), [all-fields] with a table of answers,
 *     [email-text] with the form's own wording as paragraphs;
 *  2. addresses on this site ("/contact", "/uploads/...") are written out in full;
 *  3. every plain CSS rule is copied onto its elements as style="", since many email apps drop
 *     stylesheets, while the @media rules for phones stay in <style> marked !important so they
 *     win over those inline styles;
 *  4. in those phone rules the builder's #id styles become classes, because Gmail ignores ids;
 *  5. Outlook on Windows, which ignores max-width, gets a fixed 600px table around the sheet.
 *
 * It also writes the plain-text copy that goes with the HTML.
 */
class EmailDesign
{
    /**
     * @param  array<string, string>  $values  what each tag stands for, by tag name, as plain text
     * @param  list<array{label: string, value: string}>  $answers  for [all-fields]
     * @param  string  $formText  the form's own wording, tags already filled in, for [email-text]
     * @param  list<string>  $footnote  small lines under the email (when it was sent, how to reply...)
     * @return array{html: string, text: string}
     */
    public static function render(EmailTemplate $template, array $values, array $answers = [], string $formText = '', array $footnote = []): array
    {
        $body = static::fillTags((string) $template->html, $values, $answers, $formText);
        $body = static::siteLogo($body);
        $body = static::fullAddresses($body);

        $text = static::plainText($body, $footnote);

        // Comments out first: one that mentions "@media" would confuse the split below.
        $css = preg_replace('~/\*.*?\*/~s', '', static::baseCss()."\n".(string) $template->css);
        [$body, $phoneCss] = static::idsToClasses($body, static::phoneCss($css));

        $preheader = $template->preheader ? static::fillInline($template->preheader, $values) : '';
        $html = static::document($body, $phoneCss, $preheader, $footnote);

        $html = (new CssToInlineStyles)->convert($html, static::withoutMedia($css));

        return ['html' => static::outlookSheet($html), 'text' => $text];
    }

    /** The shared look (resources/css/email-base.css), also shown in the builder's canvas. */
    public static function baseCss(): string
    {
        static $css;

        return $css ??= (string) file_get_contents(resource_path('css/email-base.css'));
    }

    private static function fillTags(string $html, array $values, array $answers, string $formText): string
    {
        $blocks = [
            'all-fields' => static::answersTable($answers),
            'email-text' => static::paragraphs($formText),
        ];

        // A block tag on its own in its box becomes a table or paragraphs. They go in last, so
        // nothing a visitor typed is ever read as a tag.
        $found = [];
        $html = preg_replace_callback(
            '~(<div\b[^>]*\bclass="[^"]*\bem-tag\b[^"]*"[^>]*>)\s*\[(all-fields|email-text)\]\s*(</div>)~i',
            function (array $match) use ($blocks, &$found) {
                $found[] = $blocks[strtolower($match[2])];

                return $match[1]."\u{1}".(count($found) - 1)."\u{1}".$match[3];
            },
            $html
        );

        // Anywhere else, in the middle of a sentence, a tag is plain text.
        $html = static::fillInline($html, [...$values, 'email-text' => $formText]);

        return preg_replace_callback("~\u{1}(\d+)\u{1}~", fn (array $match) => $found[(int) $match[1]], $html);
    }

    /**
     * Every other tag is swapped for its text, escaped, with line breaks kept. Only tags in text and
     * in attributes are touched; anything not a known tag stays as typed, so a mistake is easy to spot.
     */
    private static function fillInline(string $html, array $values): string
    {
        return preg_replace_callback('~\[([a-z0-9_-]+)\]~i', function (array $tag) use ($values) {
            $name = strtolower($tag[1]);

            return array_key_exists($name, $values) ? nl2br(e((string) $values[$name]), false) : $tag[0];
        }, $html);
    }

    /** @param  list<array{label: string, value: string}>  $answers */
    private static function answersTable(array $answers): string
    {
        if (! $answers) {
            return '';
        }

        $rows = '';
        foreach (array_values($answers) as $i => $answer) {
            $value = trim((string) $answer['value']);
            // No line under the last answer: the box around them ends there.
            $last = $i === count($answers) - 1 ? ' style="border-bottom:0;"' : '';
            $rows .= '<tr><td class="em-answer-q">'.e($answer['label']).'</td></tr>'
                .'<tr><td class="em-answer-a"'.$last.'>'.($value !== '' ? nl2br(e($value), false) : '<span style="color:#8a94a3;">(left blank)</span>').'</td></tr>';
        }

        return '<table class="em-answers-table" role="presentation" width="100%" cellpadding="0" cellspacing="0">'.$rows.'</table>';
    }

    /** The form's wording: a blank line starts a new paragraph; a single line break stays a break. */
    private static function paragraphs(string $text): string
    {
        return collect(preg_split('~\R{2,}~', trim($text)))
            ->filter(fn (string $paragraph) => trim($paragraph) !== '')
            ->map(fn (string $paragraph) => '<p class="em-text">'.nl2br(e(trim($paragraph)), false).'</p>')
            ->implode('');
    }

    /** The site's mark stands in until a logo is uploaded in Settings; then every email shows that. */
    private static function siteLogo(string $html): string
    {
        $logo = config('app.logo');

        return $logo ? str_replace('src="'.EmailTemplate::LOGO.'"', 'src="/'.ltrim($logo, '/').'"', $html) : $html;
    }

    /** Email is read away from the site, so "/contact" has to be "https://…/contact". */
    private static function fullAddresses(string $html): string
    {
        $root = rtrim(url('/'), '/');

        return preg_replace_callback('~\b(href|src)="(/(?!/)[^"]*)"~i', fn (array $match) => $match[1].'="'.$root.Studio::current($match[2]).'"', $html);
    }

    /**
     * "#i3kd{...}" becomes ".x-i3kd.x-i3kd{...}" and the element gets that class, so phone styles
     * work in Gmail too. Doubled, it still beats the base look's ".em-stack .em-col", as the id did.
     * The ids stay for the inlining, which handles them itself.
     *
     * @return array{0: string, 1: string}
     */
    private static function idsToClasses(string $html, string $css): array
    {
        $ids = [];
        $css = preg_replace_callback('~#(-?[a-z_][\w-]*)(?=[^{}]*\{)~i', function (array $match) use (&$ids) {
            $ids[$match[1]] = true;

            return '.x-'.$match[1].'.x-'.$match[1];
        }, $css);

        $html = preg_replace_callback('~<([a-z][a-z0-9]*)\b([^>]*)>~i', function (array $match) use ($ids) {
            [$tag, $name, $attributes] = $match;
            if (! preg_match('~\sid="([^"]*)"~i', $attributes, $id)) {
                return $tag;
            }
            if (isset($ids[$id[1]])) {
                $class = 'x-'.$id[1];
                $attributes = preg_match('~\sclass="~i', $attributes)
                    ? preg_replace('~\sclass="([^"]*)"~i', ' class="$1 '.$class.'"', $attributes, 1)
                    : ' class="'.$class.'"'.$attributes;
            }

            return "<{$name}{$attributes}>";
        }, $html);

        return [$html, $css];
    }

    /** The @media rules only, each declaration !important so it beats the inlined styles. */
    private static function phoneCss(string $css): string
    {
        preg_match_all('~@media[^{]*\{(?:[^{}]*\{[^{}]*\})*[^{}]*\}~i', $css, $media);

        return collect($media[0])->map(fn (string $block) => preg_replace_callback(
            '~\{([^{}]*)\}~',
            fn (array $rule) => '{'.collect(explode(';', $rule[1]))
                ->map(fn (string $declaration) => trim($declaration))
                ->filter()
                ->map(fn (string $declaration) => str_contains($declaration, '!important') ? $declaration : $declaration.' !important')
                ->implode(';').'}',
            $block
        ))->implode("\n");
    }

    private static function withoutMedia(string $css): string
    {
        return preg_replace('~@media[^{]*\{(?:[^{}]*\{[^{}]*\})*[^{}]*\}~i', '', $css);
    }

    private static function document(string $body, string $phoneCss, string $preheader, array $footnote): string
    {
        $title = e(config('app.name'));
        // The preheader is the grey line inboxes show after the subject; hidden in the email itself.
        $hidden = $preheader !== ''
            ? '<div style="display:none;max-height:0;overflow:hidden;mso-hide:all;font-size:1px;line-height:1px;color:#ffffff;opacity:0;">'.$preheader.'</div>'
            : '';
        $notes = $footnote ? '<div class="em-footnote">'.collect($footnote)->map(fn (string $line) => static::linkify(e($line)))->implode('<br>').'</div>' : '';

        // The footnote goes inside the grey page, under the white sheet.
        if ($notes !== '' && preg_match('~</div>\s*</div>\s*$~', $body)) {
            $body = preg_replace('~</div>\s*$~', $notes.'</div>', $body);
        } else {
            $body .= $notes;
        }

        return <<<HTML
            <!DOCTYPE html>
            <html lang="en-AU">
            <head>
            <meta charset="utf-8">
            <meta name="viewport" content="width=device-width, initial-scale=1">
            <meta name="x-apple-disable-message-reformatting">
            <meta name="format-detection" content="telephone=no, date=no, address=no, email=no">
            <title>{$title}</title>
            <style>
            body { margin: 0; padding: 0; -webkit-text-size-adjust: 100%; }
            table { border-collapse: collapse; }
            img { border: 0; outline: none; text-decoration: none; }
            {$phoneCss}
            </style>
            </head>
            <body style="margin:0;padding:0;background-color:#e6eefb;">
            {$hidden}{$body}
            </body>
            </html>
            HTML;
    }

    /** Web addresses in a footnote line become links. */
    private static function linkify(string $escaped): string
    {
        // A full stop or comma after an address ends the sentence, not the address.
        return preg_replace('~https?://[^\s<]+?(?=[.,;:!?)]*(?:\s|<|$))~', '<a href="$0">$0</a>', $escaped);
    }

    /** Outlook for Windows ignores max-width, so it gets a fixed-width table around the sheet. */
    private static function outlookSheet(string $html): string
    {
        return preg_replace(
            '~(<div\b[^>]*\bclass="[^"]*\bem-sheet\b[^"]*"[^>]*>)(.*)(</div>)(\s*(?:<div\b[^>]*\bclass="[^"]*\bem-footnote\b.*?</div>\s*)?</div>\s*</body>)~is',
            '<!--[if mso]><table role="presentation" width="600" align="center" cellpadding="0" cellspacing="0"><tr><td><![endif]-->$1$2$3<!--[if mso]></td></tr></table><![endif]-->$4',
            $html,
            1
        ) ?? $html;
    }

    /** The plain-text copy: the words, with links written after them, a line per paragraph and row. */
    private static function plainText(string $html, array $footnote): string
    {
        $html = preg_replace('~(<td class="em-answer-q">.*?)</td></tr>~is', "$1:\n", $html);
        $html = preg_replace('~<a\b[^>]*href="(?:mailto:)?([^"]+)"[^>]*>(.*?)</a>~is', '$2 ($1)', $html);
        $html = preg_replace('~<br\s*/?>\R?~i', "\n", $html);
        $html = preg_replace('~</(p|h[1-6]|tr|li|div)>~i', "$0\n\n", $html);
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace("~[ \t\x{00A0}]+~u", ' ', $text);
        $text = preg_replace("~ *\n *~", "\n", $text);
        $text = trim(preg_replace("~\n{3,}~", "\n\n", $text));

        return $footnote ? $text."\n\n---\n".implode("\n", $footnote) : $text;
    }
}
