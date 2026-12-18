<?php

namespace App\Mail;

use App\Models\AdvanceBoulevardTrainingRegistration;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class AdvanceBoulevardComplimentaryRegistrationConfirmationMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public readonly AdvanceBoulevardTrainingRegistration $registration) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Your complimentary training seat is reserved - Advance Boulevard',
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.advance-boulevard-complimentary-registration-confirmation',
            with: ['registration' => $this->registration],
        );
    }
}
