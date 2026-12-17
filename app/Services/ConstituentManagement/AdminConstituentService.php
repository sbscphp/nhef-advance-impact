<?php

namespace App\Services\ConstituentManagement;

use App\Enums\AuditActionEnum;
use App\Enums\ConstituentStatusEnum;
use App\Enums\ConstituentTypeEnum;
use App\Enums\ModuleEnums;
use App\Enums\ProspectArchiveReasonEnum;
use App\Enums\UserTypeEnum;
use App\Exceptions\ApiException;
use App\Helpers\GeneralHelper;
use App\Jobs\SendConstituentInviteEmailJob;
use App\Models\Admin;
use App\Models\Country;
use App\Models\DonationPayment;
use App\Models\DonorTier;
use App\Models\Institution;
use App\Models\Pledge;
use App\Models\User;
use App\Notifications\GenericDatabaseNotification;
use App\Repositories\Contracts\Crm\ProspectRepositoryInterface;
use App\Repositories\Contracts\Department\DepartmentRepositoryInterface;
use App\Repositories\Contracts\Donation\DonationPaymentRepositoryInterface;
use App\Repositories\Contracts\Donation\DonationRepositoryInterface;
use App\Repositories\Contracts\DonorTier\DonorTierRepositoryInterface;
use App\Repositories\Contracts\Event\EventRegistrationRepositoryInterface;
use App\Repositories\Contracts\Institution\InstitutionRepositoryInterface;
use App\Repositories\Contracts\Pledge\PledgeRepositoryInterface;
use App\Repositories\Contracts\User\UserRepositoryInterface;
use App\Services\Notifications\NotificationDispatchService;
use App\Support\Money;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class AdminConstituentService
{
    public function __construct(
        private readonly UserRepositoryInterface $userRepository,
        private readonly DonationRepositoryInterface $donationRepository,
        private readonly DonationPaymentRepositoryInterface $paymentRepository,
        private readonly PledgeRepositoryInterface $pledgeRepository,
        private readonly DonorTierRepositoryInterface $donorTierRepository,
        private readonly EventRegistrationRepositoryInterface $eventRegistrationRepository,
        private readonly NotificationDispatchService $notificationDispatchService,
        private readonly InstitutionRepositoryInterface $institutionRepository,
        private readonly DepartmentRepositoryInterface $departmentRepository,
        private readonly ProspectRepositoryInterface $prospectRepository,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public function invite(array $payload, Admin $actor, Request $request): User
    {
        if ($this->userRepository->emailExists((string) $payload['email'])) {
            throw new ApiException('A constituent with this email already exists.', 422);
        }

        $tenant = Institution::current();
        if ($tenant !== null && $tenant->tertiary_institution_id === null) {
            throw new ApiException('Your institution is not linked to a tertiary institution yet.', 422);
        }

        $user = $this->userRepository->create([
            'tertiary_institution_id' => $tenant?->tertiary_institution_id,
            'constituent_type' => $payload['constituent_type'] ?? ConstituentTypeEnum::ALUMNI->value,
            // Empty for an Organisation account; its name is organisation_name below instead.
            'firstname' => $payload['first_name'] ?? null,
            'lastname' => $payload['last_name'] ?? null,
            'middlename' => $payload['middle_name'] ?? null,
            'gender' => $payload['gender'] ?? null,
            'date_of_birth' => $payload['date_of_birth'] ?? null,
            'country_of_residence_id' => Country::findIdByUuid($payload['country_of_residence_uuid'] ?? null),
            'employment_status' => $payload['employment_status'] ?? null,
            'sector_of_employment' => $payload['sector_of_employment'] ?? null,
            'area_of_interest' => $payload['area_of_interest'] ?? null,
            'email' => $payload['email'],
            'phone_number' => $payload['phone_number'] ?? null,
            'invite_message' => $payload['invite_message'] ?? null,
            'department_id' => $this->departmentIdFor($payload['department_uuid'] ?? null),
            'year_of_graduation' => $payload['year_of_graduation'] ?? null,
            'organisation_name' => $payload['organisation_name'] ?? null,
            'organisation_type' => $payload['organisation_type'] ?? null,
            'organisation_description' => $payload['organisation_description'] ?? null,
            'rc_number' => $payload['rc_number'] ?? null,
            'date_of_incorporation' => $payload['date_of_incorporation'] ?? null,
            'website' => $payload['website'] ?? null,
            'country_of_operation_id' => Country::findIdByUuid($payload['country_of_operation_uuid'] ?? null),
            'organisation_size' => $payload['organisation_size'] ?? null,
            'sector_of_operation' => $payload['sector_of_operation'] ?? null,
            'engagement_preference' => $payload['engagement_preference'] ?? null,
            'address' => $payload['address'] ?? null,
            // Random placeholder; the constituent sets a real password via the emailed invite link.
            'password' => bin2hex(random_bytes(16)),
            'email_verified_at' => now(),
            'status' => ConstituentStatusEnum::INVITE_SENT->value,
            'is_active' => true,
            'can_login' => true,
            'created_by' => $actor->uuid,
            'invited_at' => now(),
        ]);

        // TODO: switch back to ::dispatch() (queued) once a worker is confirmed running in QA;
        // dispatchSync runs it inline so invite emails go out immediately without one.
        // SendConstituentInviteEmailJob::dispatch($user->uuid);
        SendConstituentInviteEmailJob::dispatchSync($user->uuid);

        GeneralHelper::storeAuditLog(
            UserTypeEnum::ADMIN,
            AuditActionEnum::CONSTITUENT_INVITED,
            $request,
            $actor->uuid,
            ['user_uuid' => $user->uuid, 'name' => $user->displayName(), 'email' => $user->email],
            $actor->displayName().' invited a constituent: '.$user->displayName().'.',
            User::class,
            $user->uuid,
            ModuleEnums::constituent_management,
            201,
        );

        return $user->loadMissing(['tertiaryInstitution', 'department', 'countryOfResidence']);
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function paginateForAdmin(array $filters): LengthAwarePaginator
    {
        $perPage = max(1, min((int) ($filters['per_page'] ?? 15), 100));
        $paginator = $this->userRepository->paginateForAdmin($this->withTierBounds($filters), $perPage);
        $this->attachDonationStats($paginator->items());

        return $paginator;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{0: Collection<int, User>, 1: bool}
     */
    public function exportForAdmin(array $filters): array
    {
        [$rows, $truncated] = $this->userRepository->exportForAdmin($this->withTierBounds($filters));
        $this->attachDonationStats($rows);

        return [$rows, $truncated];
    }

    /**
     * Attaches `donations_count`/`total_donations` and `tier`/`tier_color` (resolved against
     * each donor's own institution's tier ladder), all in grouped queries rather than per row.
     *
     * @param  iterable<User>  $users
     */
    /**
     * Turns filters.donation_tier_uuid into the donation-total range that tier covers: from its
     * minimum up to the next active tier's minimum, the same bucketing the Donor Tier column uses.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function withTierBounds(array $filters): array
    {
        $tierUuid = $filters['filters']['donation_tier_uuid'] ?? null;
        if (! filled($tierUuid)) {
            return $filters;
        }

        $tier = $this->donorTierRepository->findByUuid((string) $tierUuid);
        if (! $tier instanceof DonorTier) {
            throw new ApiException('The selected donor tier does not exist.', 422);
        }

        $next = $this->donorTierRepository->activeOrderedByThreshold($tier->institution_id)
            ->first(fn (DonorTier $candidate) => (float) $candidate->minimum_amount > (float) $tier->minimum_amount);

        $filters['filters']['donation_total_range'] = $tier->is_active
            ? ['min' => (string) $tier->minimum_amount, 'max' => $next !== null ? (string) $next->minimum_amount : null]
            : null;
        $filters['filters']['donation_tier_inactive'] = ! $tier->is_active;

        return $filters;
    }

    private function attachDonationStats(iterable $users): void
    {
        $users = collect($users);
        $totals = $this->paymentRepository->totalsByUserIds($users->pluck('id')->all());

        $tertiaryIds = $users->pluck('tertiary_institution_id')->filter()->unique()->values()->all();
        $institutionIds = $this->institutionRepository->institutionIdsByTertiaryInstitutionIds($tertiaryIds);
        $tiersByInstitution = $this->donorTierRepository->activeOrderedByThresholdForInstitutions(array_values($institutionIds));
        $defaultTiers = null;

        foreach ($users as $user) {
            $total = $totals[$user->id]['total'] ?? '0';
            $user->setAttribute('donations_count', $totals[$user->id]['count'] ?? 0);
            $user->setAttribute('total_donations', $total);

            $institutionId = $user->tertiary_institution_id !== null ? ($institutionIds[$user->tertiary_institution_id] ?? null) : null;
            $tiers = $institutionId !== null ? ($tiersByInstitution[$institutionId] ?? null) : null;

            if (! $tiers instanceof Collection || $tiers->isEmpty()) {
                $defaultTiers ??= $this->donorTierRepository->activeOrderedByThreshold(null);
                $tiers = $defaultTiers;
            }

            $tier = $this->tierForAmount($tiers, $total);
            $user->setAttribute('tier', $tier?->name);
            $user->setAttribute('tier_color', $tier?->color);
        }
    }

    /**
     * The highest active tier whose minimum_amount the total meets - same rule as
     * {@see DonorTierRepositoryInterface::findForAmount()}, but bucketed in memory against an
     * already-resolved tier list instead of a query per row, since this runs once per paginated page.
     *
     * @param  Collection<int, DonorTier>  $tiersAscending
     */
    private function tierForAmount(Collection $tiersAscending, string $amount): ?DonorTier
    {
        $matched = null;
        foreach ($tiersAscending as $tier) {
            if (bccomp($amount, (string) $tier->minimum_amount, 2) >= 0) {
                $matched = $tier;
            }
        }

        return $matched;
    }

    /**
     * @param  list<string>  $constituentTypes
     * @return array{all: int, active: int, access_revoked: int}
     */
    public function overview(?CarbonInterface $start, ?CarbonInterface $end, array $constituentTypes = []): array
    {
        return $this->userRepository->countByStatus($start, $end, $constituentTypes);
    }

    public function findForAdmin(string $uuid): User
    {
        $user = $this->userRepository->findByUuid($uuid);

        if (! $user instanceof User) {
            throw new ApiException('Constituent not found.', 404);
        }

        return $user;
    }

    /**
     * Same as {@see self::findForAdmin()} but attaches the donor tier as a transient, non-column
     * attribute for ConstituentDetailResource to read; never call this on a User that will be
     * saved afterwards.
     */
    public function showForAdmin(string $uuid): User
    {
        $user = $this->findForAdmin($uuid);
        $user->loadMissing(['tertiaryInstitution', 'department', 'constituencyTypes', 'countryOfResidence', 'countryOfOperation']);
        $this->attachDonationStats([$user]);

        return $user;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function departmentIdFor(?string $uuid): ?int
    {
        return $uuid === null ? null : $this->departmentRepository->findByUuid($uuid)?->id;
    }

    public function update(string $uuid, array $payload, Admin $actor, Request $request): User
    {
        $user = $this->findForAdmin($uuid);

        $updates = [];
        if (array_key_exists('first_name', $payload)) {
            $updates['firstname'] = $payload['first_name'];
        }
        if (array_key_exists('last_name', $payload)) {
            $updates['lastname'] = $payload['last_name'];
        }
        if (array_key_exists('middle_name', $payload)) {
            $updates['middlename'] = $payload['middle_name'];
        }
        foreach (['email', 'phone_number', 'invite_message', 'status', 'constituent_type'] as $field) {
            if (array_key_exists($field, $payload)) {
                $updates[$field] = $payload[$field];
            }
        }

        // Organisation fields (see invite()'s create-time equivalents).
        foreach ([
            'organisation_name', 'organisation_type', 'organisation_description', 'rc_number',
            'date_of_incorporation', 'website', 'organisation_size', 'sector_of_operation',
            'engagement_preference', 'address',
        ] as $field) {
            if (array_key_exists($field, $payload)) {
                $updates[$field] = $payload[$field];
            }
        }

        if (array_key_exists('country_of_operation_uuid', $payload)) {
            $updates['country_of_operation_id'] = Country::findIdByUuid($payload['country_of_operation_uuid']);
        }

        foreach (['gender', 'date_of_birth', 'employment_status', 'sector_of_employment', 'area_of_interest'] as $field) {
            if (array_key_exists($field, $payload)) {
                $updates[$field] = $payload[$field];
            }
        }
        if (array_key_exists('country_of_residence_uuid', $payload)) {
            $updates['country_of_residence_id'] = Country::findIdByUuid($payload['country_of_residence_uuid']);
        }

        if (array_key_exists('department_uuid', $payload)) {
            $updates['department_id'] = $this->departmentIdFor($payload['department_uuid']);
        }
        if (array_key_exists('year_of_graduation', $payload)) {
            $updates['year_of_graduation'] = $payload['year_of_graduation'];
        }

        if (isset($updates['status'])) {
            $updates['is_active'] = $updates['status'] !== ConstituentStatusEnum::ACCESS_REVOKED->value;
            $updates['can_login'] = $updates['is_active'];
        }

        if ($updates !== []) {
            $user = $this->userRepository->update($user, $updates);
        }

        GeneralHelper::storeAuditLog(
            UserTypeEnum::ADMIN,
            AuditActionEnum::CONSTITUENT_UPDATED,
            $request,
            $actor->uuid,
            ['user_uuid' => $user->uuid, 'name' => $user->displayName()],
            $actor->displayName().' updated a constituent: '.$user->displayName().'.',
            User::class,
            $user->uuid,
            ModuleEnums::constituent_management,
            200,
        );

        return $user;
    }

    public function revokeAccess(string $uuid, Admin $actor, Request $request): User
    {
        $user = $this->findForAdmin($uuid);

        if ($user->status === ConstituentStatusEnum::ACCESS_REVOKED->value) {
            throw new ApiException('Constituent access is already revoked.', 422);
        }

        $user = $this->userRepository->update($user, [
            'status' => ConstituentStatusEnum::ACCESS_REVOKED->value,
            'is_active' => false,
            'can_login' => false,
        ]);

        GeneralHelper::storeAuditLog(
            UserTypeEnum::ADMIN,
            AuditActionEnum::CONSTITUENT_ACCESS_REVOKED,
            $request,
            $actor->uuid,
            ['user_uuid' => $user->uuid, 'name' => $user->displayName()],
            $actor->displayName().' revoked access for constituent: '.$user->displayName().'.',
            User::class,
            $user->uuid,
            ModuleEnums::constituent_management,
            200,
        );

        return $user;
    }

    /** Soft deletes; donation/pledge/event history keeps showing their name via each model's own withTrashed() relation. */
    public function deleteConstituent(string $uuid, Admin $actor, Request $request): void
    {
        $user = $this->findForAdmin($uuid);

        $userUuid = $user->uuid;
        $userName = $user->displayName();
        $user->tokens()->delete();
        $this->userRepository->update($user, ['is_active' => false, 'can_login' => false]);
        $this->userRepository->delete($user);
        $archivedProspects = $this->prospectRepository->archiveForUser($user->id, ProspectArchiveReasonEnum::CONSTITUENT_DELETED->value);

        GeneralHelper::storeAuditLog(
            UserTypeEnum::ADMIN,
            AuditActionEnum::CONSTITUENT_DELETED,
            $request,
            $actor->uuid,
            ['user_uuid' => $userUuid, 'name' => $userName, 'archived_prospects' => $archivedProspects],
            $actor->displayName().' deleted a constituent: '.$userName.'.',
            User::class,
            $userUuid,
            ModuleEnums::constituent_management,
            200,
        );
    }

    public function reactivateAccess(string $uuid, Admin $actor, Request $request): User
    {
        $user = $this->findForAdmin($uuid);

        if ($user->status !== ConstituentStatusEnum::ACCESS_REVOKED->value) {
            throw new ApiException('Only a constituent with revoked access can be reactivated.', 422);
        }

        $user = $this->userRepository->update($user, [
            'status' => ConstituentStatusEnum::ACTIVE->value,
            'is_active' => true,
            'can_login' => true,
        ]);

        GeneralHelper::storeAuditLog(
            UserTypeEnum::ADMIN,
            AuditActionEnum::CONSTITUENT_REACTIVATED,
            $request,
            $actor->uuid,
            ['user_uuid' => $user->uuid, 'name' => $user->displayName()],
            $actor->displayName().' reactivated access for constituent: '.$user->displayName().'.',
            User::class,
            $user->uuid,
            ModuleEnums::constituent_management,
            200,
        );

        return $user;
    }

    public function resendInvite(string $uuid, Admin $actor, Request $request): User
    {
        $user = $this->findForAdmin($uuid);

        if ($user->status !== ConstituentStatusEnum::INVITE_SENT->value) {
            throw new ApiException('Invite can only be resent while the constituent is pending onboarding.', 422);
        }

        $user = $this->userRepository->update($user, ['invited_at' => now()]);

        // TODO: switch back to ::dispatch() (queued) once a worker is confirmed running in QA;
        // dispatchSync runs it inline so invite emails go out immediately without one.
        // SendConstituentInviteEmailJob::dispatch($user->uuid);
        SendConstituentInviteEmailJob::dispatchSync($user->uuid);

        GeneralHelper::storeAuditLog(
            UserTypeEnum::ADMIN,
            AuditActionEnum::CONSTITUENT_INVITE_RESENT,
            $request,
            $actor->uuid,
            ['user_uuid' => $user->uuid, 'name' => $user->displayName()],
            $actor->displayName().' resent the onboarding invite for constituent: '.$user->displayName().'.',
            User::class,
            $user->uuid,
            ModuleEnums::constituent_management,
            200,
        );

        return $user;
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function paginateDonations(User $user, array $filters): LengthAwarePaginator
    {
        $perPage = max(1, min((int) ($filters['per_page'] ?? 15), 100));

        return $this->donationRepository->paginateForUser($user->id, $filters, $perPage);
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function paginatePayments(User $user, array $filters): LengthAwarePaginator
    {
        $perPage = max(1, min((int) ($filters['per_page'] ?? 15), 100));

        return $this->paymentRepository->paginateForUser($user->id, $filters, $perPage);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{0: Collection<int, DonationPayment>, 1: bool}
     */
    public function exportPayments(User $user, array $filters): array
    {
        return $this->paymentRepository->exportForUser($user->id, $filters);
    }

    public function findPaymentForAdmin(User $user, string $uuid): DonationPayment
    {
        $payment = $this->paymentRepository->findByUuidForUser($user->id, $uuid);

        if (! $payment instanceof DonationPayment) {
            throw new ApiException('Donation payment not found.', 404);
        }

        return $payment;
    }

    /**
     * @return array{target: string, target_formatted: string, received: string, received_formatted: string}
     */
    public function paymentsOverview(User $user, ?string $from, ?string $to): array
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
    public function paginatePledges(User $user, array $filters): LengthAwarePaginator
    {
        $perPage = max(1, min((int) ($filters['per_page'] ?? 15), 100));

        return $this->pledgeRepository->paginateForUser($user->id, $filters, $perPage);
    }

    /**
     * The "Events" tab on a constituent's detail screen: every event they've registered for.
     *
     * @param  array<string, mixed>  $filters
     */
    public function paginateEvents(User $user, array $filters): LengthAwarePaginator
    {
        $perPage = max(1, min((int) ($filters['per_page'] ?? 15), 100));

        return $this->eventRegistrationRepository->paginateForUser($user->id, $filters, $perPage);
    }

    /**
     * @return array{total: int, attended: int, upcoming: int}
     */
    public function eventsOverview(User $user): array
    {
        return $this->eventRegistrationRepository->overviewForUser($user->id);
    }

    public function findPledgeForAdmin(User $user, string $uuid): Pledge
    {
        $pledge = $this->pledgeRepository->findByUuidForUser($user->id, $uuid);

        if (! $pledge instanceof Pledge) {
            throw new ApiException('Pledge not found.', 404);
        }

        return $pledge;
    }

    /**
     * @return array{count: int, total_pledged: string, total_pledged_formatted: string, total_fulfilled: string, total_fulfilled_formatted: string}
     */
    public function pledgesOverview(User $user): array
    {
        $overview = $this->pledgeRepository->overviewForUser($user->id);

        return [
            'count' => $overview['count'],
            'total_pledged' => $overview['total_pledged'],
            'total_pledged_formatted' => Money::format($overview['total_pledged'], 'NGN'),
            'total_fulfilled' => $overview['total_fulfilled'],
            'total_fulfilled_formatted' => Money::format($overview['total_fulfilled'], 'NGN'),
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function sendPledgeReminder(Pledge $pledge, User $user, array $payload, Admin $actor, Request $request): void
    {
        $notification = new GenericDatabaseNotification(
            module: ModuleEnums::fundraising->value,
            event: 'pledge_reminder',
            title: $payload['title'],
            message: $payload['message'],
            meta: ['pledge_uuid' => $pledge->uuid],
            sendMail: true,
        );

        $this->notificationDispatchService->notifyUsersByUuids([$user->uuid], $notification);

        GeneralHelper::storeAuditLog(
            UserTypeEnum::ADMIN,
            AuditActionEnum::CONSTITUENT_PLEDGE_REMINDER_SENT,
            $request,
            $actor->uuid,
            ['pledge_uuid' => $pledge->uuid, 'user_uuid' => $user->uuid],
            $actor->displayName().' sent a pledge reminder to '.$user->displayName().'.',
            Pledge::class,
            $pledge->uuid,
            ModuleEnums::constituent_management,
            200,
        );
    }
}
