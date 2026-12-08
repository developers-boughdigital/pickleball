<?php

namespace App\Mail;

use App\Models\ContactMessage;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * A contact form message, to the team. Plain text for now; a designed template and
 * sending through the queue come later.
 */
class ContactMessageMail extends Mailable
{
    public function __construct(public ContactMessage $contact) {}

    public function envelope(): Envelope
    {
        $from = $this->contact->name ?: $this->contact->email;

        return new Envelope(
            // Pressing Reply in the inbox answers the person who wrote in.
            replyTo: $this->contact->email ? [new Address($this->contact->email, $this->contact->name)] : [],
            subject: 'Contact form'.($from ? ": {$from}" : '').($this->contact->summary() ? " – {$this->contact->summary()}" : ''),
        );
    }

    public function content(): Content
    {
        return new Content(text: 'emails.contact-message');
    }
}
