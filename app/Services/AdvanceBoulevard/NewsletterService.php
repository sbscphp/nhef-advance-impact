<?php

namespace App\Services\AdvanceBoulevard;

use App\Enums\AuditActionEnum;
use App\Enums\ModuleEnums;
use App\Enums\UserTypeEnum;
use App\Helpers\GeneralHelper;
use App\Mail\AdvanceBoulevardNewsletterWelcomeMail;
use App\Models\AdvanceBoulevardNewsletterSubscriber;
use App\Repositories\Contracts\AdvanceBoulevard\NewsletterSubscriberRepositoryInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class NewsletterService
{
    public function __construct(private readonly NewsletterSubscriberRepositoryInterface $subscriberRepository) {}

    /** Signing up an email that is already subscribed is a no-op, so the response never reveals who is on the list. */
    public function subscribe(string $email, Request $request): AdvanceBoulevardNewsletterSubscriber
    {
        $subscriber = $this->subscriberRepository->findByEmail($email);

        if ($subscriber instanceof AdvanceBoulevardNewsletterSubscriber && $subscriber->isSubscribed()) {
            return $subscriber;
        }

        $subscriber = $subscriber instanceof AdvanceBoulevardNewsletterSubscriber
            ? $this->subscriberRepository->update($subscriber, ['subscribed_at' => now(), 'unsubscribed_at' => null])
            : $this->subscriberRepository->create(['email' => $email, 'subscribed_at' => now()]);

        GeneralHelper::storeAuditLog(
            UserTypeEnum::GUEST,
            AuditActionEnum::ADVANCE_BOULEVARD_NEWSLETTER_SUBSCRIBED,
            $request,
            null,
            ['subscriber_uuid' => $subscriber->uuid],
            $subscriber->email.' subscribed to the Advance Boulevard newsletter.',
            AdvanceBoulevardNewsletterSubscriber::class,
            $subscriber->uuid,
            ModuleEnums::advance_boulevard,
            201,
        );

        $this->sendWelcome($subscriber);

        return $subscriber;
    }

    public function unsubscribe(string $uuid, Request $request): void
    {
        $subscriber = $this->subscriberRepository->findByUuid($uuid);

        if (! $subscriber instanceof AdvanceBoulevardNewsletterSubscriber || ! $subscriber->isSubscribed()) {
            return;
        }

        $this->subscriberRepository->update($subscriber, ['unsubscribed_at' => now()]);

        GeneralHelper::storeAuditLog(
            UserTypeEnum::GUEST,
            AuditActionEnum::ADVANCE_BOULEVARD_NEWSLETTER_UNSUBSCRIBED,
            $request,
            null,
            ['subscriber_uuid' => $subscriber->uuid],
            $subscriber->email.' unsubscribed from the Advance Boulevard newsletter.',
            AdvanceBoulevardNewsletterSubscriber::class,
            $subscriber->uuid,
            ModuleEnums::advance_boulevard,
            200,
        );
    }

    /** A mail failure must not undo the signup, which is already saved. */
    private function sendWelcome(AdvanceBoulevardNewsletterSubscriber $subscriber): void
    {
        try {
            Mail::to($subscriber->email)->send(new AdvanceBoulevardNewsletterWelcomeMail($subscriber));
        } catch (\Throwable $th) {
            Log::warning('Advance Boulevard newsletter welcome email failed.', [
                'subscriber_uuid' => $subscriber->uuid,
                'error' => $th->getMessage(),
            ]);
        }
    }
}
