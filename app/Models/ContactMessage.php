<?php

namespace App\Models;

use App\Mail\ContactAutoReplyMail;
use App\Mail\ContactMessageMail;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/** A message sent through one of the forms. Kept whether or not the email went out. */
class ContactMessage extends Model
{
    protected $guarded = ['id', 'created_at', 'updated_at'];

    protected function casts(): array
    {
        return ['fields' => 'array', 'mailed_at' => 'datetime', 'read_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Null once the form is deleted; the message stays. */
    public function form(): BelongsTo
    {
        return $this->belongsTo(ContactForm::class, 'contact_form_id');
    }

    public function scopeUnread(Builder $query): void
    {
        $query->whereNull('read_at');
    }

    /** @return list<string> who the form emails, or the site's From address */
    public function recipients(): array
    {
        return $this->form?->recipientList() ?? array_filter([config('mail.from.address')]);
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
        $to = $this->recipients();
        if (! $to) {
            $this->update(['mail_error' => 'No one is set to receive this form’s emails. Add an address in Contact > Forms, on the form’s Emails tab.']);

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

    /**
     * The automatic reply to whoever sent it, when the form has one switched on. A failure
     * here is only logged: the message itself is saved and has gone to the team.
     */
    public function sendAutoReply(): bool
    {
        if (! $this->form?->autoreply || ! $this->email) {
            return false;
        }

        try {
            Mail::to($this->email)->send(new ContactAutoReplyMail($this));

            return true;
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }
}
