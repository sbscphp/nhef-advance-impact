<?php

namespace App\Mail;

use App\Models\AdvanceBoulevardTrainingBooking;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class AdvanceBoulevardTrainingBookingConfirmationMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public readonly AdvanceBoulevardTrainingBooking $booking) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'We received your training booking - Advance Boulevard',
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.advance-boulevard-training-booking-confirmation',
            with: ['booking' => $this->booking],
        );
    }
}
