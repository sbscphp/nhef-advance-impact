<?php

namespace App\Services\Fundraising;

use App\Enums\AuditActionEnum;
use App\Enums\CampaignTypeEnum;
use App\Enums\DonationFrequencyEnum;
use App\Enums\DonationStatusEnum;
use App\Enums\eRole;
use App\Enums\ModuleEnums;
use App\Enums\PaymentMethodEnum;
use App\Enums\PaymentStatusEnum;
use App\Enums\UserTypeEnum;
use App\Exceptions\ApiException;
use App\Helpers\GeneralHelper;
use App\Mail\PaymentReceiptMail;
use App\Models\Admin;
use App\Models\Campaign;
use App\Models\Donation;
use App\Models\DonationPayment;
use App\Models\User;
use App\Notifications\GenericDatabaseNotification;
use App\Repositories\Contracts\Admin\AdminRepositoryInterface;
use App\Repositories\Contracts\Campaign\CampaignRepositoryInterface;
use App\Repositories\Contracts\CampaignInstitution\CampaignInstitutionRepositoryInterface;
use App\Repositories\Contracts\Donation\DonationPaymentRepositoryInterface;
use App\Repositories\Contracts\Donation\DonationRepositoryInterface;
use App\Repositories\Contracts\DonorTier\DonorTierRepositoryInterface;
use App\Repositories\Contracts\Institution\InstitutionRepositoryInterface;
use App\Repositories\Contracts\User\UserRepositoryInterface;
use App\Services\CustomFields\CustomFieldValueService;
use App\Services\Notifications\NotificationDispatchService;
use App\Services\Settings\PaymentMethodService;
use App\Services\Theme\ThemeResolver;
use App\Services\ThirdParty\Payment\PaymentGatewayService;
use App\Support\Money;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

class DonationService
{
    public function __construct(
        private readonly CampaignRepositoryInterface $campaignRepository,
        private readonly DonationRepositoryInterface $donationRepository,
        private readonly DonationPaymentRepositoryInterface $paymentRepository,
        private readonly PaymentGatewayService $paymentGatewayService,
        private readonly NotificationDispatchService $notificationDispatchService,
        private readonly PaymentMethodService $paymentMethodService,
        private readonly DonorTierRepositoryInterface $donorTierRepository,
        private readonly CustomFieldValueService $customFieldValueService,
        private readonly AdminRepositoryInterface $adminRepository,
        private readonly CampaignInstitutionRepositoryInterface $campaignInstitutionRepository,
        private readonly InstitutionRepositoryInterface $institutionRepository,
        private readonly UserRepositoryInterface $userRepository,
    ) {}

