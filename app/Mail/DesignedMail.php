<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** An email already built from a template (App\Support\Email\EmailDesign): "Send me a copy" in the email builder. */
class DesignedMail extends Mailable
{
    public function __construct(public string $mailSubject, public string $designHtml, public string $designText) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->mailSubject);
    }

    public function content(): Content
    {
        return new Content(htmlString: $this->designHtml, text: 'emails.form-text', with: ['body' => $this->designText, 'footer' => []]);
    }
}
