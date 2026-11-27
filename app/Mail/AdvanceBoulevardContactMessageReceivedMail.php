<?php

namespace App\Mail;

use App\Models\AdvanceBoulevardContactMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Plain, un-themed - this isn't sent on behalf of an Institution/Workspace (there is none for
 * Advance Boulevard's own separate marketing site), so there's no Theme/ThemeResolver branding
 * to pull in - same reasoning as the exchange-rate-stale system alert.
 */
class AdvanceBoulevardContactMessageReceivedMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public readonly AdvanceBoulevardContactMessage $contactMessage) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'New Advance Boulevard contact message from '.trim($this->contactMessage->firstname.' '.$this->contactMessage->lastname),
            replyTo: [$this->contactMessage->email],
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.advance-boulevard-contact-message-received',
            with: ['contactMessage' => $this->contactMessage],
        );
    }
}
