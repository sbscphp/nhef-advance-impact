<?php

namespace App\Mail;

use App\Models\AdvanceBoulevardTrainingBooking;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class AdvanceBoulevardTrainingBookingReceivedMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public readonly AdvanceBoulevardTrainingBooking $booking) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'New Advance Boulevard training booking from '.$this->booking->fullName(),
            replyTo: [$this->booking->email],
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.advance-boulevard-training-booking-received',
            with: ['booking' => $this->booking],
        );
    }
}
