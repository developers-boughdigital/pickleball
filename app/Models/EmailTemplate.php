<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * An email design made in the email builder (Contact > Email templates). Its text can hold the
 * same tags as a form's emails: [name], [all-fields], [email-text] for the form's own wording...
 * Sending it is App\Support\Email\EmailDesign's job.
 */
class EmailTemplate extends Model
{
    /** Tags that fill a whole block (a table of answers, paragraphs of text), not a spot in a sentence. */
    public const BLOCK_TAGS = [
        'all-fields' => 'Every answer, with its question',
        'email-text' => 'The form’s own email text (its Emails tab)',
    ];

    protected $guarded = ['id', 'created_at', 'updated_at'];

    protected function casts(): array
    {
        return ['project' => 'array'];
    }

    /** @return Collection<int, array{0: ContactForm, 1: string}> each form email using it, as [form, "Email to your team"] */
    public function uses(): Collection
    {
        return ContactForm::ordered()
            ->where(fn (Builder $query) => $query->where('notify_template_id', $this->id)->orWhere('autoreply_template_id', $this->id))
            ->get()
            ->flatMap(fn (ContactForm $form) => array_filter([
                $form->notify_template_id === $this->id ? [$form, 'email to the team'] : null,
                $form->autoreply_template_id === $this->id ? [$form, 'automatic reply'] : null,
            ]))
            ->values();
    }

    public function usesFormText(): bool
    {
        return str_contains($this->html, '[email-text]');
    }

    /** Until a logo is uploaded in Settings, emails show the site's mark (a PNG: Gmail blocks SVG). */
    public const LOGO = '/images/email-logo.png';

    /**
     * The ready-made templates, built from the same pieces the builder offers as blocks. The first
     * fits any email, because the words come from the form; the other two have their own wording.
     *
     * @return list<array{name: string, preheader: ?string, html: string, css: string}>
     */
    public static function starters(): array
    {
        $piece = static::pieces();

        return [
            [
                'name' => 'Standard',
                'preheader' => null,
                'html' => static::page(
                    $piece['header'].$piece['stripe']
                    .static::section('<div class="em-tag" data-tag="email-text">[email-text]</div>', 'padding:32px 32px 16px;')
                    .$piece['footer']
                ),
                'css' => '',
            ],
            [
                'name' => 'Thanks for your message',
                'preheader' => 'We’ve got your message and will reply soon.',
                'html' => static::page(
                    $piece['header'].$piece['stripe'].$piece['welcome'].$piece['steps'].$piece['answers'].$piece['cta'].$piece['footer']
                ),
                'css' => '',
            ],
            [
                'name' => 'New message for the team',
                'preheader' => 'Someone filled in [form-name].',
                'html' => static::page(
                    static::header('#0f1b2d', 'New message from your website')
                    .static::stripe('#5dc293')
                    .static::section(
                        '<p class="em-text" style="margin:0 0 14px;"><span class="em-label" style="background-color:#ffc93c;">New message</span></p>'
                        .'<h1 class="em-title">[name] wrote in</h1>'
                        .'<p class="em-text" style="color:#4a5872;">Through the [form-name] form, [date].</p>'
                        .'<div class="em-tag em-card" data-tag="all-fields">[all-fields]</div>'
                        .'<div class="em-actions"><a class="em-button em-button-gold" href="mailto:[email]">Reply to [name]</a>&nbsp;&nbsp;<a class="em-button" href="/admin/contact">See all messages</a></div>',
                        'padding:32px 32px 16px;'
                    )
                    .static::footer('Sent to your team from the [form-name] form on [site-name].')
                ),
                'css' => '',
            ],
        ];
    }

    /**
     * Colourful sections, used by the ready-made templates and offered in the builder under
     * "Ready-made sections". Inline styles here become the builder's own, so each can be changed.
     *
     * @return array<string, string>
     */
    public static function pieces(): array
    {
        return [
            'header' => static::header('#1f4fa3', 'Find a game, a club or a coach near you'),
            'stripe' => static::stripe('#ffc93c'),
            'welcome' => static::section(
                '<p class="em-text" style="margin:0 0 14px;"><span class="em-label">Message received</span></p>'
                .'<h1 class="em-title" style="font-size:32px;line-height:38px;">Thanks, [name]!</h1>'
                .'<p class="em-text" style="margin:0;font-size:18px;line-height:28px;color:#33415c;">We’ve got your message and a real person will reply soon, usually within a day.</p>',
                'padding:36px 32px 32px;background-color:#fff4d1;'
            ),
            'steps' => static::section('<h2 class="em-subtitle" style="margin:0;">What happens next</h2>', 'padding:32px 32px 0;')
                .static::columns([
                    static::step(1, 'We read it', 'Every message is read by a person on our team.'),
                    static::step(2, 'We reply', 'Usually within a day, to the email you gave us.'),
                    static::step(3, 'You get playing', 'Courts, clubs and coaches near you, all in one place.'),
                ]),
            'answers' => static::section(
                '<h2 class="em-subtitle">Here’s what you sent</h2>'
                .'<div class="em-tag em-card" data-tag="all-fields">[all-fields]</div>',
                'padding:8px 32px 24px;'
            ),
            'cta' => static::section(
                '<h2 class="em-subtitle" style="color:#ffffff;font-size:22px;line-height:28px;">While you wait, find a game</h2>'
                .'<p class="em-text" style="color:#e6eefb;">Courts, clubs and social sessions near you, with days, times and prices.</p>'
                .'<div class="em-actions" style="margin-bottom:0;"><a class="em-button em-button-gold" href="/play">Find a game near you</a></div>',
                'padding:32px 32px;background-color:#1f4fa3;'
            ),
            'highlight' => static::section(
                '<div class="em-card" style="background-color:#e3f4eb;"><p class="em-subtitle" style="font-size:18px;line-height:24px;">Good to know</p>'
                .'<p class="em-text" style="margin:0;">Put something here you want people to notice: opening hours, a new club, a special event.</p></div>',
                'padding:16px 32px 8px;'
            ),
            'footer' => static::footer('You’re getting this email because of a message sent on [site-name].'),
        ];
    }

