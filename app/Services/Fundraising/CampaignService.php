<?php

namespace App\Services\Fundraising;

use App\Enums\AdminScopeEnum;
use App\Enums\AuditActionEnum;
use App\Enums\CampaignStatusEnum;
use App\Enums\CampaignTypeEnum;
use App\Enums\ConstituentTypeEnum;
use App\Enums\ePermission;
use App\Enums\ModuleEnums;
use App\Enums\UserTypeEnum;
use App\Exceptions\ApiException;
use App\Helpers\FileUploadHelper;
use App\Helpers\GeneralHelper;
use App\Http\Requests\Concerns\ListingFilterRules;
use App\Models\Admin;
use App\Models\BankAccount;
use App\Models\Campaign;
use App\Models\CampaignInstitution;
use App\Models\CampaignProject;
use App\Models\Institution;
use App\Models\NationalGivingDayOpening;
use App\Models\User;
use App\Notifications\GenericDatabaseNotification;
use App\Repositories\Contracts\Admin\AdminRepositoryInterface;
use App\Repositories\Contracts\BankAccount\BankAccountRepositoryInterface;
use App\Repositories\Contracts\Campaign\CampaignRepositoryInterface;
use App\Repositories\Contracts\Campaign\NationalGivingDayOpeningRepositoryInterface;
use App\Repositories\Contracts\CampaignInstitution\CampaignInstitutionRepositoryInterface;
use App\Repositories\Contracts\CampaignInstitutionProjectGoal\CampaignInstitutionProjectGoalRepositoryInterface;
use App\Repositories\Contracts\CampaignProject\CampaignProjectRepositoryInterface;
use App\Repositories\Contracts\Donation\DonationPaymentRepositoryInterface;
use App\Repositories\Contracts\DonorTier\DonorTierRepositoryInterface;
use App\Repositories\Contracts\Institution\InstitutionRepositoryInterface;
use App\Repositories\Contracts\Pledge\PledgeRepositoryInterface;
use App\Services\Notifications\NotificationDispatchService;
use App\Support\HtmlSanitizer;
use App\Support\Money;
use App\Support\ViewerVisibility;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CampaignService
{
    public function __construct(
        private readonly CampaignRepositoryInterface $campaignRepository,
        private readonly AdminRepositoryInterface $adminRepository,
        private readonly BankAccountRepositoryInterface $bankAccountRepository,
        private readonly DonationPaymentRepositoryInterface $paymentRepository,
        private readonly PledgeRepositoryInterface $pledgeRepository,
        private readonly DonorTierRepositoryInterface $donorTierRepository,
        private readonly InstitutionRepositoryInterface $institutionRepository,
        private readonly CampaignInstitutionRepositoryInterface $campaignInstitutionRepository,
        private readonly CampaignInstitutionProjectGoalRepositoryInterface $campaignInstitutionProjectGoalRepository,
        private readonly CampaignProjectRepositoryInterface $campaignProjectRepository,
        private readonly NationalGivingDayOpeningRepositoryInterface $openingRepository,
        private readonly NotificationDispatchService $notificationDispatchService,
    ) {}

    /**
     * $viewer is the signed-in donor, or null for a guest. A guest sees every active campaign;
     * a signed-in donor only sees their own institution's campaigns plus platform-wide ones.
     *
     * @param  array<string, mixed>  $filters
     */
    public function paginate(array $filters, ?User $viewer): LengthAwarePaginator
    {
        $perPage = max(1, min((int) ($filters['per_page'] ?? 15), 100));
        $viewerInstitutionId = $viewer !== null ? $this->institutionIdFor($viewer) : null;

        $paginator = $this->campaignRepository->paginateActive($filters, $perPage, $viewer !== null, $viewerInstitutionId);
        $this->attachInstitutionNames($paginator->getCollection());

        return $paginator;
    }

    /**
     * Participating institutions (uuid/name) for the public campaign list and detail, one query per page.
     *
     * @param  iterable<Campaign>  $campaigns
     */
    public function attachInstitutionNames(iterable $campaigns): void
    {
        $campaigns = collect($campaigns);
        $names = $this->campaignInstitutionRepository->namesByCampaigns($campaigns->pluck('id')->all());

        foreach ($campaigns as $campaign) {
            $campaign->setAttribute('institutions', $names[$campaign->id] ?? []);
        }
    }

    /**
     * This donor's own Institution id, resolved from their tertiary_institution_id; null if they
     * have none or it isn't an onboarded institution (same pattern as
     * RecognitionService::institutionIdFor()).
     */
    private function institutionIdFor(User $user): ?int
    {
        if ($user->tertiary_institution_id === null) {
            return null;
        }

        return $this->institutionRepository
            ->institutionIdsByTertiaryInstitutionIds([$user->tertiary_institution_id])[$user->tertiary_institution_id] ?? null;
    }

    public function findActiveByUuid(string $uuid): Campaign
    {
        $campaign = $this->campaignRepository->findActiveByUuid($uuid);

        if (! $campaign instanceof Campaign) {
            throw new ApiException('Campaign not found.', 404);
        }

        return $campaign;
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function paginateForAdmin(array $filters): LengthAwarePaginator
    {
        $perPage = max(1, min((int) ($filters['per_page'] ?? 15), 100));

        return $this->campaignRepository->paginateAdmin($filters, $perPage);
    }

    /** Unscoped by status; the admin "View Campaign" screen must load a paused/draft/completed campaign too. */
    public function findForAdmin(string $uuid): Campaign
    {
        $campaign = $this->campaignRepository->findByUuid($uuid);

        if (! $campaign instanceof Campaign) {
            throw new ApiException('Campaign not found.', 404);
        }

        return $campaign;
    }

    /** Institution admins may only change campaigns created by an admin of their own institution. */
    private function findManageableForAdmin(string $uuid, Admin $actor): Campaign
    {
        $campaign = $this->findForAdmin($uuid);

        if (! $actor->isInstitutionAdmin()) {
            return $campaign;
        }

        $creator = $campaign->created_by === null ? null : $this->adminRepository->findByUuid((string) $campaign->created_by);

        if (! $creator instanceof Admin || $creator->institution_id !== $actor->institution_id) {
            throw new ApiException('You can only manage campaigns your institution created.', 403);
        }

        return $campaign;
    }

    private function hasStarted(Campaign $campaign): bool
    {
        return $campaign->status !== CampaignStatusEnum::DRAFT->value
            && ($campaign->starts_at === null || ! $campaign->starts_at->isFuture());
    }

    public function donorsCount(Campaign $campaign): int
    {
        return $this->campaignRepository->countDistinctDonors($campaign);
    }

    public function recentDonors(Campaign $campaign, int $perPage): LengthAwarePaginator
    {
        return $this->paymentRepository->paginateRecentDonorsForCampaign($campaign->id, $perPage);
    }

    public function daysRemaining(Campaign $campaign): ?int
    {
        if ($campaign->ends_at === null) {
            return null;
        }

        return max(0, (int) now()->startOfDay()->diffInDays($campaign->ends_at->copy()->startOfDay(), false));
    }

    /**
     * NHEF (no current tenant) sees the whole shared campaign: target is the sum of every
     * participating institution's own goal, raised is every institution's own payments/pledges
     * summed together. An Institution Admin sees only their own slice of both - `$campaign->raised_amount`
     * is the platform-wide total (every institution combined), which is the wrong number to show
     * on an institution's own campaign card; this recomputes it scoped to just their own
     * `campaign_institutions` row instead. `$campaign->campaignInstitutions` must be eager-loaded
     * by the caller. NGN only, since summing across currencies isn't meaningful.
     *
     * @return array{goal_amount: string, raised_amount: string, currency: string}
     */
    public function nationalGivingDayTotals(Campaign $campaign): array
    {
        $rows = $this->campaignInstitutionRepository->allForCampaign($campaign->id)
            ->filter(fn (CampaignInstitution $row) => $row->currency === 'NGN');

        $tenant = Institution::current();
        if ($tenant !== null) {
            $rows = $rows->filter(fn (CampaignInstitution $row) => $row->institution_id === $tenant->id);
        }

        $goalAmount = (string) $rows->sum('goal_amount');

        $raisedAmount = (string) $rows->sum(function (CampaignInstitution $row) use ($campaign) {
            return (float) $this->paymentRepository->sumSuccessfulForCampaignAndInstitution($campaign->id, $row->institution->tertiary_institution_id)
                + (float) $this->pledgeRepository->sumReceivedForCampaignAndInstitution($campaign->id, $row->institution->tertiary_institution_id);
        });

        return [
            'goal_amount' => $goalAmount,
            'raised_amount' => $raisedAmount,
            'currency' => 'NGN',
        ];
    }

    /**
     * Sums exactly the rows the admin campaign list itself shows (every status, current tenant),
     * so the Overview total always matches that list's own sum - a standard campaign's own
     * `raised_amount` column is already correctly institution-scoped, but an NGD campaign's isn't
     * (it's the whole shared campaign's total across every participating institution), so that
     * one goes through {@see self::nationalGivingDayTotals()} instead, same as the list does via
     * the controller's `applyNationalGivingDayTotals()`.
     */
    private function sumRaisedAmountForOwnCampaigns(?string $type): string
    {
        $campaigns = $this->campaignRepository->allForCurrentTenant($type);

        return (string) $campaigns->sum(function (Campaign $campaign) {
            return $campaign->type === CampaignTypeEnum::NATIONAL_GIVING_DAY->value
                ? (float) $this->nationalGivingDayTotals($campaign)['raised_amount']
                : (float) $campaign->raised_amount;
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function create(array $payload, Admin $actor, Request $request): Campaign
    {
        if (! $actor->checkPermissionTo(ePermission::CAMPAIGNS_CREATE_STANDARD->value)) {
            throw new ApiException('Standard campaigns can only be created by an institution. NHEF creates National Giving Day campaigns on an institution\'s behalf instead.', 403);
        }

        $assignedAdmin = $this->adminRepository->findByUuid((string) $payload['assigned_admin_id']);
        if (! $assignedAdmin instanceof Admin) {
            throw new ApiException('The selected officer does not exist.', 422);
        }

        $bankAccount = $this->bankAccountRepository->findByUuid((string) $payload['bank_account_id']);
        if (! $bankAccount instanceof BankAccount) {
            throw new ApiException('The selected bank account does not exist.', 422);
        }

        $tenant = $this->assertBelongsToOwnInstitution($assignedAdmin, $bankAccount);

        $coverUrl = FileUploadHelper::smartSingleFileUpload($payload['cover'] ?? null, 'campaigns/covers');

        $campaign = $this->campaignRepository->create([
            'title' => $payload['title'],
            'slug' => $this->uniqueSlug((string) $payload['title']),
            // Explicit, not left to the DB column default: create() returns the model as built in
            // memory, never refreshed from DB, so a DB-only default would leave `type` null on the
            // response to this very request (subsequent GETs would still show it correctly).
            'type' => CampaignTypeEnum::STANDARD->value,
            'description' => $payload['description'],
            'cover_image_url' => $coverUrl,
            'currency' => $payload['currency'],
            'goal_amount' => $payload['goal_amount'],
            'raised_amount' => 0,
            'allow_one_time' => true,
            'allow_recurring' => true,
            'allow_anonymous' => true,
            'status' => CampaignStatusEnum::ACTIVE->value,
            'cover_media_type' => $this->coverMediaType($payload['cover'] ?? null, $coverUrl),
            'starts_at' => $this->scheduleValue($payload['starts_at'], false),
            'ends_at' => $this->scheduleValue($payload['ends_at'] ?? null, true),
            'created_by' => $actor->uuid,
            'allocated_admin_id' => $assignedAdmin->id,
            'bank_account_id' => $bankAccount->id,
        ]);

        // A standard campaign has no institution_id of its own; this row is what makes it visible
        // to the creating institution afterward, via Campaign::constrainToTenant().
        $this->campaignInstitutionRepository->create($campaign, [
            'institution_id' => $tenant->id,
            'goal_amount' => $payload['goal_amount'],
            'currency' => $payload['currency'],
            'bank_account_id' => $bankAccount->id,
        ]);

        $campaign->setRelation('allocatedAdmin', $assignedAdmin);
        $campaign->setRelation('bankAccount', $bankAccount);

        GeneralHelper::storeAuditLog(
            UserTypeEnum::ADMIN,
            AuditActionEnum::CAMPAIGN_CREATED,
            $request,
            $actor->uuid,
            [
                'campaign_uuid' => $campaign->uuid,
                'title' => $campaign->title,
                'goal_amount' => $campaign->goal_amount,
                'currency' => $campaign->currency,
            ],
            $actor->displayName().' created a campaign: '.$campaign->title.'.',
            Campaign::class,
            $campaign->uuid,
            ModuleEnums::fundraising,
            200,
        );

        $this->notificationDispatchService->notifySuperAdmins(new GenericDatabaseNotification(
            module: ModuleEnums::fundraising->value,
            event: 'campaign_created',
            title: 'New campaign created',
            message: $tenant->name.' created a new campaign: "'.$campaign->title.'".',
            meta: ['campaign_uuid' => $campaign->uuid, 'institution_uuid' => $tenant->uuid],
        ));

        return $campaign;
    }

    /**
     * Announces the yearly National Giving Day opening: a shared date, no money, no institutions
     * yet. Super Admin only - a distinct, narrower action from creating a campaign under it.
     *
     * @param  array<string, mixed>  $payload
     */
    public function createOpening(array $payload, Admin $actor): NationalGivingDayOpening
    {
        if (! $actor->checkPermissionTo(ePermission::CAMPAIGNS_ANNOUNCE_NATIONAL_GIVING_DAY->value)) {
            throw new ApiException('You do not have permission to announce a National Giving Day opening.', 403);
        }

        $assignedAdmin = $this->adminRepository->findByUuid((string) $payload['assigned_admin_id']);
        if (! $assignedAdmin instanceof Admin) {
            throw new ApiException('The selected officer does not exist.', 422);
        }

        $coverUrl = FileUploadHelper::smartSingleFileUpload($payload['cover'] ?? null, 'campaigns/covers');

        $opening = $this->openingRepository->create([
            'title' => $payload['title'],
            'slug' => $this->uniqueOpeningSlug((string) $payload['title']),
            'description' => $payload['description'],
            'cover_image_url' => $coverUrl,
            'cover_media_type' => $this->coverMediaType($payload['cover'] ?? null, $coverUrl),
            // Explicit, not left to the DB column default: create() returns the model as built in
            // memory, never refreshed from DB, so a DB-only default would leave this null on the
            // response to this very request (same lesson as Campaign's own 'type' field above).
            'status' => 'active',
            'starts_at' => $this->scheduleValue($payload['starts_at'], false),
            'ends_at' => $this->scheduleValue($payload['ends_at'] ?? null, true),
            'allocated_admin_id' => $assignedAdmin->uuid,
            'created_by' => $actor->uuid,
        ]);

        $opening->setRelation('allocatedAdmin', $assignedAdmin);
        $opening->setRelation('creator', $actor);

        GeneralHelper::storeAuditLog(
            UserTypeEnum::ADMIN,
            AuditActionEnum::CAMPAIGN_CREATED,
            request(),
            $actor->uuid,
            ['opening_uuid' => $opening->uuid, 'title' => $opening->title],
            $actor->displayName().' announced a National Giving Day opening: '.$opening->title.'.',
            NationalGivingDayOpening::class,
            $opening->uuid,
            ModuleEnums::fundraising,
            200,
        );

        return $opening;
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function paginateOpeningsForAdmin(array $filters, int $perPage): LengthAwarePaginator
    {
        return $this->openingRepository->paginateAdmin($filters, $perPage);
    }

    private function findOpeningOrFail(string $uuid): NationalGivingDayOpening
    {
        $opening = $this->openingRepository->findByUuid($uuid);

        if (! $opening instanceof NationalGivingDayOpening) {
            throw new ApiException('The selected National Giving Day opening does not exist.', 422);
        }

        return $opening;
    }

    /**
     * Unscoped by status; the admin "View National Giving Day" screen must load any opening.
     * Unlike findOpeningOrFail() (a payload reference check, 422), a missing uuid here is a
     * genuine 404 - same split as Campaign's own findForAdmin() vs its inline existence checks.
     */
    public function findOpeningForAdmin(string $uuid): NationalGivingDayOpening
    {
        $opening = $this->openingRepository->findByUuid($uuid);

        if (! $opening instanceof NationalGivingDayOpening) {
            throw new ApiException('National Giving Day opening not found.', 404);
        }

        $opening->load(['campaigns.campaignInstitutions.institution', 'campaigns.projects']);

        return $opening;
    }

    public function openingDaysRemaining(NationalGivingDayOpening $opening): ?int
    {
        if ($opening->ends_at === null) {
            return null;
        }

        return max(0, (int) now()->startOfDay()->diffInDays($opening->ends_at->copy()->startOfDay(), false));
    }

    public function openingDonorsCount(NationalGivingDayOpening $opening): int
    {
        return $this->campaignRepository->countDistinctDonorsForCampaigns($opening->campaigns->pluck('id')->all());
    }

    /**
     * The Opening-level equivalent of nationalGivingDayTotals()/detailOverview(), aggregated
     * across every Campaign created under it. No `goal_amount`: an opening has no one generic
     * target, each institution sets its own independently. Caller must eager-load
     * `$opening->campaigns.campaignInstitutions.institution` and `$opening->campaigns.projects`.
     *
     * @return array{raised_amount: string, currency: string, donations_count: int, pledges_count: int, pledges_total: string, campaigns_count: int, institutions_count: int}
     */
    public function openingDetailOverview(NationalGivingDayOpening $opening): array
    {
        $campaigns = $opening->campaigns;
        $campaignIds = $campaigns->pluck('id')->all();

        $raisedAmount = 0.0;
        $institutionsCount = 0;

        foreach ($campaigns as $campaign) {
            $raisedAmount += (float) $this->nationalGivingDayTotals($campaign)['raised_amount'];
            $institutionsCount += $campaign->campaignInstitutions->count();
        }

        $payments = $this->paymentRepository->statsByCampaigns($campaignIds);
        $pledges = $this->pledgeRepository->totalsByCampaigns($campaignIds);

        return [
            'raised_amount' => (string) $raisedAmount,
            'currency' => 'NGN',
            'donations_count' => array_sum(array_column($payments, 'donations')),
            'pledges_count' => array_sum(array_column($pledges, 'count')),
            'pledges_total' => (string) array_sum(array_map('floatval', array_column($pledges, 'total'))),
            'campaigns_count' => count($campaignIds),
            'institutions_count' => $institutionsCount,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function listOpeningInstitutions(string $uuid, array $filters): LengthAwarePaginator
    {
        $opening = $this->findOpeningForAdmin($uuid);
        $perPage = max(1, min((int) ($filters['per_page'] ?? 15), 100));

        $paginator = $this->campaignInstitutionRepository->paginateForOpening($opening->id, $filters, $perPage);
        $this->attachInstitutionRowStats($paginator->items());

        return $paginator;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Collection<int, CampaignInstitution>
     */
    public function exportOpeningInstitutions(string $uuid, array $filters): Collection
    {
        $opening = $this->findOpeningForAdmin($uuid);
        $rows = $this->campaignInstitutionRepository->exportForOpening($opening->id, $filters);
        $this->attachInstitutionRowStats($rows);

        return $rows;
    }

    private function uniqueOpeningSlug(string $title): string
    {
        $base = Str::slug($title);
        $slug = $base;
        $suffix = 2;

        while ($this->openingRepository->slugExists($slug)) {
            $slug = $base.'-'.$suffix;
            $suffix++;
        }

        return $slug;
    }

    /**
     * Unlike a standard campaign, there's no top-level goal/currency/bank account; each
     * institution carries its own. starts_at/ends_at are inherited from the opening, not picked
     * independently - a National Giving Day campaign always runs on the shared, announced day.
     *
     * @param  array<string, mixed>  $payload
     */
    public function createNationalGivingDay(array $payload, Admin $actor, Request $request): Campaign
    {
        if (! $actor->checkPermissionTo(ePermission::CAMPAIGNS_CREATE_NATIONAL_GIVING_DAY->value)) {
            throw new ApiException('You do not have permission to create a National Giving Day campaign.', 403);
        }

        $opening = $this->findOpeningOrFail((string) $payload['opening_uuid']);

        $assignedAdmin = $this->adminRepository->findByUuid((string) $payload['assigned_admin_id']);
        if (! $assignedAdmin instanceof Admin) {
            throw new ApiException('The selected officer does not exist.', 422);
        }

        if (AdminScopeEnum::current() === AdminScopeEnum::INSTITUTION) {
            $this->assertOwnInstitutionOnly((array) $payload['institutions'], $assignedAdmin);
        }

        $coverUrl = FileUploadHelper::smartSingleFileUpload($payload['cover'] ?? null, 'campaigns/covers');

        $campaign = $this->campaignRepository->create([
            'title' => $payload['title'],
            'slug' => $this->uniqueSlug((string) $payload['title']),
            'description' => $payload['description'],
            'cover_image_url' => $coverUrl,
            'type' => CampaignTypeEnum::NATIONAL_GIVING_DAY->value,
            'national_giving_day_opening_id' => $opening->id,
            'currency' => null,
            'goal_amount' => null,
            'raised_amount' => 0,
            'allow_one_time' => true,
            // NGD runs for a fixed window, not an ongoing fund, so recurring donations are
            // never offered here; DonationService/PledgeService gate on this flag.
            'allow_recurring' => false,
            'allow_anonymous' => true,
            'status' => CampaignStatusEnum::ACTIVE->value,
            'cover_media_type' => $this->coverMediaType($payload['cover'] ?? null, $coverUrl),
            // Inherited from the opening, not picked independently - see this method's docblock.
            'starts_at' => $opening->starts_at,
            'ends_at' => $opening->ends_at,
            'timer_lead_hours' => $payload['timer_lead_hours'] ?? null,
            'created_by' => $actor->uuid,
            'allocated_admin_id' => $assignedAdmin->id,
            'bank_account_id' => null,
        ]);

        // Projects must exist before institution rows are resolved below, since each
        // institution's project_goals reference a project by name, not uuid (it may be new).
        $this->syncProjects($campaign, (array) ($payload['projects'] ?? []));

        $institutionRows = $this->resolveInstitutionRows($campaign, (array) $payload['institutions']);
        $this->createInstitutionRows($campaign, $institutionRows);

        $campaign->setRelation('allocatedAdmin', $assignedAdmin);
        $campaign->setRelation('nationalGivingDayOpening', $opening);
        $campaign->load('campaignInstitutions.institution', 'campaignInstitutions.bankAccount.bank', 'campaignInstitutions.projectGoals.campaignProject', 'projects');

        GeneralHelper::storeAuditLog(
            UserTypeEnum::ADMIN,
            AuditActionEnum::CAMPAIGN_CREATED,
            $request,
            $actor->uuid,
            [
                'campaign_uuid' => $campaign->uuid,
                'title' => $campaign->title,
                'type' => $campaign->type,
                'institution_count' => count($institutionRows),
                'project_count' => $campaign->projects->count(),
            ],
            $actor->displayName().' created a National Giving Day campaign: '.$campaign->title.'.',
            Campaign::class,
            $campaign->uuid,
            ModuleEnums::fundraising,
            200,
        );

        if (AdminScopeEnum::current() === AdminScopeEnum::INSTITUTION) {
            // An institution creating its own scoped NGD campaign - NHEF should know, same as a
            // standard campaign.
            $this->notificationDispatchService->notifySuperAdmins(new GenericDatabaseNotification(
                module: ModuleEnums::fundraising->value,
                event: 'campaign_created',
                title: 'New National Giving Day campaign created',
                message: Institution::current()?->name.' created a new National Giving Day campaign: "'.$campaign->title.'".',
                meta: ['campaign_uuid' => $campaign->uuid],
            ));
        } else {
            // ADVANCEIMPACT creating one on behalf of several institutions - each one should know they're
            // now part of it.
            $institutionAdminUuids = $this->adminRepository->uuidsForInstitutions(array_column($institutionRows, 'institution_id'));
            $this->notificationDispatchService->notifyAdminsByUuids($institutionAdminUuids, new GenericDatabaseNotification(
                module: ModuleEnums::fundraising->value,
                event: 'campaign_created',
                title: 'Your institution joined a National Giving Day campaign',
                message: 'Your institution has been added to the National Giving Day campaign "'.$campaign->title.'".',
                meta: ['campaign_uuid' => $campaign->uuid],
            ));
        }

        return $campaign;
    }

    /**
     * Backstop for an institution admin creating their own National Giving Day campaign: the
     * campaign must target exactly their own institution, never another one, and the assigned
     * officer must belong to that same institution.
     *
     * @param  list<array<string, mixed>>  $institutions
     */
    private function assertOwnInstitutionOnly(array $institutions, Admin $assignedAdmin): void
    {
        if (count($institutions) !== 1) {
            throw new ApiException('An institution can only create a National Giving Day campaign scoped to its own institution.', 403);
        }

        $tenant = $this->assertBelongsToOwnInstitution($assignedAdmin, null);

        if ((string) ($institutions[0]['institution_id'] ?? '') !== $tenant->uuid) {
            throw new ApiException('An institution can only create a National Giving Day campaign scoped to its own institution.', 403);
        }

        $bankAccount = $this->bankAccountRepository->findByUuid((string) ($institutions[0]['bank_account_id'] ?? ''));
        $this->assertBankAccountBelongsToInstitution($bankAccount, $tenant);
    }

    /**
     * Backstop for an institution admin creating their own campaign (standard or National Giving
     * Day): the assigned officer, and optionally a bank account, must belong to their own
     * institution, never NHEF's or another institution's.
     */
    private function assertBelongsToOwnInstitution(Admin $assignedAdmin, ?BankAccount $bankAccount): Institution
    {
        $tenant = Institution::current();
        if ($tenant === null) {
            throw new ApiException('Your institution could not be determined.', 403);
        }

        if ($assignedAdmin->institution_id !== $tenant->id) {
            throw new ApiException('The assigned officer must belong to your own institution.', 422);
        }

        if ($bankAccount !== null) {
            $this->assertBankAccountBelongsToInstitution($bankAccount, $tenant);
        }

        return $tenant;
    }

    private function assertBankAccountBelongsToInstitution(?BankAccount $bankAccount, Institution $tenant): void
    {
        $owner = $bankAccount === null ? null : $this->adminRepository->findByUuid((string) $bankAccount->created_by);
        if ($owner === null || $owner->institution_id !== $tenant->id) {
            throw new ApiException('The selected bank account must belong to your own institution.', 422);
        }
    }

    /**
     * `$campaign`'s projects must already exist (see createNationalGivingDay()'s ordering) -
     * each institution's project_goals reference one by name, resolved/created here.
     *
     * @param  list<array<string, mixed>>  $institutions
     * @return list<array<string, mixed>>  Each row also carries a 'project_goals' key - a
     *                                      list<array{campaign_project_id:int, goal_amount:string}>
     *                                      - pulled off by the caller before persisting the row
     *                                      itself (see createInstitutionRows()).
     */
    private function resolveInstitutionRows(Campaign $campaign, array $institutions): array
    {
        $rows = [];

        foreach ($institutions as $entry) {
            $institution = $this->institutionRepository->findByUuid((string) $entry['institution_id']);
            if (! $institution instanceof Institution) {
                throw new ApiException('One of the selected institutions does not exist.', 422);
            }

            $bankAccount = $this->bankAccountRepository->findByUuid((string) $entry['bank_account_id']);
            if (! $bankAccount instanceof BankAccount) {
                throw new ApiException('One of the selected bank accounts does not exist.', 422);
            }

            $resolved = $this->resolveProjectGoals($campaign, (array) ($entry['project_goals'] ?? []));

            $rows[] = [
                'institution_id' => $institution->id,
                'goal_amount' => $resolved['total'],
                'currency' => $entry['currency'],
                'bank_account_id' => $bankAccount->id,
                'project_goals' => $resolved['rows'],
            ];
        }

        return $rows;
    }

    /**
     * Each project_goals entry names its project (not uuid, since it may be brand new this
     * request); matched case-insensitively, creating one on the fly if no match exists. The
     * institution's own goal_amount is the sum of these, never a separately client-sent number.
     *
     * @param  list<array<string, mixed>>  $projectGoals
     * @return array{rows: list<array{campaign_project_id: int, goal_amount: string}>, total: string}
     */
    private function resolveProjectGoals(Campaign $campaign, array $projectGoals): array
    {
        $existingProjects = $this->campaignProjectRepository->allForCampaign($campaign->id)
            ->keyBy(fn (CampaignProject $project): string => strtolower(trim($project->name)));

        $rows = [];
        $total = 0.0;

        foreach ($projectGoals as $entry) {
            $name = trim((string) $entry['project_name']);
            $key = strtolower($name);

            $project = $existingProjects->get($key);
            if (! $project instanceof CampaignProject) {
                $project = $this->campaignProjectRepository->create($campaign, [
                    'name' => $name,
                    'description' => null,
                    'sort_order' => $existingProjects->count(),
                ]);
                $existingProjects->put($key, $project);
            }

            $amount = (float) $entry['goal_amount'];
            $rows[] = ['campaign_project_id' => $project->id, 'goal_amount' => (string) $amount];
            $total += $amount;
        }

        return ['rows' => $rows, 'total' => (string) $total];
    }

    /**
     * @param  list<array<string, mixed>>  $rows  As returned by resolveInstitutionRows().
     */
    private function createInstitutionRows(Campaign $campaign, array $rows): void
    {
        foreach ($rows as $row) {
            $projectGoals = $row['project_goals'];
            unset($row['project_goals']);

            $campaignInstitution = $this->campaignInstitutionRepository->create($campaign, $row);
            $this->campaignInstitutionProjectGoalRepository->replaceForCampaignInstitution($campaignInstitution, $projectGoals);
        }
    }

    /**
     * Backs "Edit Campaign"; only sends fields that changed. Slug is left untouched even if the
     * title changes, since the campaign's public/shared link must keep working.
     *
     * @param  array<string, mixed>  $payload
     */
    public function update(string $uuid, array $payload, Admin $actor, Request $request): Campaign
    {
        $campaign = $this->findManageableForAdmin($uuid, $actor);

        if ($this->hasStarted($campaign)) {
            throw new ApiException('This campaign has started and can no longer be edited.', 422);
        }

        $updates = [];
        foreach (['title', 'description', 'goal_amount', 'currency', 'timer_lead_hours'] as $field) {
            if (array_key_exists($field, $payload)) {
                $updates[$field] = $payload[$field];
            }
        }

        if (array_key_exists('starts_at', $payload)) {
            $updates['starts_at'] = $this->scheduleValue($payload['starts_at'], false);
        }

        if (array_key_exists('ends_at', $payload)) {
            $updates['ends_at'] = $this->scheduleValue($payload['ends_at'], true);
        }

        if (array_key_exists('timer_lead_hours', $payload) || array_key_exists('projects', $payload)) {
            $this->assertNationalGivingDay($campaign, 'The countdown lead time and projects can only be set on a National Giving Day campaign.');
        }

        if (array_key_exists('assigned_admin_id', $payload)) {
            $assignedAdmin = $this->adminRepository->findByUuid((string) $payload['assigned_admin_id']);
            if (! $assignedAdmin instanceof Admin) {
                throw new ApiException('The selected officer does not exist.', 422);
            }
            $updates['allocated_admin_id'] = $assignedAdmin->id;
        }

        if (array_key_exists('bank_account_id', $payload)) {
            $bankAccount = $this->bankAccountRepository->findByUuid((string) $payload['bank_account_id']);
            if (! $bankAccount instanceof BankAccount) {
                throw new ApiException('The selected bank account does not exist.', 422);
            }
            $updates['bank_account_id'] = $bankAccount->id;
        }

        if (! empty($payload['cover'])) {
            $updates['cover_image_url'] = FileUploadHelper::smartSingleFileUpload($payload['cover'], 'campaigns/covers');
            $updates['cover_media_type'] = $this->coverMediaType($payload['cover'], $updates['cover_image_url']);
        }

        $projectsChanged = array_key_exists('projects', $payload);

        if ($updates === [] && ! $projectsChanged) {
            return $campaign;
        }

        DB::transaction(function () use ($campaign, $updates, $payload, $projectsChanged): void {
            if ($updates !== []) {
                $this->campaignRepository->update($campaign, $updates);
            }

            if ($projectsChanged) {
                $this->syncProjects($campaign, (array) $payload['projects']);
                $this->recalculateInstitutionGoals($campaign);
            }
        });

        $campaign = $this->campaignRepository->findByUuid($campaign->uuid) ?? $campaign;

        GeneralHelper::storeAuditLog(
            UserTypeEnum::ADMIN,
            AuditActionEnum::CAMPAIGN_UPDATED,
            $request,
            $actor->uuid,
            ['campaign_uuid' => $campaign->uuid, 'fields' => array_merge(array_keys($updates), $projectsChanged ? ['projects'] : [])],
            $actor->displayName().' updated a campaign: '.$campaign->title.'.',
            Campaign::class,
            $campaign->uuid,
            ModuleEnums::fundraising,
            200,
        );

        return $campaign;
    }

    public function pause(string $uuid, Admin $actor, Request $request): Campaign
    {
        $campaign = $this->findManageableForAdmin($uuid, $actor);

        if ($campaign->status !== CampaignStatusEnum::ACTIVE->value) {
            throw new ApiException('Only an active campaign can be paused.', 422);
        }

        $campaign = $this->campaignRepository->update($campaign, ['status' => CampaignStatusEnum::PAUSED->value]);

        GeneralHelper::storeAuditLog(
            UserTypeEnum::ADMIN,
            AuditActionEnum::CAMPAIGN_PAUSED,
            $request,
            $actor->uuid,
            ['campaign_uuid' => $campaign->uuid, 'title' => $campaign->title],
            $actor->displayName().' paused a campaign: '.$campaign->title.'.',
            Campaign::class,
            $campaign->uuid,
            ModuleEnums::fundraising,
            200,
        );

        return $campaign;
    }

    public function resume(string $uuid, Admin $actor, Request $request): Campaign
    {
        $campaign = $this->findManageableForAdmin($uuid, $actor);

        if ($campaign->status !== CampaignStatusEnum::PAUSED->value) {
            throw new ApiException('Only a paused campaign can be resumed.', 422);
        }

        $campaign = $this->campaignRepository->update($campaign, ['status' => CampaignStatusEnum::ACTIVE->value]);

        GeneralHelper::storeAuditLog(
            UserTypeEnum::ADMIN,
            AuditActionEnum::CAMPAIGN_RESUMED,
            $request,
            $actor->uuid,
            ['campaign_uuid' => $campaign->uuid, 'title' => $campaign->title],
            $actor->displayName().' resumed a campaign: '.$campaign->title.'.',
            Campaign::class,
            $campaign->uuid,
            ModuleEnums::fundraising,
            200,
        );

        return $campaign;
    }

    /**
     * `raised_amount` is computed live from donors linked to the same tertiary institution.
     *
     * @param  array<string, mixed>  $filters
     */
    public function listInstitutions(string $uuid, array $filters): LengthAwarePaginator
    {
        $campaign = $this->findForAdmin($uuid);
        $perPage = max(1, min((int) ($filters['per_page'] ?? 15), 100));

        $paginator = $this->campaignInstitutionRepository->paginateForCampaign($campaign->id, $filters, $perPage);
        $this->attachInstitutionRowStats($paginator->items(), $campaign);

        return $paginator;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Collection<int, CampaignInstitution>
     */
    public function exportInstitutions(string $uuid, array $filters): Collection
    {
        $campaign = $this->findForAdmin($uuid);
        $rows = $this->campaignInstitutionRepository->exportForCampaign($campaign->id, $filters);
        $this->attachInstitutionRowStats($rows, $campaign);

        return $rows;
    }

    /**
     * Sets `raised_amount`/`pledges_count`/`pledges_total` on each Institutions-tab row. Pass
     * `$campaign` when every row belongs to the same one; omit it for an Opening-level listing
     * spanning several campaigns, where each row's own eager-loaded `campaign` is used instead.
     *
     * @param  iterable<CampaignInstitution>  $rows
     */
    private function attachInstitutionRowStats(iterable $rows, ?Campaign $campaign = null): void
    {
        foreach ($rows as $row) {
            /** @var CampaignInstitution $row */
            $rowCampaignId = $campaign?->id ?? $row->campaign_id;
            $tertiaryId = $row->institution->tertiary_institution_id;

            if ($campaign instanceof Campaign) {
                $row->setRelation('campaign', $campaign);
            }

            $raised = (float) $this->paymentRepository->sumSuccessfulForCampaignAndInstitution($rowCampaignId, $tertiaryId)
                + (float) $this->pledgeRepository->sumReceivedForCampaignAndInstitution($rowCampaignId, $tertiaryId);
            $row->setAttribute('raised_amount', (string) $raised);

            $pledges = $this->pledgeRepository->totalsForCampaignAndInstitution($rowCampaignId, $tertiaryId);
            $row->setAttribute('pledges_count', $pledges['count']);
            $row->setAttribute('pledges_total', $pledges['total']);
        }
    }

    /**
     * Adds the list columns (donations, donors, institutions) in three grouped queries for the page.
     *
     * @param  iterable<Campaign>  $campaigns
     */
    public function attachListStats(iterable $campaigns): void
    {
        $campaigns = collect($campaigns);
        $ids = $campaigns->pluck('id')->all();

        $payments = $this->paymentRepository->statsByCampaigns($ids);
        $institutions = $this->campaignInstitutionRepository->countByCampaigns($ids);
        $institutionNames = $this->campaignInstitutionRepository->namesByCampaigns($ids);
        $pledges = $this->pledgeRepository->totalsByCampaigns($ids);

        foreach ($campaigns as $campaign) {
            $campaign->setAttribute('donations_count', $payments[$campaign->id]['donations'] ?? 0);
            $campaign->setAttribute('donors_count', $payments[$campaign->id]['donors'] ?? 0);
            $campaign->setAttribute('institutions_count', $institutions[$campaign->id] ?? 0);
            $campaign->setAttribute('institutions', $institutionNames[$campaign->id] ?? []);
            $campaign->setAttribute('pledges_count', $pledges[$campaign->id]['count'] ?? 0);
        }
    }

    /**
     * Backs the "View Campaign" Overview cards: donation and pledge counts and values.
     *
     * @return array{donations_count: int, amount_generated: string, pledges_count: int, pledges_total: string}
     */
    public function detailOverview(Campaign $campaign): array
    {
        $payments = $this->paymentRepository->statsByCampaigns([$campaign->id]);
        $pledges = $this->pledgeRepository->totalsByCampaigns([$campaign->id]);

        return [
            'donations_count' => $payments[$campaign->id]['donations'] ?? 0,
            'amount_generated' => (string) $campaign->raised_amount,
            'pledges_count' => $pledges[$campaign->id]['count'] ?? 0,
            'pledges_total' => $pledges[$campaign->id]['total'] ?? '0',
        ];
    }

    /**
     * This institution's other standard campaigns, newest first, for the "Previous Campaigns"
     * panel. Empty for a National Giving Day campaign or one with no owning institution at all.
     *
     * @return list<array{uuid: string, title: string, goal_amount: string, raised_amount: string, currency: string}>
     */
    public function previousCampaigns(Campaign $campaign, int $limit = 5): array
    {
        if ($campaign->type !== CampaignTypeEnum::STANDARD->value) {
            return [];
        }

        $institutionId = $campaign->campaignInstitutions()->value('institution_id');
        if ($institutionId === null) {
            return [];
        }

        return $this->campaignRepository->previousForInstitution($institutionId, $campaign->id, $limit)
            ->map(fn (Campaign $previous): array => [
                'uuid' => $previous->uuid,
                'title' => $previous->title,
                'goal_amount' => (string) $previous->goal_amount,
                'goal_amount_formatted' => Money::format($previous->goal_amount, $previous->currency),
                'raised_amount' => (string) $previous->raised_amount,
                'raised_amount_formatted' => Money::format($previous->raised_amount, $previous->currency),
                'currency' => $previous->currency,
            ])
            ->all();
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function addInstitution(string $uuid, array $payload, Admin $actor, Request $request): CampaignInstitution
    {
        if (AdminScopeEnum::current() === AdminScopeEnum::INSTITUTION) {
            throw new ApiException('Only NHEF can add another institution to a campaign.', 403);
        }

        $campaign = $this->findForAdmin($uuid);
        $this->assertNationalGivingDay($campaign);

        $rows = $this->resolveInstitutionRows($campaign, [$payload]);
        $projectGoals = $rows[0]['project_goals'];
        unset($rows[0]['project_goals']);

        $campaignInstitution = $this->campaignInstitutionRepository->create($campaign, $rows[0]);
        $this->campaignInstitutionProjectGoalRepository->replaceForCampaignInstitution($campaignInstitution, $projectGoals);
        $campaignInstitution->load('institution', 'bankAccount.bank', 'projectGoals.campaignProject');
        $campaignInstitution->setRelation('campaign', $campaign);

        GeneralHelper::storeAuditLog(
            UserTypeEnum::ADMIN,
            AuditActionEnum::CAMPAIGN_INSTITUTION_ADDED,
            $request,
            $actor->uuid,
            ['campaign_uuid' => $campaign->uuid, 'institution' => $campaignInstitution->institution->name],
            $actor->displayName().' added '.$campaignInstitution->institution->name.' to campaign: '.$campaign->title.'.',
            Campaign::class,
            $campaign->uuid,
            ModuleEnums::fundraising,
            200,
        );

        return $campaignInstitution;
    }

    /**
     * Matches rows by `institution_id` (unique per campaign): updates matches, creates new
     * ones, deletes rows no longer present.
     *
     * @param  list<array<string, mixed>>  $institutions
     * @return Collection<int, CampaignInstitution>
     */
    public function syncInstitutions(string $uuid, array $institutions, Admin $actor, Request $request): Collection
    {
        if (AdminScopeEnum::current() === AdminScopeEnum::INSTITUTION) {
            throw new ApiException('Only NHEF can manage the institutions on a campaign.', 403);
        }

        $campaign = $this->findForAdmin($uuid);
        $this->assertNationalGivingDay($campaign);

        $rows = $this->resolveInstitutionRows($campaign, $institutions);

        $campaignInstitutions = DB::transaction(function () use ($campaign, $rows) {
            $existing = $this->campaignInstitutionRepository->allForCampaign($campaign->id)->keyBy('institution_id');
            $submittedInstitutionIds = array_column($rows, 'institution_id');

            foreach ($rows as $row) {
                $projectGoals = $row['project_goals'];
                unset($row['project_goals']);

                $current = $existing->get($row['institution_id']);

                if ($current instanceof CampaignInstitution) {
                    $campaignInstitution = $this->campaignInstitutionRepository->update($current, $row);
                } else {
                    $campaignInstitution = $this->campaignInstitutionRepository->create($campaign, $row);
                }

                $this->campaignInstitutionProjectGoalRepository->replaceForCampaignInstitution($campaignInstitution, $projectGoals);
            }

            foreach ($existing as $institutionId => $campaignInstitution) {
                if (! in_array($institutionId, $submittedInstitutionIds, true)) {
                    $this->campaignInstitutionRepository->delete($campaignInstitution);
                }
            }

            return $this->campaignInstitutionRepository->allForCampaign($campaign->id);
        });

        $campaignInstitutions->load('institution', 'bankAccount.bank', 'projectGoals.campaignProject');
        $campaignInstitutions->each(fn (CampaignInstitution $row) => $row->setRelation('campaign', $campaign));

        GeneralHelper::storeAuditLog(
            UserTypeEnum::ADMIN,
            AuditActionEnum::CAMPAIGN_INSTITUTION_UPDATED,
            $request,
            $actor->uuid,
            ['campaign_uuid' => $campaign->uuid, 'institution_count' => $campaignInstitutions->count()],
            $actor->displayName().' updated the institutions on campaign: '.$campaign->title.'.',
            Campaign::class,
            $campaign->uuid,
            ModuleEnums::fundraising,
            200,
        );

        return $campaignInstitutions;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function updateInstitution(string $uuid, string $institutionUuid, array $payload, Admin $actor, Request $request): CampaignInstitution
    {
        if (AdminScopeEnum::current() === AdminScopeEnum::INSTITUTION) {
            throw new ApiException('Only NHEF can manage the institutions on a campaign.', 403);
        }

        $campaign = $this->findForAdmin($uuid);
        $this->assertNationalGivingDay($campaign);

        $campaignInstitution = $this->campaignInstitutionRepository->findForCampaign($campaign->id, $institutionUuid);
        if (! $campaignInstitution instanceof CampaignInstitution) {
            throw new ApiException('Campaign institution not found.', 404);
        }

        $updates = [];
        foreach (['currency'] as $field) {
            if (array_key_exists($field, $payload)) {
                $updates[$field] = $payload[$field];
            }
        }

        if (array_key_exists('bank_account_id', $payload)) {
            $bankAccount = $this->bankAccountRepository->findByUuid((string) $payload['bank_account_id']);
            if (! $bankAccount instanceof BankAccount) {
                throw new ApiException('The selected bank account does not exist.', 422);
            }
            $updates['bank_account_id'] = $bankAccount->id;
        }

        $projectGoalsChanged = array_key_exists('project_goals', $payload);
        if ($projectGoalsChanged) {
            $resolved = $this->resolveProjectGoals($campaign, (array) $payload['project_goals']);
            $updates['goal_amount'] = $resolved['total'];
        }

        if ($updates !== []) {
            $campaignInstitution = $this->campaignInstitutionRepository->update($campaignInstitution, $updates);
        }

        if ($projectGoalsChanged) {
            $this->campaignInstitutionProjectGoalRepository->replaceForCampaignInstitution($campaignInstitution, $resolved['rows']);
        }

        $campaignInstitution->load('institution', 'bankAccount.bank', 'projectGoals.campaignProject');
        $campaignInstitution->setRelation('campaign', $campaign);

        GeneralHelper::storeAuditLog(
            UserTypeEnum::ADMIN,
            AuditActionEnum::CAMPAIGN_INSTITUTION_UPDATED,
            $request,
            $actor->uuid,
            ['campaign_uuid' => $campaign->uuid, 'campaign_institution_uuid' => $campaignInstitution->uuid, 'fields' => array_keys($updates)],
            $actor->displayName().' updated an institution on campaign: '.$campaign->title.'.',
            Campaign::class,
            $campaign->uuid,
            ModuleEnums::fundraising,
            200,
        );

        return $campaignInstitution;
    }

    public function removeInstitution(string $uuid, string $institutionUuid, Admin $actor, Request $request): void
    {
        $campaign = $this->findForAdmin($uuid);
        $this->assertNationalGivingDay($campaign);

        $campaignInstitution = $this->campaignInstitutionRepository->findForCampaign($campaign->id, $institutionUuid);
        if (! $campaignInstitution instanceof CampaignInstitution) {
            throw new ApiException('Campaign institution not found.', 404);
        }

        $institutionName = $campaignInstitution->institution->name;
        $this->campaignInstitutionRepository->delete($campaignInstitution);

        GeneralHelper::storeAuditLog(
            UserTypeEnum::ADMIN,
            AuditActionEnum::CAMPAIGN_INSTITUTION_REMOVED,
            $request,
            $actor->uuid,
            ['campaign_uuid' => $campaign->uuid, 'institution' => $institutionName],
            $actor->displayName().' removed '.$institutionName.' from campaign: '.$campaign->title.'.',
            Campaign::class,
            $campaign->uuid,
            ModuleEnums::fundraising,
            200,
        );
    }

    private function assertNationalGivingDay(Campaign $campaign, string $message = 'Institutions can only be managed on a National Giving Day campaign.'): void
    {
        if ($campaign->type !== CampaignTypeEnum::NATIONAL_GIVING_DAY->value) {
            throw new ApiException($message, 422);
        }
    }

    /** Date-only input means the whole day: start-of-day for a start, end-of-day for an end. */
    private function scheduleValue(mixed $value, bool $isEnd): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }

        $moment = Carbon::parse((string) $value, config('app.timezone'));

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', trim((string) $value)) === 1) {
            return $isEnd ? $moment->endOfDay() : $moment->startOfDay();
        }

        return $moment;
    }

    private function coverMediaType(mixed $input, ?string $url): string
    {
        $isVideo = match (true) {
            $input instanceof UploadedFile => str_starts_with((string) $input->getMimeType(), 'video/'),
            is_string($input) && str_starts_with(trim($input), 'data:video/') => true,
            default => $url !== null && preg_match('/\.(mp4|webm|mov)(\?|$)/i', $url) === 1,
        };

        return $isVideo ? 'video' : 'image';
    }

    /**
     * Full replace: rows carrying an existing `uuid` are updated, new ones created, missing ones
     * removed. Project-level donations are not routed yet (planned for a later phase), so nothing
     * references a project row.
     *
     * @param  list<array<string, mixed>>  $projects
     */
    private function syncProjects(Campaign $campaign, array $projects): void
    {
        $existing = $this->campaignProjectRepository->allForCampaign($campaign->id)->keyBy('uuid');
        $keep = [];

        foreach (array_values($projects) as $index => $entry) {
            $data = [
                'name' => $entry['name'],
                'description' => HtmlSanitizer::clean($entry['description'] ?? null),
                'sort_order' => $index,
            ];

            $current = isset($entry['uuid']) ? $existing->get($entry['uuid']) : null;

            if ($current instanceof CampaignProject) {
                $this->campaignProjectRepository->update($current, $data);
                $keep[] = $current->uuid;
            } else {
                $keep[] = $this->campaignProjectRepository->create($campaign, $data)->uuid;
            }
        }

        foreach ($existing as $uuid => $project) {
            if (! in_array($uuid, $keep, true)) {
                // Cascades to that project's rows in campaign_institution_project_goals, so any
                // institution that had a goal against it is now stale - see the caller.
                $this->campaignProjectRepository->delete($project);
            }
        }
    }

    /**
     * Re-sums every institution's goal_amount from its remaining project_goals rows. Needed
     * after editing a National Giving Day campaign's projects (syncProjects() above): removing or
     * renaming a project changes what each institution owes toward, so a stored goal_amount left
     * over from before the edit would otherwise silently drift from the real breakdown.
     */
    private function recalculateInstitutionGoals(Campaign $campaign): void
    {
        foreach ($this->campaignInstitutionRepository->allForCampaign($campaign->id) as $campaignInstitution) {
            $total = $this->campaignInstitutionProjectGoalRepository->sumForCampaignInstitution($campaignInstitution->id);
            $this->campaignInstitutionRepository->update($campaignInstitution, ['goal_amount' => $total]);
        }
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function listDonations(string $uuid, array $filters): LengthAwarePaginator
    {
        $campaign = $this->findForAdmin($uuid);
        $perPage = max(1, min((int) ($filters['per_page'] ?? 15), 100));

        return $this->paymentRepository->paginateForCampaign($campaign->id, $filters, $perPage);
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function listPledges(string $uuid, array $filters): LengthAwarePaginator
    {
        $campaign = $this->findForAdmin($uuid);
        $perPage = max(1, min((int) ($filters['per_page'] ?? 15), 100));

        return $this->pledgeRepository->paginateForCampaign($campaign->id, $filters, $perPage);
    }

    /**
     * Backs the "Donation" tab's Overview cards. The target is the campaign's fixed goal; the
     * received total is scoped to the requested date window (all-time if none given).
     *
     * @param  array<string, mixed>  $filters
     * @return array{period: ?string, start_date: ?string, end_date: ?string, target_amount: string, target_amount_formatted: string, received_amount: string, received_amount_formatted: string}
     */
    /**
     * Org-wide stat cards for the Fundraising Management dashboard; donations only, no
     * admin-facing pledge aggregation exists yet.
     *
     * @param  array<string, mixed>  $filters
     */
    public function adminOverview(array $filters): array
    {
        $window = ListingFilterRules::resolveDateWindow($filters);
        $start = $window['start']?->toDateString();
        $end = $window['end']?->toDateString();

        $type = filled($filters['type'] ?? null) ? (string) $filters['type'] : null;
        $tenant = Institution::current();

        // An institution's own campaigns' raised_amount has no date dimension to filter by, so
        // this only replaces the donor-scoped total for the unfiltered (all-time) case - the one
        // every screenshot of this mismatch has actually been. A date-filtered request keeps the
        // donor-scoped total below, same as NHEF/no-tenant always does.
        $totalRaised = ($tenant !== null && $start === null && $end === null)
            ? $this->sumRaisedAmountForOwnCampaigns($type)
            : $this->paymentRepository->sumSuccessfulForAdmin($start, $end, $type);

        $totalDonors = count($this->paymentRepository->distinctSuccessfulDonorUserIdsForAdmin($start, $end, $type));
        $otherInstitutionDonorRaised = $this->paymentRepository->sumSuccessfulOtherInstitutionDonorForCampaignOwner($start, $end, $tenant?->id, $type);

        return array_merge(ListingFilterRules::periodMeta($filters), [
            // Matches the unfiltered campaign list's own total (every status) - client feedback,
            // 2026-10-16: "active_campaigns" alone never tallied with the list below it, since it
            // only ever counts active-status campaigns while the list includes every status.
            'total_campaigns' => $this->campaignRepository->countTotal($type),
            // Alternate count (2026-11-05): standard campaigns + every NGD *opening*, instead of
            // the one real NGD-type campaign row that happens to exist under one of them. An
            // opening with zero institutions participating still counts here, unlike
            // `total_campaigns` above - for if the product decision ends up wanting that instead.
            'total_campaigns_with_openings' => $this->campaignRepository->countTotal('standard') + $this->openingRepository->countTotal(),
            'active_campaigns' => $this->campaignRepository->countActive(),
            'ongoing_campaigns' => $this->campaignRepository->countOngoing($type),
            ...ViewerVisibility::money([
                'total_raised' => $totalRaised,
                'total_raised_formatted' => Money::format($totalRaised, 'NGN'),
                // Only still relevant for a date-filtered request (total_raised above falls back
                // to the donor-scoped total then, which excludes this) - the unfiltered case this
                // was originally built to explain is now resolved by summing own-campaign totals
                // directly above instead, so this reads 0 for every unfiltered request.
                'other_institution_donor_raised' => $otherInstitutionDonorRaised,
                'other_institution_donor_raised_formatted' => Money::format($otherInstitutionDonorRaised, 'NGN'),
            ]),
            'total_donors' => $totalDonors,
        ]);
    }

    public function donationsOverview(string $uuid, array $filters): array
    {
        $campaign = $this->findForAdmin($uuid);
        $window = ListingFilterRules::resolveDateWindow($filters);

        $received = $this->paymentRepository->sumSuccessfulForCampaign(
            $campaign->id,
            $window['start']?->toDateString(),
            $window['end']?->toDateString(),
        );

        return array_merge(ListingFilterRules::periodMeta($filters), [
            ...ViewerVisibility::money([
                'target_amount' => (string) $campaign->goal_amount,
                'target_amount_formatted' => Money::format($campaign->goal_amount, $campaign->currency),
                'received_amount' => $received,
                'received_amount_formatted' => Money::format($received, $campaign->currency),
            ]),
        ]);
    }

    /**
     * Daily raised-amount series backing the "Giving Velocity" chart; defaults to the last 7
     * days when no window is given, matching the chart's weekly view.
     *
     * @param  array<string, mixed>  $filters
     * @return array{period: ?string, start_date: string, end_date: string, series?: list<array{date: string, amount: string, amount_formatted: string}>}
     */
    public function givingVelocity(string $uuid, array $filters): array
    {
        $campaign = $this->findForAdmin($uuid);
        $window = ListingFilterRules::resolveDateWindow($filters);
        $start = $window['start'] ?? now()->subDays(6)->startOfDay();
        $end = $window['end'] ?? now()->endOfDay();

        $rows = $this->paymentRepository->dailyTotalsForCampaign($campaign->id, $start, $end);

        return [
            'period' => $window['period'],
            'start_date' => $start->toDateString(),
            'end_date' => $end->toDateString(),
            ...ViewerVisibility::money([
                'series' => $rows->map(fn ($row): array => [
                    'date' => (string) $row->date,
                    'amount' => (string) $row->total,
                    'amount_formatted' => Money::format($row->total, $campaign->currency),
                ])->values()->all(),
            ]),
        ];
    }

    private const GEOGRAPHY_TOP_COUNTRIES = 5;

    /**
     * Country breakdown for the "Geography Distribution" chart; countries beyond the top 5
     * collapse into "Others". Donors with no resolvable country are grouped under "Unknown".
     *
     * @param  array<string, mixed>  $filters
     * @return array{period: ?string, start_date: ?string, end_date: ?string, breakdown: list<array{country: string, donors: int, percentage: float}>}
     */
    public function geographyDistribution(string $uuid, array $filters): array
    {
        $campaign = $this->findForAdmin($uuid);
        $window = ListingFilterRules::resolveDateWindow($filters);

        $rows = $this->paymentRepository->geographyDistributionForCampaign(
            $campaign->id,
            $window['start']?->toDateString(),
            $window['end']?->toDateString(),
        );

        $total = (int) $rows->sum('donors');
        $others = (int) $rows->slice(self::GEOGRAPHY_TOP_COUNTRIES)->sum('donors');

        $breakdown = $rows->take(self::GEOGRAPHY_TOP_COUNTRIES)->map(fn ($row): array => [
            'country' => $row->country,
            'donors' => (int) $row->donors,
            'percentage' => $total > 0 ? round(((int) $row->donors / $total) * 100, 1) : 0.0,
        ])->values()->all();

        if ($others > 0) {
            $breakdown[] = [
                'country' => 'Others',
                'donors' => $others,
                'percentage' => $total > 0 ? round(($others / $total) * 100, 1) : 0.0,
            ];
        }

        return array_merge(ListingFilterRules::periodMeta($filters), [
            'breakdown' => $breakdown,
        ]);
    }

    /**
     * Donor counts per recognition tier (BRD REC-01/REC-02). `$filters` only decides which
     * donors are counted (did they give within the window); each counted donor's tier is
     * still their lifetime, cross-campaign total, matching the Recognition Wall itself.
     *
     * @param  array<string, mixed>  $filters
     * @return array{period: ?string, start_date: ?string, end_date: ?string, tiers: list<array{tier: string, donors: int}>}
     */
    public function donorBreakdown(string $uuid, array $filters): array
    {
        $campaign = $this->findForAdmin($uuid);
        $window = ListingFilterRules::resolveDateWindow($filters);

        $userIds = $this->paymentRepository->distinctSuccessfulDonorUserIdsForCampaign(
            $campaign->id,
            $window['start']?->toDateString(),
            $window['end']?->toDateString(),
        );

        $tiers = $this->donorTierRepository->activeOrderedByThreshold();
        $counts = [];
        foreach ($tiers as $tier) {
            $counts[$tier->name] = 0;
        }

        foreach ($userIds as $userId) {
            $lifetimeTotal = $this->paymentRepository->sumSuccessfulForUser($userId, null, null);
            $tier = $this->donorTierRepository->findForAmount($lifetimeTotal);
            if ($tier !== null) {
                $counts[$tier->name]++;
            }
        }

        return array_merge(ListingFilterRules::periodMeta($filters), [
            'tiers' => $tiers->map(fn ($tier) => [
                'tier' => $tier->name,
                'donors' => $counts[$tier->name],
            ])->values()->all(),
        ]);
    }

    private const LEADERBOARD_DEFAULT_LIMIT = 10;

    private const LEADERBOARD_MAX_LIMIT = 50;

    /**
     * Top donors to one campaign for its "Donor Recognition Wall" tab, ranked by what they gave
     * to THIS campaign; tier badge reflects their lifetime cross-campaign giving, consistent with
     * the tier shown everywhere else in the product (same rule as {@see self::donorBreakdown()}).
     *
     * @param  array<string, mixed>  $filters
     */
    public function leaderboard(string $uuid, array $filters): LengthAwarePaginator
    {
        $campaign = $this->findForAdmin($uuid);
        $perPage = max(1, min((int) ($filters['per_page'] ?? self::LEADERBOARD_DEFAULT_LIMIT), self::LEADERBOARD_MAX_LIMIT));

        // True rank by total given within this campaign, independent of whatever `sort_by` the
        // paginated query below is currently displaying the page in.
        $trueRanks = [];
        foreach ($this->paymentRepository->fullRankingForCampaign($campaign->id)->values() as $index => $row) {
            $trueRanks[$row->user_id] = $index + 1;
        }

        $paginator = $this->paymentRepository->paginateDonorsForCampaign($campaign->id, $filters, $perPage);

        $users = User::query()->whereIn('id', collect($paginator->items())->pluck('user_id'))->get()->keyBy('id');

        $entries = collect($paginator->items())->values()->map(function ($row) use ($users, $campaign, $trueRanks) {
            $user = $users->get($row->user_id);
            $lifetimeTotal = $this->paymentRepository->sumSuccessfulForUser((int) $row->user_id, null, null);
            $tier = $this->donorTierRepository->findForAmount($lifetimeTotal);

            return (object) [
                'rank' => $trueRanks[$row->user_id] ?? null,
                'donor_code' => $user?->code() ?? '',
                'donor_name' => $user?->displayName() ?? 'Donor',
                'avatar_url' => $user?->profile_picture_url,
                'user_type' => $user?->constituent_type,
                'user_type_label' => ConstituentTypeEnum::tryFrom((string) $user?->constituent_type)?->label(),
                'tier' => $tier?->name,
                'tier_color' => $tier?->color,
                'amount' => (string) $row->total,
                'amount_formatted' => Money::format($row->total, $campaign->currency),
            ];
        });

        $paginator->setCollection($entries);

        return $paginator;
    }

    private function uniqueSlug(string $title): string
    {
        $base = Str::slug($title);
        $slug = $base;
        $suffix = 2;

        while ($this->campaignRepository->slugExists($slug)) {
            $slug = $base.'-'.$suffix;
            $suffix++;
        }

        return $slug;
    }
}
