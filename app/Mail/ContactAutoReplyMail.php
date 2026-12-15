<?php

namespace App\Mail;

use App\Models\ContactMessage;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** The automatic "we've got your message" email to whoever filled in a form, in the form's own words and design. */
class ContactAutoReplyMail extends Mailable
{
    public function __construct(public ContactMessage $contact) {}

    public function envelope(): Envelope
    {
        $form = ContactMessageMail::formFor($this->contact);
        $team = $form->recipientList()[0] ?? null;

        return new Envelope(
            // A reply to the automatic email reaches the team, not an unread From mailbox.
            replyTo: $team ? [new Address($team, config('mail.from.name'))] : [],
            subject: $form->render($form->autoreply_subject, $this->contact) ?: 'Thanks for your message',
        );
    }

    public function content(): Content
    {
        $form = ContactMessageMail::formFor($this->contact);

        if ($design = $form->designedEmail('autoreply', $this->contact)) {
            return new Content(htmlString: $design['html'], text: 'emails.form-text', with: ['body' => $design['text'], 'footer' => []]);
        }

        return new Content(
            html: 'emails.form-html',
            text: 'emails.form-text',
            with: ['body' => $form->render($form->autoreply_body, $this->contact), 'footer' => []],
        );
    }
}