    /**
     * @param  ?User  $user  Null for a guest donation (BRD ENT-04); $validated must then carry
     *                       `full_name` and `email` (see GuestMakeDonationRequest).
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    public function createDonation(?User $user, array $validated, Request $request): array
    {
        $campaign = $this->campaignRepository->findActiveByUuid($validated['campaign_uuid']);

        if (! $campaign instanceof Campaign) {
            throw new ApiException('Campaign not found.', 404);
        }

        if (! $campaign->isOpenForDonations()) {
            throw new ApiException('This campaign is not currently accepting donations.', 422);
        }

        $this->assertDonorMayGiveToCampaign($user, $campaign);

        $frequency = DonationFrequencyEnum::from($validated['frequency']);

        if (! $frequency->isRecurring() && ! $campaign->allow_one_time) {
            throw new ApiException('This campaign does not accept one-time donations.', 422);
        }

        if ($frequency->isRecurring() && ! $campaign->allow_recurring) {
            throw new ApiException('This campaign does not accept recurring donations.', 422);
        }

        return DB::transaction(function () use ($user, $campaign, $validated, $frequency, $request): array {
            $donation = $this->donationRepository->create([
                'campaign_id' => $campaign->id,
                'user_id' => $user?->id,
                'guest_name' => $user === null ? $validated['full_name'] : null,
                'guest_email' => $user === null ? $validated['email'] : null,
                'frequency' => $frequency->value,
                'currency' => $campaign->currency,
                'amount' => $validated['amount'],
                'total_received' => 0,
                'status' => DonationStatusEnum::PENDING->value,
                'is_anonymous' => (bool) ($validated['is_anonymous'] ?? false),
                'next_charge_at' => null,
            ]);

            if (! empty($validated['custom_field_values'])) {
                $this->customFieldValueService->updateForFieldable($donation, ModuleEnums::donation->value, $validated['custom_field_values']);
            }

            $initialization = $this->initializePaymentFor($user, $donation, $validated['email'] ?? null);

            $donorName = $user?->displayName() ?? $validated['full_name'];

            GeneralHelper::storeAuditLog(
                $user === null ? UserTypeEnum::GUEST : UserTypeEnum::CUSTOMER,
                AuditActionEnum::DONATION_CREATED,
                $request,
                $user?->uuid,
                [
                    'campaign_uuid' => $campaign->uuid,
                    'frequency' => $frequency->value,
                    'amount' => $validated['amount'],
                    'guest' => $user === null,
                    'donor_email' => $donation->donorEmail(),
                ],
                $donorName.' made a donation to '.$campaign->title.'.',
                Donation::class,
                $donation->uuid,
                ModuleEnums::fundraising,
                201,
            );

            return [
                'donation' => $this->donationRepository->loadFresh($donation, ['user', 'campaign', 'payments']),
                'authorization_url' => $initialization['authorization_url'],
                'access_code' => $initialization['access_code'],
                'client_secret' => $initialization['client_secret'],
                'publishable_key' => $initialization['publishable_key'],
                'reference' => $initialization['reference'],
            ];
        });
    }

    /**
     * An admin recording a gift already received outside the online checkout (cash, check,
     * bank/wire transfer, etc.): the payment is recorded as successful immediately, one-time
     * only, with the same notifications as an online donation. Both lookups below already go
     * through Campaign/User's own TenantScope (BelongsToTenant), so an institution admin can
     * only resolve a campaign or donor belonging to their own institution; no separate check needed.
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    public function recordManualDonation(Admin $admin, array $validated, Request $request): array
    {
        $donor = $this->userRepository->findByUuid($validated['donor_uuid']);

        if (! $donor instanceof User) {
            throw new ApiException('Donor not found.', 404);
        }

        $campaign = $this->campaignRepository->findActiveByUuid($validated['campaign_uuid']);

        if (! $campaign instanceof Campaign) {
            throw new ApiException('Campaign not found.', 404);
        }

        return DB::transaction(function () use ($admin, $donor, $campaign, $validated, $request): array {
            $paidAt = Carbon::parse($validated['paid_at']);

            $donation = $this->donationRepository->create([
                'campaign_id' => $campaign->id,
                'user_id' => $donor->id,
                'guest_name' => null,
                'guest_email' => null,
                'frequency' => DonationFrequencyEnum::ONE_TIME->value,
                'currency' => $validated['currency'],
                'amount' => $validated['amount'],
                'total_received' => $validated['amount'],
                'status' => DonationStatusEnum::COMPLETED->value,
                'is_anonymous' => false,
                'next_charge_at' => null,
                'completed_at' => $paidAt,
            ]);

            $reference = 'DON_'.strtoupper(Str::random(20));

            $payment = $this->paymentRepository->create([
                'donation_id' => $donation->id,
                'user_id' => $donor->id,
                'amount' => $validated['amount'],
                'currency' => $validated['currency'],
                'method' => $validated['payment_method'],
                'gateway' => 'manual',
                'gateway_reference' => $reference,
                'status' => PaymentStatusEnum::SUCCESSFUL->value,
                'paid_at' => $paidAt,
                'meta' => array_filter([
                    'recorded_by' => $admin->uuid,
                    'recorded_by_name' => $admin->name,
                    'manual_reference' => $validated['reference'] ?? null,
                ]),
            ]);

            $campaign = $this->campaignRepository->incrementRaisedAmount($campaign, (string) $validated['amount']);

            GeneralHelper::storeAuditLog(
                UserTypeEnum::ADMIN,
                AuditActionEnum::DONATION_CREATED,
                $request,
                $admin->uuid,
                [
                    'donation_uuid' => $donation->uuid,
                    'campaign_uuid' => $campaign->uuid,
                    'donor_uuid' => $donor->uuid,
                    'amount' => (string) $validated['amount'],
                    'payment_method' => $validated['payment_method'],
                ],
                $admin->name.' recorded a donation from '.$donor->displayName().' to '.$campaign->title.'.',
                Donation::class,
                $donation->uuid,
                ModuleEnums::fundraising,
                201,
            );

            $emailNotice = $this->notifyPaymentSucceeded($donation, $campaign, $payment, $reference);
            $this->notifyInstitutionOfDonation($donation, $campaign, $payment);

            return [
                'donation' => $this->donationRepository->loadFresh($donation, ['user', 'campaign', 'payments']),
                'email_notice' => $emailNotice,
            ];
        });
    }

    /**
     * Charges the next cycle of an active recurring donation (the donor manually triggers each
     * cycle, or retries a failed one); the donation equivalent of PledgeService::payInstallment().
     *
     * @return array<string, mixed>
     */
    public function chargeNextCycle(User $user, string $donationUuid, Request $request): array
    {
        $donation = $this->findForUser($user, $donationUuid);

        if (! $donation->isRecurring()) {
            throw new ApiException('This is a one-time donation and cannot be charged again.', 422);
        }

        if (in_array($donation->status, [DonationStatusEnum::CANCELLED->value, DonationStatusEnum::FAILED->value, DonationStatusEnum::PAUSED->value], true)) {
            throw new ApiException('This donation is no longer accepting payments.', 422);
        }

        $initialization = $this->initializePaymentFor($user, $donation);

        GeneralHelper::storeAuditLog(
            UserTypeEnum::CUSTOMER,
            AuditActionEnum::PAYMENT_INITIATED,
            $request,
            $user->uuid,
            ['donation_uuid' => $donation->uuid],
            $user->displayName().' initiated the next donation cycle for "'.$donation->campaign->title.'".',
            Donation::class,
            $donation->uuid,
            ModuleEnums::fundraising,
            200,
        );

        return $initialization;
    }

