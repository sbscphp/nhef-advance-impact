<?php

namespace App\Services\Fundraising;

use App\Enums\AuditActionEnum;
use App\Enums\CampaignTypeEnum;
use App\Enums\eRole;
use App\Enums\ModuleEnums;
use App\Enums\PaymentMethodEnum;
use App\Enums\PaymentStatusEnum;
use App\Enums\PledgeFrequencyEnum;
use App\Enums\PledgeInstallmentStatusEnum;
use App\Enums\PledgeStatusEnum;
use App\Enums\UserTypeEnum;
use App\Exceptions\ApiException;
use App\Helpers\GeneralHelper;
use App\Mail\PaymentReceiptMail;
use App\Mail\PledgeAcknowledgementMail;
use App\Models\Campaign;
use App\Models\Pledge;
use App\Models\PledgeInstallment;
use App\Models\PledgePayment;
use App\Models\User;
use App\Notifications\GenericDatabaseNotification;
use App\Repositories\Contracts\Admin\AdminRepositoryInterface;
use App\Repositories\Contracts\Campaign\CampaignRepositoryInterface;
use App\Repositories\Contracts\CampaignInstitution\CampaignInstitutionRepositoryInterface;
use App\Repositories\Contracts\Institution\InstitutionRepositoryInterface;
use App\Repositories\Contracts\Pledge\PledgeInstallmentRepositoryInterface;
use App\Repositories\Contracts\Pledge\PledgePaymentRepositoryInterface;
use App\Repositories\Contracts\Pledge\PledgeRepositoryInterface;
use App\Services\CustomFields\CustomFieldValueService;
use App\Services\Notifications\NotificationDispatchService;
use App\Services\Settings\PaymentMethodService;
use App\Services\Theme\ThemeResolver;
use App\Services\ThirdParty\Payment\PaymentGatewayService;
use App\Support\Money;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

class PledgeService
{
    public function __construct(
        private readonly CampaignRepositoryInterface $campaignRepository,
        private readonly PledgeRepositoryInterface $pledgeRepository,
        private readonly PledgeInstallmentRepositoryInterface $installmentRepository,
        private readonly PledgePaymentRepositoryInterface $paymentRepository,
        private readonly PaymentGatewayService $paymentGatewayService,
        private readonly NotificationDispatchService $notificationDispatchService,
        private readonly PaymentMethodService $paymentMethodService,
        private readonly CustomFieldValueService $customFieldValueService,
        private readonly AdminRepositoryInterface $adminRepository,
        private readonly CampaignInstitutionRepositoryInterface $campaignInstitutionRepository,
        private readonly InstitutionRepositoryInterface $institutionRepository,
    ) {}

