<?php

namespace App\Models;

use App\Support\Email\EmailDesign;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * A form people fill in: its fields, who gets the emails and what those emails say.
 * "Contact us" (id "contact") is the one on /contact; any form can go on any page with
 * its shortcode, the way WordPress contact forms work.
 */
class ContactForm extends Model
{
    /** The form on /contact. It can't be deleted or renamed out of its id. */
    public const MAIN = 'contact';

    protected $guarded = ['id', 'key', 'created_at', 'updated_at'];

    protected function casts(): array
    {
        return ['autoreply' => 'boolean'];
    }

    protected static function booted(): void
    {
        // The id is what shortcodes use, so it's made once and never changes.
        static::creating(function (self $form) {
            $base = Str::limit(Str::slug($form->name), 50, '') ?: 'form';
            $key = $base;
            for ($i = 2; static::where('key', $key)->exists(); $i++) {
                $key = "{$base}-{$i}";
            }
            $form->key ??= $key;
            foreach (static::defaultEmails() as $column => $value) {
                $form->{$column} ??= $value;
            }
        });
    }

    /** What a new form's emails say until someone changes them. */
    public static function defaultEmails(): array
    {
        return [
            'notify_subject' => '[form-name]: message from [name]',
            'notify_body' => "New message from the [form-name] form on [site-name].\n\n[all-fields]",
            'autoreply_subject' => 'Thanks for your message',
            'autoreply_body' => "Hi [name],\n\nThanks for getting in touch. We’ve got your message and will reply soon.\n\nHere’s a copy of what you sent:\n\n[all-fields]\n\n[site-name]",
        ];
    }

    public function fields(): HasMany
    {
        return $this->hasMany(ContactField::class)->orderBy('position')->orderBy('id');
    }

    /** The design of the email to the team; none means a plain email. */
    public function notifyTemplate(): BelongsTo
    {
        return $this->belongsTo(EmailTemplate::class, 'notify_template_id');
    }

    /** The design of the automatic reply; none means a plain email. */
    public function autoreplyTemplate(): BelongsTo
    {
        return $this->belongsTo(EmailTemplate::class, 'autoreply_template_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(ContactMessage::class);
    }

    public static function main(): ?self
    {
        return static::firstWhere('key', self::MAIN);
    }

    public function isMain(): bool
    {
        return $this->key === self::MAIN;
    }

    public function shortcode(): string
    {
        return '[contact-form id="'.$this->key.'"]';
    }

    /** @return list<string> the saved addresses, or the site's From address when none are set */
    public function recipientList(): array
    {
        $saved = Str::of((string) $this->recipients)->explode(',')->map(fn ($email) => trim($email))->filter()->values()->all();

        return $saved ?: array_filter([config('mail.from.address')]);
    }

    public function hasEmailField(): bool
    {
        return $this->fields->where('active', true)->contains('type', 'email');
    }

    /**
     * The tags an email can use, with what each one gives.
     *
     * @return array<string, string>
     */
    public function tags(): array
    {
        return [
            '[all-fields]' => 'Every answer, with its question',
            ...$this->fields->mapWithKeys(fn (ContactField $field) => ["[{$field->key}]" => $field->label])->all(),
            '[form-name]' => 'This form’s name',
            '[site-name]' => config('app.name'),
            '[page-url]' => 'The page it was sent from',
            '[date]' => 'When it was sent',
        ];
    }

    /**
     * Fills in an email's tags from a message. A tag for a field that wasn't answered is left
     * blank; anything else in square brackets stays as typed, so a mistyped tag is easy to spot.
     */
    public function render(?string $template, ContactMessage $message): string
    {
        $values = $this->tagValues($message);

        $text = preg_replace_callback('~\[([a-z0-9_-]+)\]~i', fn (array $tag) => $values[strtolower($tag[1])] ?? $tag[0], (string) $template);

        // An empty tag can leave "from  (" or a dangling dash behind.
        return trim(preg_replace(['~[ \t]{2,}~', '~[ \t]+([,.:)])~', '~\(\s*\)~'], [' ', '$1', ''], $text));
    }

    /**
     * What each tag stands for in an email about this message, as plain text.
     *
     * @return array<string, string>
     */
    public function tagValues(ContactMessage $message): array
    {
        $answers = collect($message->fields);

        return [
            'all-fields' => $answers->map(fn (array $field) => $field['label'].":\n".($field['value'] !== '' ? $field['value'] : '(left blank)'))->implode("\n\n"),
            'form-name' => $this->name,
            'site-name' => config('app.name'),
            'page-url' => (string) $message->page,
            'date' => ($message->created_at ?? now())->timezone(config('app.timezone'))->format('j M Y, g:ia'),
            ...$this->fields->mapWithKeys(fn (ContactField $field) => [$field->key => ''])->all(),
            ...$answers->mapWithKeys(fn (array $field) => [$field['key'] => (string) $field['value']])->all(),
        ];
    }

    /**
     * The email to the team ("notify") or the automatic reply ("autoreply") about a message, in the
     * template chosen for it, or null when that email is plain.
     *
     * @param  list<string>  $footnote
     * @return array{html: string, text: string}|null
     */
    public function designedEmail(string $which, ContactMessage $message, array $footnote = [], ?EmailTemplate $template = null): ?array
    {
        $template ??= $which === 'notify' ? $this->notifyTemplate : $this->autoreplyTemplate;
        if (! $template) {
            return null;
        }

        return EmailDesign::render(
            $template,
            $this->tagValues($message),
            collect($message->fields)->map(fn (array $field) => ['label' => $field['label'], 'value' => (string) $field['value']])->all(),
            $this->render($which === 'notify' ? $this->notify_body : $this->autoreply_body, $message),
            $footnote,
        );
    }

    /**
     * Where the form's shortcode is used, so nobody deletes a form a page still shows.
     *
     * @return list<array{0: string, 1: string}> [title, address]
     */
    public function usedOn(): array
    {
        $like = '%contact-form%'.$this->key.'%';
        // LIKE also matches "contact-2" for "contact", so check the id exactly.
        $quote = '(?:"|&quot;|“|”)';
        $uses = fn (?string $html) => (bool) preg_match('~\[contact-form\b[^\]]*\bid\s*=\s*'.$quote.preg_quote($this->key, '~').$quote.'~iu', (string) $html);
        $places = $this->isMain() ? [['Contact page', route('contact')]] : [];

        foreach (PageLayout::whereNotNull('published_at')->where('html', 'like', $like)->get(['key', 'path', 'title', 'html']) as $layout) {
            if ($uses($layout->html)) {
                $places[] = [$layout->title ?: Str::headline($layout->key).' page', $layout->path ? url($layout->path) : null];
            }
        }
        foreach (Article::where('body', 'like', $like)->get() as $article) {
            if ($uses($article->body)) {
                $places[] = [$article->title, rescue(fn () => url($article->path()), null, report: false)];
            }
        }

        return $places;
    }

    public function scopeOrdered(Builder $query): void
    {
        // The main form first, then the rest by name.
        $query->orderByRaw('case when '.$query->getQuery()->getGrammar()->wrap('key').' = ? then 0 else 1 end', [self::MAIN])->orderBy('name');
    }
}
