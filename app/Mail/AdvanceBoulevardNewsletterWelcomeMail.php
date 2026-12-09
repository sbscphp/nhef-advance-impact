<?php

namespace App\Mail;

use App\Models\AdvanceBoulevardNewsletterSubscriber;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\URL;

class AdvanceBoulevardNewsletterWelcomeMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public readonly AdvanceBoulevardNewsletterSubscriber $subscriber) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Welcome to the Boulevard - Advance Boulevard',
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.advance-boulevard-newsletter-welcome',
            with: [
                'unsubscribeUrl' => URL::signedRoute('advance-boulevard.newsletter.unsubscribe', ['subscriberUuid' => $this->subscriber->uuid]),
            ],
        );
    }
}
