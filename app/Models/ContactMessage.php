<?php

namespace App\Models;

use App\Mail\ContactMessageMail;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/** A message sent from the contact page. Kept whether or not the email went out. */
class ContactMessage extends Model
{
    /** Setting key: who gets the emails, comma separated. */
    public const RECIPIENTS = 'contact_recipients';

    protected $guarded = ['id', 'created_at', 'updated_at'];

    protected function casts(): array
    {
        return ['fields' => 'array', 'mailed_at' => 'datetime', 'read_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeUnread(Builder $query): void
    {
        $query->whereNull('read_at');
    }

    /** @return list<string> the saved addresses, or the site's From address when none are set */
    public static function recipients(): array
    {
        $saved = Str::of((string) Setting::find(self::RECIPIENTS)?->value)->explode(',')->map(fn ($email) => trim($email))->filter()->values()->all();

        return $saved ?: array_filter([config('mail.from.address')]);
    }

    /** "Topic: General question" for the subject and lists; falls back to the start of the first answer. */
    public function summary(): string
    {
        $fields = collect($this->fields);
        $topic = $fields->firstWhere('type', 'select');

        return $topic && filled($topic['value'])
            ? $topic['value']
            : Str::limit((string) $fields->whereNotIn('key', ['name', 'email'])->pluck('value')->filter()->first(), 60);
    }

    /**
     * Emails the team now (no queue yet). A failure is saved on the message instead of
     * shown to the visitor: their message is safe either way.
     */
    public function deliver(): bool
    {
        $to = static::recipients();
        if (! $to) {
            $this->update(['mail_error' => 'No one is set to receive contact emails. Add an address in Contact > Form and email.']);

            return false;
        }

        try {
            Mail::to($to)->send(new ContactMessageMail($this));
            $this->update(['mailed_at' => now(), 'mail_error' => null]);

            return true;
        } catch (Throwable $e) {
            report($e);
            $this->update(['mail_error' => Str::limit($e->getMessage(), 1000)]);

            return false;
        }
    }
}
