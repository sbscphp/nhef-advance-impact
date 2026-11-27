<?php

namespace App\Services\AdvanceBoulevard;

use App\Enums\AuditActionEnum;
use App\Enums\ModuleEnums;
use App\Enums\UserTypeEnum;
use App\Helpers\GeneralHelper;
use App\Mail\AdvanceBoulevardContactMessageConfirmationMail;
use App\Mail\AdvanceBoulevardContactMessageReceivedMail;
use App\Models\AdvanceBoulevardContactMessage;
use App\Repositories\Contracts\AdvanceBoulevard\ContactMessageRepositoryInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Advance Boulevard's own public marketing website's "Contact Us" form - a separate site from
 * Advance Impact's own marketing website, and from the Advance Impact SaaS application's
 * Institution/Workspace tenants entirely. Just stores the message and emails a single, fixed
 * recipient (config('mail.advance_boulevard_contact_recipient')).
 */
class ContactMessageService
{
    public function __construct(private readonly ContactMessageRepositoryInterface $contactMessageRepository) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public function submit(array $payload, Request $request): AdvanceBoulevardContactMessage
    {
        $message = $this->contactMessageRepository->create([
            'firstname' => $payload['firstname'],
            'lastname' => $payload['lastname'],
            'email' => $payload['email'],
            'message' => $payload['message'],
        ]);

        GeneralHelper::storeAuditLog(
            UserTypeEnum::GUEST,
            AuditActionEnum::ADVANCE_BOULEVARD_CONTACT_MESSAGE_CREATED,
            $request,
            null,
            ['contact_message_uuid' => $message->uuid],
            trim($payload['firstname'].' '.$payload['lastname']).' submitted an Advance Boulevard contact message.',
            AdvanceBoulevardContactMessage::class,
            $message->uuid,
            ModuleEnums::advance_boulevard,
            201,
        );

        $this->notifyRecipient($message);
        $this->sendConfirmation($message);

        return $message;
    }

    /**
     * A mail failure must not fail the submission itself - the message is already saved by this
     * point, same reasoning as DonationService::sendGuestReceipt().
     */
    private function notifyRecipient(AdvanceBoulevardContactMessage $message): void
    {
        try {
            Mail::to((string) config('mail.advance_boulevard_contact_recipient'))->send(new AdvanceBoulevardContactMessageReceivedMail($message));
        } catch (\Throwable $th) {
            Log::warning('Advance Boulevard contact message notification email failed.', [
                'contact_message_uuid' => $message->uuid,
                'error' => $th->getMessage(),
            ]);
        }
    }

    private function sendConfirmation(AdvanceBoulevardContactMessage $message): void
    {
        try {
            Mail::to($message->email)->send(new AdvanceBoulevardContactMessageConfirmationMail($message));
        } catch (\Throwable $th) {
            Log::warning('Advance Boulevard contact message confirmation email failed.', [
                'contact_message_uuid' => $message->uuid,
                'error' => $th->getMessage(),
            ]);
        }
    }
}