    /**
     * Pauses an active recurring donation; no further cycles can be charged until resumed.
     */
    public function pauseDonation(User $user, string $donationUuid, Request $request): Donation
    {
        $donation = $this->findForUser($user, $donationUuid);

        if (! $donation->isRecurring() || $donation->status !== DonationStatusEnum::ACTIVE->value) {
            throw new ApiException('Only an active recurring donation can be paused.', 422);
        }

        $donation = $this->donationRepository->update($donation, [
            'status' => DonationStatusEnum::PAUSED->value,
            'paused_at' => now(),
        ]);

        GeneralHelper::storeAuditLog(
            UserTypeEnum::CUSTOMER,
            AuditActionEnum::DONATION_PAUSED,
            $request,
            $user->uuid,
            ['donation_uuid' => $donation->uuid],
            $user->displayName().' paused a recurring donation to "'.$donation->campaign->title.'".',
            Donation::class,
            $donation->uuid,
            ModuleEnums::fundraising,
            200,
        );

        return $donation;
    }

    /**
     * Resumes a paused recurring donation; the donor can charge its next cycle again.
     */
    public function resumeDonation(User $user, string $donationUuid, Request $request): Donation
    {
        $donation = $this->findForUser($user, $donationUuid);

        if ($donation->status !== DonationStatusEnum::PAUSED->value) {
            throw new ApiException('Only a paused donation can be resumed.', 422);
        }

        $donation = $this->donationRepository->update($donation, [
            'status' => DonationStatusEnum::ACTIVE->value,
            'paused_at' => null,
        ]);

        GeneralHelper::storeAuditLog(
            UserTypeEnum::CUSTOMER,
            AuditActionEnum::DONATION_RESUMED,
            $request,
            $user->uuid,
            ['donation_uuid' => $donation->uuid],
            $user->displayName().' resumed a recurring donation to "'.$donation->campaign->title.'".',
            Donation::class,
            $donation->uuid,
            ModuleEnums::fundraising,
            200,
        );

        return $donation;
    }

    /**
     * Cancels a recurring donation for good; unlike pause, this cannot be undone by resuming.
     */
    public function cancelDonation(User $user, string $donationUuid, Request $request): Donation
    {
        $donation = $this->findForUser($user, $donationUuid);

        if (! $donation->isRecurring() || ! in_array($donation->status, [DonationStatusEnum::ACTIVE->value, DonationStatusEnum::PAUSED->value], true)) {
            throw new ApiException('Only an active or paused recurring donation can be cancelled.', 422);
        }

        $donation = $this->donationRepository->update($donation, [
            'status' => DonationStatusEnum::CANCELLED->value,
            'cancelled_at' => now(),
        ]);

        GeneralHelper::storeAuditLog(
            UserTypeEnum::CUSTOMER,
            AuditActionEnum::DONATION_CANCELLED,
            $request,
            $user->uuid,
            ['donation_uuid' => $donation->uuid],
            $user->displayName().' cancelled a recurring donation to "'.$donation->campaign->title.'".',
            Donation::class,
            $donation->uuid,
            ModuleEnums::fundraising,
            200,
        );

        return $donation;
    }