    /**
     * @param  ?User  $user  Null for a guest pledge (BRD ENT-04); $validated must then carry
     *                       `full_name` and `email` (see GuestMakePledgeRequest).
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    public function createPledge(?User $user, array $validated, Request $request): array
    {
        $campaign = $this->campaignRepository->findActiveByUuid($validated['campaign_uuid']);

        if (! $campaign instanceof Campaign) {
            throw new ApiException('Campaign not found.', 404);
        }

        if (! $campaign->isOpenForDonations()) {
            throw new ApiException('This campaign is not currently accepting donations.', 422);
        }

        $this->assertDonorMayGiveToCampaign($user, $campaign);

        $frequency = PledgeFrequencyEnum::from($validated['frequency']);

        if (! $frequency->isRecurring() && ! $campaign->allow_one_time) {
            throw new ApiException('This campaign does not accept one-time donations.', 422);
        }

        if ($frequency->isRecurring() && ! $campaign->allow_recurring) {
            throw new ApiException('This campaign does not accept recurring pledges.', 422);
        }

        $anchorDate = $frequency->isRecurring() ? (string) $validated['start_date'] : (string) $validated['expected_payment_date'];
        $installmentCount = $frequency->isRecurring()
            ? $this->deriveInstallmentCount(Carbon::parse($validated['start_date']), Carbon::parse($validated['end_date']), $frequency)
            : 1;
        $schedule = $this->buildInstallmentSchedule((float) $validated['total_amount'], $installmentCount, $frequency, $anchorDate);

        return DB::transaction(function () use ($user, $campaign, $validated, $frequency, $installmentCount, $schedule, $request): array {
            $pledge = $this->pledgeRepository->create([
                'campaign_id' => $campaign->id,
                'user_id' => $user?->id,
                'guest_name' => $user === null ? $validated['full_name'] : null,
                'guest_email' => $user === null ? $validated['email'] : null,
                'frequency' => $frequency->value,
                'currency' => $campaign->currency,
                'total_amount' => $validated['total_amount'],
                'amount_paid' => 0,
                'installment_count' => $installmentCount,
                'status' => PledgeStatusEnum::PENDING->value,
                'is_anonymous' => (bool) ($validated['is_anonymous'] ?? false),
                'start_date' => $frequency->isRecurring() ? $validated['start_date'] : null,
                'end_date' => $frequency->isRecurring() ? $validated['end_date'] : null,
                'next_installment_due_at' => $schedule[0]['due_date'],
            ]);

            if (! empty($validated['custom_field_values'])) {
                $this->customFieldValueService->updateForFieldable($pledge, ModuleEnums::donation->value, $validated['custom_field_values']);
            }

            foreach ($schedule as $item) {
                $this->installmentRepository->create([
                    'pledge_id' => $pledge->id,
                    'sequence' => $item['sequence'],
                    'amount' => $item['amount'],
                    'currency' => $campaign->currency,
                    'due_date' => $item['due_date'],
                ]);
            }

            $firstInstallment = $this->installmentRepository->firstByPledge($pledge);

            if (! $firstInstallment instanceof PledgeInstallment) {
                throw new ApiException('Unable to schedule the first installment.', 500);
            }

            $initialization = $this->initializePaymentFor($user, $pledge, $firstInstallment, $validated['email'] ?? null);

            $donorName = $user?->displayName() ?? $validated['full_name'];

            GeneralHelper::storeAuditLog(
                $user === null ? UserTypeEnum::GUEST : UserTypeEnum::CUSTOMER,
                AuditActionEnum::PLEDGE_CREATED,
                $request,
                $user?->uuid,
                [
                    'campaign_uuid' => $campaign->uuid,
                    'frequency' => $frequency->value,
                    'total_amount' => $validated['total_amount'],
                    'guest' => $user === null,
                    'donor_email' => $pledge->donorEmail(),
                ],
                $donorName.' created a pledge for '.$campaign->title.'.',
                Pledge::class,
                $pledge->uuid,
                ModuleEnums::fundraising,
                201,
            );

            $this->notifyPledgeCreated($pledge, $campaign, $frequency, $schedule);
            $this->notifyInstitutionOfPledge($pledge, $campaign, $frequency, $schedule);

            return [
                'pledge' => $this->pledgeRepository->loadFresh($pledge, ['user', 'campaign', 'installments', 'payments']),
                'authorization_url' => $initialization['authorization_url'],
                'access_code' => $initialization['access_code'],
                'client_secret' => $initialization['client_secret'],
                'publishable_key' => $initialization['publishable_key'],
                'reference' => $initialization['reference'],
            ];
        });
    }

    /**
     * Initializes payment for the next due installment of an existing pledge (used for
     * recurring pledges after the first installment, or to retry a failed payment).
     *
     * @return array<string, mixed>
     */
    public function payInstallment(User $user, string $pledgeUuid, string $installmentUuid, Request $request): array
    {
        $pledge = $this->findForUser($user, $pledgeUuid);

        if (in_array($pledge->status, [PledgeStatusEnum::CANCELLED->value, PledgeStatusEnum::COMPLETED->value], true)) {
            throw new ApiException('This pledge is no longer accepting payments.', 422);
        }

        $installment = $this->installmentRepository->findByUuidForPledge($pledge, $installmentUuid);

        if (! $installment instanceof PledgeInstallment) {
            throw new ApiException('Installment not found.', 404);
        }

        if ($installment->status === PledgeInstallmentStatusEnum::PAID->value) {
            throw new ApiException('This installment has already been paid.', 422);
        }

        $initialization = $this->initializePaymentFor($user, $pledge, $installment);

        GeneralHelper::storeAuditLog(
            UserTypeEnum::CUSTOMER,
            AuditActionEnum::PAYMENT_INITIATED,
            $request,
            $user->uuid,
            ['pledge_uuid' => $pledge->uuid, 'installment_uuid' => $installment->uuid],
            $user->displayName().' initiated payment for installment #'.$installment->sequence.'.',
            PledgeInstallment::class,
            $installment->uuid,
            ModuleEnums::fundraising,
            200,
        );

        return $initialization;
    }

