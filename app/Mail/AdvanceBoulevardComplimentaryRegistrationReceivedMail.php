<?php

namespace App\Mail;

use App\Models\AdvanceBoulevardTrainingRegistration;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class AdvanceBoulevardComplimentaryRegistrationReceivedMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public readonly AdvanceBoulevardTrainingRegistration $registration) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'New complimentary training registration from '.$this->registration->full_name,
            replyTo: [$this->registration->email],
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.advance-boulevard-complimentary-registration-received',
            with: ['registration' => $this->registration],
        );
    }
}
