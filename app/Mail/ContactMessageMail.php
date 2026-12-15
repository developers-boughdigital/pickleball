<?php

namespace App\Mail;

use App\Models\ContactForm;
use App\Models\ContactMessage;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * A form message, to the team. The subject and text are the form's own (Contact > Forms,
 * Emails tab), with its tags filled in; the footer saying how to reply is always added.
 * When the form has a template for it (Contact > Email templates), it's sent in that design.
 */
class ContactMessageMail extends Mailable
{
    public function __construct(public ContactMessage $contact) {}

    /** A message whose form was deleted still sends, with the standard wording. */
    public static function formFor(ContactMessage $contact): ContactForm
    {
        if ($contact->form) {
            return $contact->form->loadMissing('fields');
        }

        return (new ContactForm(['name' => 'Contact form', ...ContactForm::defaultEmails()]))->setRelation('fields', collect());
    }

    public function envelope(): Envelope
    {
        $form = static::formFor($this->contact);

        return new Envelope(
            // Pressing Reply in the inbox answers the person who wrote in.
            replyTo: $this->contact->email ? [new Address($this->contact->email, $this->contact->name)] : [],
            subject: $form->render($form->notify_subject, $this->contact) ?: $form->name,
        );
    }

    public function content(): Content
    {
        $contact = $this->contact;
        $form = static::formFor($contact);
        $footer = static::footer($contact);

        if ($design = $form->designedEmail('notify', $contact, $footer)) {
            return new Content(htmlString: $design['html'], text: 'emails.form-text', with: ['body' => $design['text'], 'footer' => []]);
        }

        return new Content(
            html: 'emails.form-html',
            text: 'emails.form-text',
            with: ['body' => $form->render($form->notify_body, $contact), 'footer' => $footer],
        );
    }

    /** @return list<string> when and where it was sent, how to answer, and where every message is */
    public static function footer(ContactMessage $contact): array
    {
        $sent = 'Sent '.$contact->created_at->timezone(config('app.timezone'))->format('j M Y, g:ia')
            .($contact->user ? ' by '.$contact->user->name.' (signed in)' : '')
            .($contact->page ? " from {$contact->page}" : '').'.';

        return array_values(array_filter([
            $sent,
            $contact->email ? 'Reply to this email to answer '.($contact->name ?: $contact->email).'.' : null,
            'All messages: '.route('admin.contact'),
        ]));
    }
}