    /**
     * The one place that actually confirms money moved. Called from either the frontend verify
     * endpoint or the gateway webhook; whichever arrives first wins, the other is a no-op.
     *
     * @return array<string, mixed>
     */
    public function verifyPayment(string $reference, Request $request): array
    {
        $payment = $this->paymentRepository->findByReference($reference);

        if (! $payment instanceof PledgePayment) {
            throw new ApiException('Payment not found.', 404);
        }

        // Already settled by the other entry point (webhook vs frontend verify); nothing to do,
        // and no new email was sent by this call - that happened whenever it first settled.
        if ($payment->status === PaymentStatusEnum::SUCCESSFUL->value) {
            return ['payment' => $payment, 'pledge' => $payment->pledge, 'email_notice' => null];
        }

        $result = $this->paymentGatewayService->verify($reference, $payment->gateway, $payment->gateway_transaction_id);

        return DB::transaction(function () use ($reference, $result, $request): array {
            // Re-fetch under a row lock: the webhook and this call could both reach here for the
            // same payment. Only the one that wins the lock settles it.
            $payment = $this->paymentRepository->findByReferenceForUpdate($reference);

            if (! $payment instanceof PledgePayment) {
                throw new ApiException('Payment not found.', 404);
            }

            if ($payment->status === PaymentStatusEnum::SUCCESSFUL->value) {
                return ['payment' => $payment, 'pledge' => $payment->pledge, 'email_notice' => null];
            }

            return $result['status'] !== 'successful'
                ? $this->settleFailedPayment($payment, $result, $reference, $request)
                : $this->settleSuccessfulPayment($payment, $result, $reference, $request);
        });
    }

    /**
     * @param  array<string, mixed>  $result
     */
    private function settleFailedPayment(PledgePayment $payment, array $result, string $reference, Request $request): array
    {
        $payment = $this->paymentRepository->markFailed($payment);

        GeneralHelper::storeAuditLog(
            $payment->user === null ? UserTypeEnum::GUEST : UserTypeEnum::CUSTOMER,
            AuditActionEnum::PAYMENT_FAILED,
            $request,
            $payment->user?->uuid,
            ['reference' => $reference, 'gateway_status' => $result['status'], 'donor_email' => $payment->pledge->donorEmail()],
            'Payment for pledge installment failed or was not completed.',
            PledgePayment::class,
            $payment->uuid,
            ModuleEnums::fundraising,
            200,
        );

        return ['payment' => $payment, 'pledge' => $payment->pledge, 'email_notice' => null];
    }