    /**
     * Changes the amount and/or frequency of an active or paused recurring donation; doesn't
     * charge anything, only what the next "Charge next cycle" call will use. Frequency can
     * only change between recurring cadences (use cancelDonation() to stop recurring).
     *
     * @param  array{amount?: numeric-string|float, frequency?: string}  $validated
     */
    public function modifyDonation(User $user, string $donationUuid, array $validated, Request $request): Donation
    {
        $donation = $this->findForUser($user, $donationUuid);

        if (! $donation->isRecurring() || ! in_array($donation->status, [DonationStatusEnum::ACTIVE->value, DonationStatusEnum::PAUSED->value], true)) {
            throw new ApiException('Only an active or paused recurring donation can be modified.', 422);
        }

        $updates = [];

        if (array_key_exists('amount', $validated)) {
            $updates['amount'] = $validated['amount'];
        }

        if (array_key_exists('frequency', $validated) && $validated['frequency'] !== $donation->frequency) {
            $newFrequency = DonationFrequencyEnum::from($validated['frequency']);
            $updates['frequency'] = $newFrequency->value;
            // Charging is donor-triggered, not scheduled, so this is a reminder date; it must
            // reflect the new cadence rather than one computed under the old cadence.
            $updates['next_charge_at'] = now()->addMonths($newFrequency->intervalMonths())->toDateString();
        }

        if ($updates === []) {
            return $donation;
        }

        $donation = $this->donationRepository->update($donation, $updates);

        GeneralHelper::storeAuditLog(
            UserTypeEnum::CUSTOMER,
            AuditActionEnum::DONATION_MODIFIED,
            $request,
            $user->uuid,
            ['donation_uuid' => $donation->uuid, ...$updates],
            $user->displayName().' modified a recurring donation to "'.$donation->campaign->title.'".',
            Donation::class,
            $donation->uuid,
            ModuleEnums::fundraising,
            200,
        );

        return $donation;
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

        if (! $payment instanceof DonationPayment) {
            throw new ApiException('Payment not found.', 404);
        }

        // Already settled by the other entry point (webhook vs frontend verify); nothing to do,
        // and no new email was sent by this call - that happened whenever it first settled.
        if ($payment->status === PaymentStatusEnum::SUCCESSFUL->value) {
            return ['payment' => $payment, 'donation' => $payment->donation, 'email_notice' => null];
        }

        $result = $this->paymentGatewayService->verify($reference, $payment->gateway, $payment->gateway_transaction_id);

        return DB::transaction(function () use ($reference, $result, $request): array {
            // Re-fetch under a row lock: the webhook and this call could both reach here for the
            // same payment. Only the one that wins the lock settles it.
            $payment = $this->paymentRepository->findByReferenceForUpdate($reference);

            if (! $payment instanceof DonationPayment) {
                throw new ApiException('Payment not found.', 404);
            }

            if ($payment->status === PaymentStatusEnum::SUCCESSFUL->value) {
                return ['payment' => $payment, 'donation' => $payment->donation, 'email_notice' => null];
            }

            return $result['status'] !== 'successful'
                ? $this->settleFailedPayment($payment, $result, $reference, $request)
                : $this->settleSuccessfulPayment($payment, $result, $reference, $request);
        });
    }

    /**
     * Charges one due cycle off-session against the donor's default saved payment method. No
     * card on file is a normal outcome, not a system error; it's recorded as a failed charge.
     */
    public function chargeRecurringDonation(Donation $donation, Request $request): array
    {
        $user = $donation->user;
        $paymentMethod = $user !== null
            ? $this->paymentMethodService->listForUser($user)->firstWhere('is_default', true)
            : null;

        $reference = 'DON_'.strtoupper(Str::random(20));

        $payment = $this->paymentRepository->create([
            'donation_id' => $donation->id,
            'user_id' => $user?->id,
            'amount' => $donation->amount,
            'currency' => $donation->currency,
            'gateway' => $paymentMethod->gateway ?? 'none',
            'gateway_reference' => $reference,
            'status' => PaymentStatusEnum::PENDING->value,
        ]);

        if ($paymentMethod === null || $user === null) {
            $result = $this->noSavedMethodResult();
            $settled = $this->settleFailedPayment($payment, $result, $reference, $request);
            $this->notifyRecurringChargeFailed($donation, $payment);

            return $settled;
        }

        $result = $this->paymentGatewayService->charge(
            $reference,
            (string) $donation->amount,
            $donation->currency,
            $user->email,
            $paymentMethod->authorization_code,
            $paymentMethod->gateway,
            ['donation_uuid' => $donation->uuid],
        );

        if ($result['status'] !== 'successful') {
            $settled = $this->settleFailedPayment($payment, $result, $reference, $request);
            $this->notifyRecurringChargeFailed($donation, $payment);

            return $settled;
        }

        return $this->settleSuccessfulPayment($payment, $result, $reference, $request);
    }

