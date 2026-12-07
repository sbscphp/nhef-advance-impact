<?php

namespace App\Mail;

use App\Models\Theme;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Guest copy of the pledge acknowledgement; registered pledgers get the same content
 * through GenericDatabaseNotification, so this renders the same view.
 */
class PledgeAcknowledgementMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  list<array{label: string, value: string}>  $detailsRows
     */
    public function __construct(
        public readonly Theme $mailTheme,
        public readonly string $mailSubject,
        public readonly string $headline,
        public readonly string $bodyText,
        public readonly array $detailsRows,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->mailSubject);
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.notifications.generic',
            with: [
                'theme' => $this->mailTheme,
                'headline' => $this->headline,
                'bodyText' => $this->bodyText,
                'detailsRows' => $this->detailsRows,
                'actionUrl' => null,
            ],
        );
    }
}