    /**
     * @param  array<string, mixed>  $result
     */
    private function settleSuccessfulPayment(PledgePayment $payment, array $result, string $reference, Request $request): array
    {
        return DB::transaction(function () use ($payment, $result, $reference, $request): array {
            $payment = $this->paymentRepository->markSuccessful($payment, [
                'method' => PaymentMethodEnum::fromGatewayChannel($result['channel'] ?? null)?->value,
                'paid_at' => now(),
                'card_last_four' => $result['card_last_four'],
                'meta' => array_filter([
                    'channel' => $result['channel'],
                    'gateway_amount' => $result['amount'],
                    'gateway_currency' => $result['currency'],
                ]),
            ]);

            if ($payment->user !== null) {
                $this->paymentMethodService->saveFromAuthorization($payment->user, $result['authorization'], $payment->gateway);
            }

            $installment = $payment->installment;
            $pledge = $payment->pledge;
            $campaign = $pledge->campaign;

            if ($installment instanceof PledgeInstallment) {
                $this->installmentRepository->markPaid($installment);
            }

            $pledge = $this->pledgeRepository->incrementAmountPaid($pledge, (string) $payment->amount);

            $nextDue = $this->installmentRepository->nextPending($pledge);
            $pledgeCompleted = $nextDue === null;

            $pledge = $this->pledgeRepository->update($pledge, [
                'status' => $pledgeCompleted ? PledgeStatusEnum::COMPLETED->value : PledgeStatusEnum::ON_TRACK->value,
                'next_installment_due_at' => $nextDue?->due_date,
                'completed_at' => $pledgeCompleted ? now() : null,
            ]);

            $campaign = $this->campaignRepository->incrementRaisedAmount($campaign, (string) $payment->amount);

            $userType = $payment->user === null ? UserTypeEnum::GUEST : UserTypeEnum::CUSTOMER;

            GeneralHelper::storeAuditLog(
                $userType,
                AuditActionEnum::PAYMENT_SUCCEEDED,
                $request,
                $payment->user?->uuid,
                ['reference' => $reference, 'amount' => (string) $payment->amount, 'donor_email' => $pledge->donorEmail()],
                'Payment for pledge installment succeeded.',
                PledgePayment::class,
                $payment->uuid,
                ModuleEnums::fundraising,
                200,
            );

            if ($pledgeCompleted) {
                GeneralHelper::storeAuditLog(
                    $userType,
                    AuditActionEnum::PLEDGE_COMPLETED,
                    $request,
                    $payment->user?->uuid,
                    ['pledge_uuid' => $pledge->uuid],
                    'Pledge fully paid.',
                    Pledge::class,
                    $pledge->uuid,
                    ModuleEnums::fundraising,
                    200,
                );
            }

            $emailNotice = $this->notifyPaymentSucceeded($pledge, $campaign, $payment, $reference);
            $this->notifyInstitutionOfPledgePayment($pledge, $campaign, $payment);

            return [
                'payment' => $payment,
                'pledge' => $this->pledgeRepository->loadFresh($pledge, ['user', 'campaign', 'installments']),
                'email_notice' => $emailNotice,
            ];
        });
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function paginateForUser(User $user, array $filters): LengthAwarePaginator
    {
        $perPage = max(1, min((int) ($filters['per_page'] ?? 15), 100));

        return $this->pledgeRepository->paginateForUser($user->id, $filters, $perPage);
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function paginateForAdmin(array $filters): LengthAwarePaginator
    {
        $perPage = max(1, min((int) ($filters['per_page'] ?? 15), 100));

        return $this->pledgeRepository->paginateForAdmin($filters, $perPage);
    }

    public function findForUser(User $user, string $uuid): Pledge
    {
        $pledge = $this->pledgeRepository->findByUuidForUser($user->id, $uuid);

        if (! $pledge instanceof Pledge) {
            throw new ApiException('Pledge not found.', 404);
        }

        return $pledge;
    }

    /**
     * Number of installments that fit between start_date and end_date at the given frequency's
     * interval (e.g. monthly over 3 calendar months = 3 installments: start, +1mo, +2mo).
     */
    private function deriveInstallmentCount(Carbon $startDate, Carbon $endDate, PledgeFrequencyEnum $frequency): int
    {
        $count = intdiv($startDate->diffInMonths($endDate), $frequency->intervalMonths()) + 1;

        if ($count < 2) {
            throw new ApiException('The selected end date is too soon for a '.$frequency->value.' pledge; choose a later end date.', 422);
        }

        if ($count > 60) {
            throw new ApiException('The selected date range is too long; choose a later start date, an earlier end date, or a less frequent interval.', 422);
        }

        return $count;
    }

    /**
     * @return array{sequence: int, amount: string, due_date: string}[]
     */
    private function buildInstallmentSchedule(float $totalAmount, int $installmentCount, PledgeFrequencyEnum $frequency, string $anchorDate): array
    {
        $base = round($totalAmount / $installmentCount, 2);
        $schedule = [];
        $anchor = Carbon::parse($anchorDate);

        for ($sequence = 1; $sequence <= $installmentCount; $sequence++) {
            $amount = $sequence === $installmentCount
                ? round($totalAmount - $base * ($installmentCount - 1), 2)
                : $base;

            $schedule[] = [
                'sequence' => $sequence,
                'amount' => number_format($amount, 2, '.', ''),
                'due_date' => $anchor->copy()->addMonths($frequency->intervalMonths() * ($sequence - 1))->toDateString(),
            ];
        }

        return $schedule;
    }

    /**
     * Kicks off payment for one installment; records a *pending* PledgePayment row for
     * verifyPayment() to find later, since nothing is marked paid until the gateway confirms it.
     *
     * @return array{authorization_url: ?string, access_code: ?string, client_secret: ?string, publishable_key: ?string, reference: string, gateway: string}
     */
    private function initializePaymentFor(?User $user, Pledge $pledge, PledgeInstallment $installment, ?string $guestEmail = null): array
    {
        $reference = 'PLG_'.strtoupper(Str::random(20));
        $email = $user->email ?? $guestEmail;

        $initialization = $this->paymentGatewayService->initialize(
            $reference,
            (string) $installment->amount,
            $pledge->currency,
            $email,
            ['pledge_uuid' => $pledge->uuid, 'installment_uuid' => $installment->uuid],
        );

        $this->paymentRepository->create([
            'pledge_id' => $pledge->id,
            'pledge_installment_id' => $installment->id,
            'user_id' => $user?->id,
            'amount' => $installment->amount,
            'currency' => $pledge->currency,
            'gateway' => $initialization['gateway'],
            'gateway_reference' => $initialization['reference'],
            'gateway_transaction_id' => $initialization['gateway_transaction_id'],
            'status' => PaymentStatusEnum::PENDING->value,
        ]);

        return $initialization;
    }

    /**
     * Guests have no account to hold an in-app notification, so they get a direct email
     * receipt instead of {@see GenericDatabaseNotification} (which requires a Notifiable model).
     *
     * @return string a human-readable note on which email was sent, for the verify response.
     */
    private function notifyPaymentSucceeded(Pledge $pledge, Campaign $campaign, PledgePayment $payment, string $reference): string
    {
        $receiptUrl = URL::signedRoute('pledge-receipts.download', ['uuid' => $payment->uuid]);

        if ($pledge->isGuest()) {
            $this->sendGuestReceipt($pledge, $campaign, $payment, $reference, $receiptUrl);

            return 'A payment receipt email has been sent to '.$pledge->guest_email.'.';
        }

        $detailsRows = array_filter([
            ['label' => 'Donor Name', 'value' => $pledge->donorName()],
            ['label' => 'Campaign', 'value' => $campaign->title],
            ['label' => 'Amount', 'value' => Money::format($payment->amount, $payment->currency)],
            $payment->method !== null ? ['label' => 'Payment Method', 'value' => PaymentMethodEnum::from($payment->method)->label()] : null,
            ['label' => 'Payment Date', 'value' => ($payment->paid_at ?? now())->toFormattedDateString()],
            ['label' => 'Receipt No.', 'value' => $reference],
        ]);

        $notification = new GenericDatabaseNotification(
            module: ModuleEnums::fundraising->value,
            event: 'payment_succeeded',
            title: 'Payment received',
            message: 'Thank you! Your payment of '.$pledge->currency.' '.number_format((float) $pledge->amount_paid, 2).' towards "'.$campaign->title.'" was received.',
            meta: ['pledge_uuid' => $pledge->uuid, 'campaign_uuid' => $campaign->uuid],
            actionUrl: $receiptUrl,
            actionText: 'Download Receipt',
            sendMail: true,
            mailSubject: 'Payment received - '.$campaign->title,
            detailsRows: $detailsRows,
        );

        try {
            $this->notificationDispatchService->notifyUsersByUuids([$pledge->user->uuid], $notification);
        } catch (\Throwable $th) {
            // A mail failure here must not roll back the payment-settlement transaction it runs
            // inside - matches DonationService::notifyPaymentSucceeded()'s same guard.
            Log::warning('Pledge payment-succeeded notification failed.', [
                'pledge_uuid' => $pledge->uuid,
                'error' => $th->getMessage(),
            ]);
        }

        return 'A payment confirmation email has been sent to your registered email address.';
    }

    /**
     * Notifies only the "Institution Admin" role. For NGD campaigns (which span many
     * institutions), uses the pledger's own institution, not every participant - matches
     * DonationService::notifyInstitutionOfDonation()'s same reasoning.
     */
    private function notifyInstitutionOfPledgePayment(Pledge $pledge, Campaign $campaign, PledgePayment $payment): void
    {
        $institutionId = $this->resolvePledgeInstitutionId($pledge, $campaign);

        if ($institutionId === null) {
            return;
        }

        $adminUuids = $this->adminRepository->uuidsForInstitutionsWithRole([$institutionId], eRole::INSTITUTION_ADMIN->value);

        try {
            $this->notificationDispatchService->notifyAdminsByUuids($adminUuids, new GenericDatabaseNotification(
                module: ModuleEnums::fundraising->value,
                event: 'pledge_payment_received',
                title: 'New pledge payment received',
                message: $pledge->donorName().' paid '.Money::format($payment->amount, $payment->currency).' towards their pledge for "'.$campaign->title.'".',
                meta: ['pledge_uuid' => $pledge->uuid, 'campaign_uuid' => $campaign->uuid],
                sendMail: true,
                mailSubject: 'New pledge payment received - '.$campaign->title,
            ));
        } catch (\Throwable $th) {
            // Same reasoning as notifyPaymentSucceeded(): isolate mail failures from the transaction.
            Log::warning('Institution pledge-payment-received notification failed.', [
                'pledge_uuid' => $pledge->uuid,
                'institution_id' => $institutionId,
                'error' => $th->getMessage(),
            ]);
        }
    }

    /**
     * Acknowledges the pledge itself, before any money moves; payment receipts follow separately.
     *
     * @param  list<array{sequence: int, amount: string, due_date: string}>  $schedule
     */
    private function notifyPledgeCreated(Pledge $pledge, Campaign $campaign, PledgeFrequencyEnum $frequency, array $schedule): void
    {
        $title = 'Pledge received';
        $subject = 'Pledge received - '.$campaign->title;
        $message = 'Thank you, '.$pledge->donorName().'! We have received your pledge of '
            .Money::format($pledge->total_amount, $pledge->currency).' towards "'.$campaign->title.'". '
            .'This confirms your pledge and is not a payment receipt; you will get a receipt each time a payment is made.';
        $detailsRows = $this->pledgeDetailsRows($pledge, $campaign, $frequency, $schedule);

        try {
            if ($pledge->isGuest()) {
                Mail::to($pledge->guest_email)->send(new PledgeAcknowledgementMail(
                    app(ThemeResolver::class)->resolveForMail(),
                    $subject,
                    $title,
                    $message,
                    $detailsRows,
                ));

                return;
            }

            $this->notificationDispatchService->notifyUsersByUuids([$pledge->user->uuid], new GenericDatabaseNotification(
                module: ModuleEnums::fundraising->value,
                event: 'pledge_created',
                title: $title,
                message: $message,
                meta: ['pledge_uuid' => $pledge->uuid, 'campaign_uuid' => $campaign->uuid],
                sendMail: true,
                mailSubject: $subject,
                detailsRows: $detailsRows,
            ));
        } catch (\Throwable $th) {
            // Must not roll back the pledge-creation transaction this runs inside.
            Log::warning('Pledge acknowledgement notification failed.', [
                'pledge_uuid' => $pledge->uuid,
                'error' => $th->getMessage(),
            ]);
        }
    }

    /**
     * @param  list<array{sequence: int, amount: string, due_date: string}>  $schedule
     */
    private function notifyInstitutionOfPledge(Pledge $pledge, Campaign $campaign, PledgeFrequencyEnum $frequency, array $schedule): void
    {
        $institutionId = $this->resolvePledgeInstitutionId($pledge, $campaign);

        if ($institutionId === null) {
            return;
        }

        $adminUuids = $this->adminRepository->uuidsForInstitutionsWithRole([$institutionId], eRole::INSTITUTION_ADMIN->value);

        try {
            $this->notificationDispatchService->notifyAdminsByUuids($adminUuids, new GenericDatabaseNotification(
                module: ModuleEnums::fundraising->value,
                event: 'pledge_received',
                title: 'New pledge received',
                message: $pledge->donorName().' pledged '.Money::format($pledge->total_amount, $pledge->currency)
                    .' ('.strtolower($frequency->label()).') towards "'.$campaign->title.'". No payment has been made yet.',
                meta: ['pledge_uuid' => $pledge->uuid, 'campaign_uuid' => $campaign->uuid],
                sendMail: true,
                mailSubject: 'New pledge received - '.$campaign->title,
                detailsRows: $this->pledgeDetailsRows($pledge, $campaign, $frequency, $schedule),
            ));
        } catch (\Throwable $th) {
            Log::warning('Institution pledge-received notification failed.', [
                'pledge_uuid' => $pledge->uuid,
                'institution_id' => $institutionId,
                'error' => $th->getMessage(),
            ]);
        }
    }

    /**
     * @param  list<array{sequence: int, amount: string, due_date: string}>  $schedule
     * @return list<array{label: string, value: string}>
     */
    private function pledgeDetailsRows(Pledge $pledge, Campaign $campaign, PledgeFrequencyEnum $frequency, array $schedule): array
    {
        $currency = $pledge->currency;
        $first = $schedule[0];
        $firstDue = Carbon::parse($first['due_date'])->toFormattedDateString();
        $paymentCount = count($schedule);

        return array_values(array_filter([
            ['label' => 'Donor Name', 'value' => $pledge->donorName()],
            ['label' => 'Donor Email', 'value' => $pledge->donorEmail()],
            ['label' => 'Campaign', 'value' => $campaign->title],
            ['label' => 'Pledge Amount', 'value' => Money::format($pledge->total_amount, $currency)],
            ['label' => 'Frequency', 'value' => $frequency->label()],
            $frequency->isRecurring()
                ? ['label' => 'Payment Plan', 'value' => $paymentCount.' '.strtolower($frequency->label()).' payment'.($paymentCount === 1 ? '' : 's').' of '.Money::format($first['amount'], $currency)]
                : null,
            $frequency->isRecurring() ? ['label' => 'Start Date', 'value' => $pledge->start_date?->toFormattedDateString()] : null,
            $frequency->isRecurring() ? ['label' => 'End Date', 'value' => $pledge->end_date?->toFormattedDateString()] : null,
            $frequency->isRecurring()
                ? ['label' => 'First Payment Due', 'value' => $firstDue.' ('.Money::format($first['amount'], $currency).')']
                : ['label' => 'Expected Payment Date', 'value' => $firstDue],
            ['label' => 'Status', 'value' => 'Awaiting first payment'],
            ['label' => 'Recognition', 'value' => $pledge->is_anonymous ? 'Anonymous' : 'Name shown'],
            ['label' => 'Pledge Date', 'value' => ($pledge->created_at ?? now())->toFormattedDateString()],
        ], fn ($row) => $row !== null && filled($row['value'])));
    }

    private function resolvePledgeInstitutionId(Pledge $pledge, Campaign $campaign): ?int
    {
        if ($campaign->type === CampaignTypeEnum::STANDARD->value) {
            return $this->campaignInstitutionRepository->allForCampaign($campaign->id)->first()?->institution_id;
        }

        return $pledge->user !== null ? $this->institutionIdFor($pledge->user) : null;
    }

    /**
     * A logged-in pledger may only pledge to a campaign run by their own institution, or to a
     * platform-wide campaign (no `campaign_institutions` rows at all - never unpledgeable).
     * Guests are unrestricted, same as the public browse listing (see
     * project_donor_institution_scoping_fix memory): no institution to check against. Matches
     * DonationService::assertDonorMayGiveToCampaign()'s exact rule.
     */
    private function assertDonorMayGiveToCampaign(?User $user, Campaign $campaign): void
    {
        if ($user === null) {
            return;
        }

        $campaignInstitutionIds = $this->campaignInstitutionRepository->allForCampaign($campaign->id)
            ->pluck('institution_id')->all();

        if ($campaignInstitutionIds === []) {
            return;
        }

        $donorInstitutionId = $this->institutionIdFor($user);

        if ($donorInstitutionId === null || ! in_array($donorInstitutionId, $campaignInstitutionIds, true)) {
            throw new ApiException('This campaign is not available to your institution.', 403);
        }
    }

    /** Resolves a pledger's own onboarded Institution.id from their tertiary_institution_id, same pattern as CampaignService::institutionIdFor(). */
    private function institutionIdFor(User $user): ?int
    {
        if ($user->tertiary_institution_id === null) {
            return null;
        }

        return $this->institutionRepository
            ->institutionIdsByTertiaryInstitutionIds([$user->tertiary_institution_id])[$user->tertiary_institution_id]
            ?? null;
    }

    private function sendGuestReceipt(Pledge $pledge, Campaign $campaign, PledgePayment $payment, string $reference, string $receiptUrl): void
    {
        try {
            $theme = app(ThemeResolver::class)->resolveForMail();

            Mail::to($pledge->guest_email)->send(new PaymentReceiptMail(
                $pledge->guest_name,
                $theme,
                $campaign->title,
                Money::format($payment->amount, $payment->currency),
                $reference,
                $receiptUrl,
                $payment->method !== null ? PaymentMethodEnum::from($payment->method)->label() : null,
                ($payment->paid_at ?? now())->toFormattedDateString(),
            ));
        } catch (\Throwable $th) {
            Log::warning('Guest payment receipt email failed.', [
                'pledge_uuid' => $pledge->uuid,
                'exception' => $th::class,
                'message' => $th->getMessage(),
            ]);
        }
    }
}