    /**
     * @return array{status: string, amount: ?string, currency: ?string, paid_at: ?string, channel: ?string, card_last_four: ?string, authorization: array{authorization_code: ?string, signature: ?string, reusable: bool, card_type: ?string, last4: ?string, exp_month: ?string, exp_year: ?string, bin: ?string, bank: ?string}}
     */
    private function noSavedMethodResult(): array
    {
        return [
            'status' => 'failed',
            'amount' => null,
            'currency' => null,
            'paid_at' => null,
            'channel' => null,
            'card_last_four' => null,
            'authorization' => [
                'authorization_code' => null,
                'signature' => null,
                'reusable' => false,
                'card_type' => null,
                'last4' => null,
                'exp_month' => null,
                'exp_year' => null,
                'bin' => null,
                'bank' => null,
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $result
     */
    private function settleFailedPayment(DonationPayment $payment, array $result, string $reference, Request $request): array
    {
        $payment = $this->paymentRepository->markFailed($payment);

        GeneralHelper::storeAuditLog(
            $payment->user === null ? UserTypeEnum::GUEST : UserTypeEnum::CUSTOMER,
            AuditActionEnum::PAYMENT_FAILED,
            $request,
            $payment->user?->uuid,
            ['reference' => $reference, 'gateway_status' => $result['status'], 'donor_email' => $payment->donation->donorEmail()],
            'Payment for a donation failed or was not completed.',
            DonationPayment::class,
            $payment->uuid,
            ModuleEnums::fundraising,
            200,
        );

        return ['payment' => $payment, 'donation' => $payment->donation, 'email_notice' => null];
    }

    /**
     * @param  array<string, mixed>  $result
     */
    private function settleSuccessfulPayment(DonationPayment $payment, array $result, string $reference, Request $request): array
    {
        return DB::transaction(function () use ($payment, $result, $reference, $request): array {
            // Captured before markSuccessful() below so it reflects the total *excluding* this
            // payment; used to detect a tier crossing (REC-04) once this payment is counted.
            $previousNgnTotal = ($payment->user !== null && $payment->currency === 'NGN')
                ? $this->paymentRepository->sumSuccessfulForUser($payment->user->id, null, null)
                : null;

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

            if ($previousNgnTotal !== null) {
                $newNgnTotal = (string) ((float) $previousNgnTotal + (float) $payment->amount);
                $this->notifyTierUpgradeIfAny($payment->user, $previousNgnTotal, $newNgnTotal);
            }

            $donation = $payment->donation;
            $campaign = $donation->campaign;
            $frequency = DonationFrequencyEnum::from($donation->frequency);

            $donation = $this->donationRepository->incrementTotalReceived($donation, (string) $payment->amount);

            $isNowComplete = ! $frequency->isRecurring();

            $donation = $this->donationRepository->update($donation, [
                'status' => $isNowComplete ? DonationStatusEnum::COMPLETED->value : DonationStatusEnum::ACTIVE->value,
                'completed_at' => $isNowComplete ? now() : null,
                'next_charge_at' => $frequency->isRecurring() ? now()->addMonths($frequency->intervalMonths())->toDateString() : null,
            ]);

            $campaign = $this->campaignRepository->incrementRaisedAmount($campaign, (string) $payment->amount);

            $userType = $payment->user === null ? UserTypeEnum::GUEST : UserTypeEnum::CUSTOMER;

            GeneralHelper::storeAuditLog(
                $userType,
                AuditActionEnum::PAYMENT_SUCCEEDED,
                $request,
                $payment->user?->uuid,
                ['reference' => $reference, 'amount' => (string) $payment->amount, 'donor_email' => $donation->donorEmail()],
                'Payment for a donation succeeded.',
                DonationPayment::class,
                $payment->uuid,
                ModuleEnums::fundraising,
                200,
            );

            if ($isNowComplete) {
                GeneralHelper::storeAuditLog(
                    $userType,
                    AuditActionEnum::DONATION_COMPLETED,
                    $request,
                    $payment->user?->uuid,
                    ['donation_uuid' => $donation->uuid],
                    'Donation fully paid.',
                    Donation::class,
                    $donation->uuid,
                    ModuleEnums::fundraising,
                    200,
                );
            }

            $emailNotice = $this->notifyPaymentSucceeded($donation, $campaign, $payment, $reference);
            $this->notifyInstitutionOfDonation($donation, $campaign, $payment);

            return [
                'payment' => $payment,
                'donation' => $this->donationRepository->loadFresh($donation, ['user', 'campaign', 'payments']),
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

        return $this->donationRepository->paginateForUser($user->id, $filters, $perPage);
    }

    public function findForUser(User $user, string $uuid): Donation
    {
        $donation = $this->donationRepository->findByUuidForUser($user->id, $uuid);

        if (! $donation instanceof Donation) {
            throw new ApiException('Donation not found.', 404);
        }

        return $donation;
    }

    /**
     * Flat, cross-donation transaction log for the "Donation History" screen: every payment
     * the donor has made, regardless of which donation it belongs to.
     *
     * @param  array<string, mixed>  $filters
     */
    public function paginatePaymentsForUser(User $user, array $filters): LengthAwarePaginator
    {
        $perPage = max(1, min((int) ($filters['per_page'] ?? 15), 100));

        return $this->paymentRepository->paginateForUser($user->id, $filters, $perPage);
    }

    /**
     * Same filters as {@see self::paginatePaymentsForUser()}, capped instead of paginated, for
     * CSV/PDF export of the "Donation History" screen.
     *
     * @param  array<string, mixed>  $filters
     * @return array{0: Collection<int, DonationPayment>, 1: bool}
     */
    public function exportPaymentsForUser(User $user, array $filters): array
    {
        return $this->paymentRepository->exportForUser($user->id, $filters);
    }

    public function findPaymentForUser(User $user, string $uuid): DonationPayment
    {
        $payment = $this->paymentRepository->findByUuidForUser($user->id, $uuid);

        if (! $payment instanceof DonationPayment) {
            throw new ApiException('Payment not found.', 404);
        }

        return $payment;
    }

    /**
     * "Target" sums goal_amount across every campaign this donor has ever paid into (not
     * time-boxed, since a goal isn't a period-specific figure); "received" is date-scoped.
     *
     * @return array{target: string, received: string}
     */
    public function historyOverview(User $user, ?string $from, ?string $to): array
    {
        $target = $this->paymentRepository->distinctCampaignGoalTotalForUser($user->id);
        $received = $this->paymentRepository->sumSuccessfulForUser($user->id, $from, $to);

        return [
            'target' => $target,
            'target_formatted' => Money::format($target, 'NGN'),
            'received' => $received,
            'received_formatted' => Money::format($received, 'NGN'),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function paginatePaymentsForAdmin(array $filters): LengthAwarePaginator
    {
        $perPage = max(1, min((int) ($filters['per_page'] ?? 15), 100));

        return $this->paymentRepository->paginateForAdmin($filters, $perPage);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{0: Collection<int, DonationPayment>, 1: bool}
     */
    public function exportPaymentsForAdmin(array $filters): array
    {
        return $this->paymentRepository->exportForAdmin($filters);
    }

    public function findPaymentForAdmin(string $uuid): DonationPayment
    {
        $payment = $this->paymentRepository->findByUuidForAdmin($uuid);

        if (! $payment instanceof DonationPayment) {
            throw new ApiException('Donation payment not found.', 404);
        }

        return $payment;
    }

    /**
     * @return array{target: string, target_formatted: string, received: string, received_formatted: string}
     */
    public function adminHistoryOverview(?string $from, ?string $to): array
    {
        $target = $this->paymentRepository->distinctCampaignGoalTotalForAdmin();
        $received = $this->paymentRepository->sumSuccessfulForAdmin($from, $to);

        return [
            'target' => $target,
            'target_formatted' => Money::format($target, 'NGN'),
            'received' => $received,
            'received_formatted' => Money::format($received, 'NGN'),
        ];
    }

    /**
     * Kicks off payment for one donation cycle: mints our own reference, asks the gateway for
     * a checkout link, and records a *pending* DonationPayment row for verifyPayment() to
     * find later; nothing is marked paid until the gateway confirms it.
     *
     * @return array{authorization_url: ?string, access_code: ?string, client_secret: ?string, publishable_key: ?string, reference: string, gateway: string}
     */
    private function initializePaymentFor(?User $user, Donation $donation, ?string $guestEmail = null): array
    {
        $reference = 'DON_'.strtoupper(Str::random(20));
        $email = $user->email ?? $guestEmail;

        $initialization = $this->paymentGatewayService->initialize(
            $reference,
            (string) $donation->amount,
            $donation->currency,
            $email,
            ['donation_uuid' => $donation->uuid],
        );

        $this->paymentRepository->create([
            'donation_id' => $donation->id,
            'user_id' => $user?->id,
            'amount' => $donation->amount,
            'currency' => $donation->currency,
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
    private function notifyPaymentSucceeded(Donation $donation, Campaign $campaign, DonationPayment $payment, string $reference): string
    {
        $receiptUrl = URL::signedRoute('receipts.download', ['uuid' => $payment->uuid]);

        if ($donation->isGuest()) {
            $this->sendGuestReceipt($donation, $campaign, $payment, $reference, $receiptUrl);

            return 'A payment receipt email has been sent to '.$donation->guest_email.'.';
        }

        $detailsRows = array_filter([
            ['label' => 'Donor Name', 'value' => $donation->donorName()],
            ['label' => 'Campaign', 'value' => $campaign->title],
            ['label' => 'Amount', 'value' => Money::format($payment->amount, $payment->currency)],
            $payment->method !== null ? ['label' => 'Payment Method', 'value' => PaymentMethodEnum::from($payment->method)->label()] : null,
            ['label' => 'Payment Date', 'value' => ($payment->paid_at ?? now())->toFormattedDateString()],
            ['label' => 'Receipt No.', 'value' => $reference],
        ]);

        $notification = new GenericDatabaseNotification(
            module: ModuleEnums::fundraising->value,
            event: 'payment_succeeded',
            title: 'Donation received',
            message: 'Thank you! Your donation of '.Money::format($payment->amount, $payment->currency).' towards "'.$campaign->title.'" was received.',
            meta: ['donation_uuid' => $donation->uuid, 'campaign_uuid' => $campaign->uuid],
            actionUrl: $receiptUrl,
            actionText: 'Download Receipt',
            sendMail: true,
            mailSubject: 'Donation received - '.$campaign->title,
            detailsRows: $detailsRows,
        );

        try {
            $this->notificationDispatchService->notifyUsersByUuids([$donation->user->uuid], $notification);
        } catch (\Throwable $th) {
            // A mail failure here must not roll back the payment-settlement transaction it runs inside.
            Log::warning('Donor payment-succeeded notification failed.', [
                'donation_uuid' => $donation->uuid,
                'error' => $th->getMessage(),
            ]);
        }

        return 'A payment confirmation email has been sent to your registered email address.';
    }

    /**
     * Notifies only the "Institution Admin" role. For NGD campaigns (which span many
     * institutions), uses the donor's own institution, not every participant.
     */
    private function notifyInstitutionOfDonation(Donation $donation, Campaign $campaign, DonationPayment $payment): void
    {
        $institutionId = $this->resolveDonationInstitutionId($donation, $campaign);

        if ($institutionId === null) {
            return;
        }

        $adminUuids = $this->adminRepository->uuidsForInstitutionsWithRole([$institutionId], eRole::INSTITUTION_ADMIN->value);

        try {
            $this->notificationDispatchService->notifyAdminsByUuids($adminUuids, new GenericDatabaseNotification(
                module: ModuleEnums::fundraising->value,
                event: 'donation_received',
                title: 'New donation received',
                message: $donation->donorName().' donated '.Money::format($payment->amount, $payment->currency).' towards "'.$campaign->title.'".',
                meta: ['donation_uuid' => $donation->uuid, 'campaign_uuid' => $campaign->uuid],
                sendMail: true,
                mailSubject: 'New donation received - '.$campaign->title,
            ));
        } catch (\Throwable $th) {
            // Same reasoning as notifyPaymentSucceeded(): isolate mail failures from the transaction.
            Log::warning('Institution donation-received notification failed.', [
                'donation_uuid' => $donation->uuid,
                'institution_id' => $institutionId,
                'error' => $th->getMessage(),
            ]);
        }
    }

    private function resolveDonationInstitutionId(Donation $donation, Campaign $campaign): ?int
    {
        if ($campaign->type === CampaignTypeEnum::STANDARD->value) {
            return $this->campaignInstitutionRepository->allForCampaign($campaign->id)->first()?->institution_id;
        }

        return $donation->user !== null ? $this->institutionIdFor($donation->user) : null;
    }

    /**
     * A logged-in donor may only give to a campaign run by their own institution, or to a
     * platform-wide campaign (no `campaign_institutions` rows at all - never undonatable).
     * Guests are unrestricted, same as the public browse listing (see
     * project_donor_institution_scoping_fix memory): no institution to check against.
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

    /** Resolves a donor's own onboarded Institution.id from their tertiary_institution_id, same pattern as CampaignService::institutionIdFor(). */
    private function institutionIdFor(User $user): ?int
    {
        if ($user->tertiary_institution_id === null) {
            return null;
        }

        return $this->institutionRepository
            ->institutionIdsByTertiaryInstitutionIds([$user->tertiary_institution_id])[$user->tertiary_institution_id]
            ?? null;
    }

    private function sendGuestReceipt(Donation $donation, Campaign $campaign, DonationPayment $payment, string $reference, string $receiptUrl): void
    {
        try {
            $theme = app(ThemeResolver::class)->resolveForMail();

            Mail::to($donation->guest_email)->send(new PaymentReceiptMail(
                $donation->guest_name,
                $theme,
                $campaign->title,
                Money::format($payment->amount, $payment->currency),
                $reference,
                $receiptUrl,
                $payment->method !== null ? PaymentMethodEnum::from($payment->method)->label() : null,
                ($payment->paid_at ?? now())->toFormattedDateString(),
            ));
        } catch (\Throwable $th) {
            Log::warning('Guest donation receipt email failed.', [
                'donation_uuid' => $donation->uuid,
                'exception' => $th::class,
                'message' => $th->getMessage(),
            ]);
        }
    }

    /**
     * A recurring charge attempt has no one watching a screen for it, so the donor needs an
     * explicit heads-up that a cycle was missed. Only ever applies to registered donors.
     */
    private function notifyRecurringChargeFailed(Donation $donation, DonationPayment $payment): void
    {
        if ($donation->user === null) {
            return;
        }

        $notification = new GenericDatabaseNotification(
            module: ModuleEnums::fundraising->value,
            event: 'recurring_payment_failed',
            title: 'Recurring donation payment failed',
            message: 'We were unable to charge your saved payment method '.Money::format($payment->amount, $payment->currency).' for your recurring donation to "'.$donation->campaign->title.'". Please update your payment method to keep your donation active.',
            meta: ['donation_uuid' => $donation->uuid, 'campaign_uuid' => $donation->campaign->uuid],
            sendMail: true,
            mailSubject: 'Action needed: recurring donation payment failed',
        );

        $this->notificationDispatchService->notifyUsersByUuids([$donation->user->uuid], $notification);
    }

    /**
     * REC-04: celebration notification when a payment pushes the donor's lifetime NGN total
     * into a new, higher recognition tier. A no-op if still in the same tier, or out of the
     * NGN-only Recognition Wall's scope (guest, non-NGN payment; see RecognitionService).
     */
    private function notifyTierUpgradeIfAny(?User $user, string $previousTotal, string $newTotal): void
    {
        if ($user === null) {
            return;
        }

        $previousTier = $this->donorTierRepository->findForAmount($previousTotal);
        $newTier = $this->donorTierRepository->findForAmount($newTotal);

        if ($newTier === null || $previousTier?->id === $newTier->id) {
            return;
        }

        $notification = new GenericDatabaseNotification(
            module: ModuleEnums::fundraising->value,
            event: 'donor_tier_reached',
            title: 'New recognition tier reached',
            message: 'Congratulations! Your generosity has earned you the "'.$newTier->name.'" tier on our Recognition Wall.',
            meta: ['tier' => $newTier->name],
            sendMail: true,
            mailSubject: 'You\'ve reached '.$newTier->name.'!',
        );

        $this->notificationDispatchService->notifyUsersByUuids([$user->uuid], $notification);
    }
}