    /** The top of an email: the logo, then the site's name and a line about it, on a colour. */
    public static function header(string $colour, string $tagline): string
    {
        return '<table class="em-section" role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color:'.$colour.';"><tbody><tr>'
            .'<td class="em-col" width="22%" valign="middle" style="padding:22px 6px 22px 28px;vertical-align:middle;"><a href="/"><img class="em-logo" src="'.static::LOGO.'" alt="[site-name]" width="64"></a></td>'
            .'<td class="em-col" width="78%" valign="middle" style="padding:22px 28px 22px 6px;vertical-align:middle;">'
            .'<p class="em-text" style="margin:0;color:#ffffff;font-size:22px;line-height:28px;font-weight:700;">[site-name]</p>'
            .'<p class="em-small" style="margin:2px 0 0;color:#c9d8f4;">'.$tagline.'</p>'
            .'</td></tr></tbody></table>';
    }

    /** A thin strip of colour, to set the header off from what follows. */
    public static function stripe(string $colour): string
    {
        return '<table class="em-section" role="presentation" width="100%" cellpadding="0" cellspacing="0"><tbody><tr>'
            .'<td class="em-col" width="100%" style="padding:0;height:6px;font-size:1px;line-height:6px;background-color:'.$colour.';">&nbsp;</td>'
            .'</tr></tbody></table>';
    }

    /** The dark bottom of an email: the name, links to the main parts of the site, and why it came. */
    public static function footer(string $why): string
    {
        $link = fn (string $href, string $label) => '<a href="'.$href.'" style="color:#ffc93c;text-decoration:none;font-weight:700;">'.$label.'</a>';

        return static::section(
            '<p class="em-text" style="margin:0 0 8px;color:#ffffff;font-size:18px;font-weight:700;">[site-name]</p>'
            .'<p class="em-small" style="margin:0 0 14px;color:#9fb3d1;">'
            .implode('&nbsp; · &nbsp;', [$link('/play', 'Play'), $link('/explore/clubs', 'Clubs'), $link('/learn', 'Learn'), $link('/contact', 'Contact us')])
            .'</p>'
            .'<p class="em-small" style="margin:0;color:#9fb3d1;">'.$why.'</p>',
            'padding:28px 32px 32px;background-color:#0f1b2d;text-align:center;'
        );
    }

    /** One step: a numbered circle, a short title and a line under it. */
    private static function step(int $number, string $title, string $text): string
    {
        return '<div class="em-step">'.$number.'</div>'
            .'<p class="em-subtitle" style="margin:0 0 4px;font-size:17px;line-height:22px;">'.$title.'</p>'
            .'<p class="em-small" style="margin:0;color:#4a5872;">'.$text.'</p>';
    }

    /** The grey page and the white 600px sheet every design sits in. */
    public static function page(string $sections): string
    {
        return '<div class="em-page"><div class="em-sheet">'.$sections.'</div></div>';
    }

    /** One full-width section: a one-row table, so email apps keep it together. */
    public static function section(string $content, string $style = ''): string
    {
        return static::columns([$content], $style);
    }

    /** A section of side-by-side columns that go one under another on phones. */
    public static function columns(array $contents, string $style = ''): string
    {
        $split = count($contents) > 1;
        $width = round(100 / count($contents), 2);
        $cells = collect($contents)->map(fn (string $content) => '<td class="em-col'.($split ? ' em-col-split' : '').'" width="'.$width.'%" valign="top"'.($style ? ' style="'.$style.'"' : '').'>'.$content.'</td>')->implode('');

        return '<table class="em-section em-stack'.($split ? ' em-split' : '').'" role="presentation" width="100%" cellpadding="0" cellspacing="0"><tbody><tr>'.$cells.'</tr></tbody></table>';
    }
}
