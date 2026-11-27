<?php

namespace App\Mail;

use App\Models\AdvanceBoulevardContactMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Sent to the person who submitted the form, acknowledging receipt. Plain, un-themed for the
 * same reason as AdvanceBoulevardContactMessageReceivedMail.
 */
class AdvanceBoulevardContactMessageConfirmationMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public readonly AdvanceBoulevardContactMessage $contactMessage) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'We received your message - Advance Boulevard',
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.advance-boulevard-contact-message-confirmation',
            with: ['contactMessage' => $this->contactMessage],
        );
    }
}
