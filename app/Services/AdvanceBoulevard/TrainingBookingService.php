<?php

namespace App\Services\AdvanceBoulevard;

use App\Enums\AdvanceBoulevardTrainingOptionEnum;
use App\Enums\AuditActionEnum;
use App\Enums\ModuleEnums;
use App\Enums\UserTypeEnum;
use App\Helpers\FileUploadHelper;
use App\Helpers\GeneralHelper;
use App\Mail\AdvanceBoulevardTrainingBookingConfirmationMail;
use App\Mail\AdvanceBoulevardTrainingBookingReceivedMail;
use App\Models\AdvanceBoulevardTrainingBooking;
use App\Repositories\Contracts\AdvanceBoulevard\TrainingBookingRepositoryInterface;
use Illuminate\Http\Request;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class TrainingBookingService
{
    public function __construct(private readonly TrainingBookingRepositoryInterface $bookingRepository) {}

    /**
     * @return list<array{value: string, label: string}>
     */
    public function trainingOptions(): array
    {
        return array_map(
            fn (AdvanceBoulevardTrainingOptionEnum $option): array => ['value' => $option->value, 'label' => $option->label()],
            AdvanceBoulevardTrainingOptionEnum::cases(),
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function book(array $payload, Request $request): AdvanceBoulevardTrainingBooking
    {
        $booking = $this->bookingRepository->create([
            'training' => $payload['training'] ?? null,
            'firstname' => $payload['firstname'],
            'lastname' => $payload['lastname'],
            'email' => $payload['email'],
            'phone' => $payload['phone'],
            'address' => $payload['address'],
            'company_name' => $payload['company_name'],
            'position' => $payload['position'],
            'training_option' => $payload['training_option'],
            'id_document_url' => FileUploadHelper::smartSingleFileUpload($payload['id_document'] ?? null, 'advance-boulevard/training-bookings'),
        ]);

        GeneralHelper::storeAuditLog(
            UserTypeEnum::GUEST,
            AuditActionEnum::ADVANCE_BOULEVARD_TRAINING_BOOKING_CREATED,
            $request,
            null,
            ['training_booking_uuid' => $booking->uuid, 'training_option' => $booking->training_option->value],
            $booking->fullName().' booked an Advance Boulevard training.',
            AdvanceBoulevardTrainingBooking::class,
            $booking->uuid,
            ModuleEnums::advance_boulevard,
            201,
        );

        $this->send((string) config('mail.advance_boulevard_contact_recipient'), new AdvanceBoulevardTrainingBookingReceivedMail($booking), $booking, 'notification');
        $this->send($booking->email, new AdvanceBoulevardTrainingBookingConfirmationMail($booking), $booking, 'confirmation');

        return $booking;
    }

    /** A mail failure must not fail the booking, which is already saved. */
    private function send(string $to, Mailable $mail, AdvanceBoulevardTrainingBooking $booking, string $kind): void
    {
        try {
            Mail::to($to)->send($mail);
        } catch (\Throwable $th) {
            Log::warning("Advance Boulevard training booking {$kind} email failed.", [
                'training_booking_uuid' => $booking->uuid,
                'error' => $th->getMessage(),
            ]);
        }
    }
}
