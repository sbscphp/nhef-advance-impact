<?php

namespace App\Repositories\Donation;

use App\Enums\CampaignTypeEnum;
use App\Enums\PaymentStatusEnum;
use App\Http\Requests\Concerns\ListingFilterRules;
use App\Models\DonationPayment;
use App\Repositories\Contracts\Donation\DonationPaymentRepositoryInterface;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class DonationPaymentRepository implements DonationPaymentRepositoryInterface
{
    private const MAX_EXPORT_ROWS = 5000;

    public function create(array $data): DonationPayment
    {
        return DonationPayment::create($data);
    }

    public function findByReference(string $reference): ?DonationPayment
    {
        return DonationPayment::query()
            ->with(['donation.campaign', 'user'])
            ->where('gateway_reference', $reference)
            ->first();
    }

    public function findByReferenceForUpdate(string $reference): ?DonationPayment
    {
        return DonationPayment::query()
            ->with(['donation.campaign', 'user'])
            ->where('gateway_reference', $reference)
            ->lockForUpdate()
            ->first();
    }

    public function markFailed(DonationPayment $payment): DonationPayment
    {
        $payment->forceFill(['status' => PaymentStatusEnum::FAILED->value])->save();

        return $payment;
    }

    public function markSuccessful(DonationPayment $payment, array $data): DonationPayment
    {
        $payment->forceFill(array_merge(['status' => PaymentStatusEnum::SUCCESSFUL->value], $data))->save();

        return $payment;
    }

    public function paginateForUser(int $userId, array $filters, int $perPage): LengthAwarePaginator
    {
        return $this->userPaymentsQuery($userId, $filters)->paginate($perPage);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{0: Collection<int, DonationPayment>, 1: bool}
     */
    public function exportForUser(int $userId, array $filters): array
    {
        $query = $this->userPaymentsQuery($userId, $filters);
        $total = (clone $query)->count();
        $truncated = $total > self::MAX_EXPORT_ROWS;
        $rows = $query->limit(self::MAX_EXPORT_ROWS)->get();

        return [$rows, $truncated];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<DonationPayment>
     */
    private function userPaymentsQuery(int $userId, array $filters): Builder
    {
        $query = DonationPayment::query()
            ->select('donation_payments.*')
            ->with(['donation.campaign'])
            ->where('donation_payments.user_id', $userId)
            ->when(
                filled($filters['status'] ?? null),
                fn ($query) => $query->where('donation_payments.status', $filters['status'])
            )
            ->when(
                filled($filters['search'] ?? null),
                fn ($query) => $query->whereHas('donation.campaign', fn ($q) => $q->where('title', 'like', '%'.$filters['search'].'%'))
            );

        ListingFilterRules::applyResolvedDateRange($query, $filters, 'donation_payments.created_at');

        ListingFilterRules::applySort($query, $filters, [
            'name' => fn ($query, string $direction) => $query
                ->leftJoin('donations', 'donations.id', '=', 'donation_payments.donation_id')
                ->leftJoin('campaigns', 'campaigns.id', '=', 'donations.campaign_id')
                ->orderBy('campaigns.title', $direction),
            'value' => fn ($query, string $direction) => $query->orderBy('donation_payments.amount', $direction),
        ], 'donation_payments.created_at');

        return $query;
    }

    public function findByUuidForUser(int $userId, string $uuid): ?DonationPayment
    {
        return DonationPayment::query()
            ->with(['donation.campaign'])
            ->where('user_id', $userId)
            ->where('uuid', $uuid)
            ->first();
    }

    public function sumSuccessfulForUser(int $userId, ?string $from, ?string $to): string
    {
        // Summing across currencies isn't meaningful (₦ + $ isn't a real number); scoped to
        // NGN, same call made for the Recognition Wall leaderboard.
        return (string) DonationPayment::query()
            ->where('user_id', $userId)
            ->where('status', PaymentStatusEnum::SUCCESSFUL->value)
            ->where('currency', 'NGN')
            ->when($from !== null, fn ($query) => $query->whereDate('paid_at', '>=', $from))
            ->when($to !== null, fn ($query) => $query->whereDate('paid_at', '<=', $to))
            ->sum('amount');
    }

    public function distinctCampaignGoalTotalForUser(int $userId): string
    {
        return $this->campaignGoalTotal(
            fn () => DonationPayment::query()
                ->where('donation_payments.user_id', $userId)
                ->where('donation_payments.status', PaymentStatusEnum::SUCCESSFUL->value)
                ->where('donation_payments.currency', 'NGN')
        );
    }

    /**
     * A standard campaign's own `goal_amount` is summed directly. An NGD campaign has none (its
     * goal is per-institution on `campaign_institutions`), so its contribution is each distinct
     * (campaign, donor's institution) pair's own goal instead.
     */
    private function campaignGoalTotal(\Closure $scopedPayments): string
    {
        $standardTotal = (float) $scopedPayments()
            ->join('donations', 'donations.id', '=', 'donation_payments.donation_id')
            ->join('campaigns', 'campaigns.id', '=', 'donations.campaign_id')
            ->where('campaigns.type', CampaignTypeEnum::STANDARD->value)
            ->where('campaigns.currency', 'NGN')
            ->distinct()
            ->get(['campaigns.id', 'campaigns.goal_amount'])
            ->unique('id')
            ->sum(fn ($row) => (float) $row->goal_amount);

        $pairs = $scopedPayments()
            ->join('donations', 'donations.id', '=', 'donation_payments.donation_id')
            ->join('campaigns', 'campaigns.id', '=', 'donations.campaign_id')
            ->join('users', 'users.id', '=', 'donation_payments.user_id')
            ->where('campaigns.type', CampaignTypeEnum::NATIONAL_GIVING_DAY->value)
            ->whereNotNull('users.tertiary_institution_id')
            ->distinct()
            ->get(['campaigns.id as campaign_id', 'users.tertiary_institution_id'])
            ->unique(fn ($row) => $row->campaign_id.'-'.$row->tertiary_institution_id);

        $ngdTotal = 0.0;
        if ($pairs->isNotEmpty()) {
            $rows = DB::table('campaign_institutions')
                ->join('institutions', 'institutions.id', '=', 'campaign_institutions.institution_id')
                ->whereIn('campaign_institutions.campaign_id', $pairs->pluck('campaign_id')->unique()->all())
                ->get(['campaign_institutions.campaign_id', 'institutions.tertiary_institution_id', 'campaign_institutions.goal_amount']);

            foreach ($pairs as $pair) {
                $match = $rows->first(fn ($row) => $row->campaign_id == $pair->campaign_id && $row->tertiary_institution_id == $pair->tertiary_institution_id);
                $ngdTotal += $match !== null ? (float) $match->goal_amount : 0.0;
            }
        }

        return (string) ($standardTotal + $ngdTotal);
    }

    public function paginateForCampaign(int $campaignId, array $filters, int $perPage): LengthAwarePaginator
    {
        $query = DonationPayment::query()
            ->select('donation_payments.*')
            ->with(['donation.user.tertiaryInstitution'])
            ->join('donations', 'donations.id', '=', 'donation_payments.donation_id')
            ->where('donations.campaign_id', $campaignId)
            ->when(
                filled($filters['status'] ?? null),
                fn ($query) => $query->where('donation_payments.status', $filters['status'])
            )
            ->when(filled($filters['search'] ?? null), function ($query) use ($filters): void {
                $search = $filters['search'];
                $query->where(function ($inner) use ($search): void {
                    $inner->where('donations.guest_name', 'like', '%'.$search.'%')
                        ->orWhere('donations.guest_email', 'like', '%'.$search.'%')
                        ->orWhereHas('donation.user', fn ($u) => $u->where('firstname', 'like', '%'.$search.'%')->orWhere('lastname', 'like', '%'.$search.'%')->orWhere('email', 'like', '%'.$search.'%'));
                });
            });

        ListingFilterRules::applyResolvedDateRange($query, $filters, 'donation_payments.created_at');

        ListingFilterRules::applySort($query, $filters, [
            'value' => fn ($query, string $direction) => $query->orderBy('donation_payments.amount', $direction),
        ], 'donation_payments.created_at');

        return $query->paginate($perPage);
    }

    public function paginateRecentDonorsForCampaign(int $campaignId, int $perPage): LengthAwarePaginator
    {
        return DonationPayment::query()
            ->select('donation_payments.*')
            ->with('donation.user')
            ->join('donations', 'donations.id', '=', 'donation_payments.donation_id')
            ->where('donations.campaign_id', $campaignId)
            ->where('donations.is_anonymous', false)
            ->where('donation_payments.status', PaymentStatusEnum::SUCCESSFUL->value)
            ->orderByDesc('donation_payments.paid_at')
            ->paginate($perPage);
    }

    public function distinctSuccessfulDonorUserIdsForCampaign(int $campaignId, ?string $from, ?string $to): array
    {
        return DonationPayment::query()
            ->join('donations', 'donations.id', '=', 'donation_payments.donation_id')
            ->where('donations.campaign_id', $campaignId)
            ->where('donation_payments.status', PaymentStatusEnum::SUCCESSFUL->value)
            ->whereNotNull('donation_payments.user_id')
            ->when($from !== null, fn ($query) => $query->whereDate('donation_payments.paid_at', '>=', $from))
            ->when($to !== null, fn ($query) => $query->whereDate('donation_payments.paid_at', '<=', $to))
            ->distinct()
            ->pluck('donation_payments.user_id')
            ->all();
    }

    public function sumSuccessfulForCampaign(int $campaignId, ?string $from, ?string $to): string
    {
        return (string) DonationPayment::query()
            ->join('donations', 'donations.id', '=', 'donation_payments.donation_id')
            ->where('donations.campaign_id', $campaignId)
            ->where('donation_payments.status', PaymentStatusEnum::SUCCESSFUL->value)
            ->when($from !== null, fn ($query) => $query->whereDate('donation_payments.paid_at', '>=', $from))
            ->when($to !== null, fn ($query) => $query->whereDate('donation_payments.paid_at', '<=', $to))
            ->sum('donation_payments.amount');
    }

    public function sumSuccessfulForCampaignAndInstitution(int $campaignId, int $tertiaryInstitutionId): string
    {
        return (string) DonationPayment::query()
            ->join('donations', 'donations.id', '=', 'donation_payments.donation_id')
            ->join('users', 'users.id', '=', 'donations.user_id')
            ->where('donations.campaign_id', $campaignId)
            ->where('donation_payments.status', PaymentStatusEnum::SUCCESSFUL->value)
            ->where('users.tertiary_institution_id', $tertiaryInstitutionId)
            ->sum('donation_payments.amount');
    }

    public function paginateForAdmin(array $filters, int $perPage): LengthAwarePaginator
    {
        return $this->adminPaymentsQuery($filters)->paginate($perPage);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{0: Collection<int, DonationPayment>, 1: bool}
     */
    public function exportForAdmin(array $filters): array
    {
        $query = $this->adminPaymentsQuery($filters);
        $total = (clone $query)->count();
        $truncated = $total > self::MAX_EXPORT_ROWS;
        $rows = $query->limit(self::MAX_EXPORT_ROWS)->get();

        return [$rows, $truncated];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<DonationPayment>
     */
    private function adminPaymentsQuery(array $filters): Builder
    {
        $query = DonationPayment::query()
            ->select('donation_payments.*')
            ->with(['donation.campaign', 'donation.user.tertiaryInstitution'])
            ->join('donations', 'donations.id', '=', 'donation_payments.donation_id')
            ->when(
                filled($filters['status'] ?? null),
                fn ($query) => $query->where('donation_payments.status', $filters['status'])
            )
            ->when(
                filled($filters['currency'] ?? null),
                fn ($query) => $query->where('donation_payments.currency', $filters['currency'])
            )
            ->when(filled($filters['search'] ?? null), function ($query) use ($filters): void {
                $search = $filters['search'];
                $query->where(function ($inner) use ($search): void {
                    $inner->where('donations.guest_name', 'like', '%'.$search.'%')
                        ->orWhere('donations.guest_email', 'like', '%'.$search.'%')
                        ->orWhere('donation_payments.gateway_reference', 'like', '%'.$search.'%')
                        ->orWhereHas('donation.campaign', fn ($q) => $q->where('title', 'like', '%'.$search.'%'))
                        ->orWhereHas('donation.user', fn ($u) => $u->where('firstname', 'like', '%'.$search.'%')->orWhere('lastname', 'like', '%'.$search.'%')->orWhere('email', 'like', '%'.$search.'%'));
                });
            });

        ListingFilterRules::applyResolvedDateRange($query, $filters, 'donation_payments.created_at');

        ListingFilterRules::applySort($query, $filters, [
            'name' => fn ($query, string $direction) => $query
                ->leftJoin('campaigns', 'campaigns.id', '=', 'donations.campaign_id')
                ->orderBy('campaigns.title', $direction),
            'value' => fn ($query, string $direction) => $query->orderBy('donation_payments.amount', $direction),
        ], 'donation_payments.created_at');

        return $query;
    }

    public function findByUuidForAdmin(string $uuid): ?DonationPayment
    {
        return DonationPayment::query()
            ->with(['donation.campaign', 'donation.user.tertiaryInstitution'])
            ->where('uuid', $uuid)
            ->first();
    }

    public function sumSuccessfulForAdmin(?string $from, ?string $to, ?string $campaignType = null): string
    {
        return (string) DonationPayment::query()
            ->where('status', PaymentStatusEnum::SUCCESSFUL->value)
            ->where('currency', 'NGN')
            ->when($campaignType !== null, fn ($query) => $this->ofCampaignType($query, $campaignType))
            ->when($from !== null, fn ($query) => $query->whereDate('paid_at', '>=', $from))
            ->when($to !== null, fn ($query) => $query->whereDate('paid_at', '<=', $to))
            ->sum('amount');
    }

    /**
     * Registered donors whose own institution doesn't match the campaign's owner, giving to
     * campaigns owned by `$institutionId` (null institution = unscoped, platform-wide). Resolves
     * each donor's institution the same way {@see \App\Services\Fundraising\CampaignService::institutionIdFor()}
     * does (via `institutions.tertiary_institution_id`), just done as a join instead of per-row.
     * Same root cause as {@see self::sumSuccessfulForAdmin()}'s donor-scope vs the campaign's own
     * campaign-owner-scope - this isolates the "wrong donor" sub-case of that mismatch (a guest
     * giving cross-institution is the other sub-case, but has no `user_id` to resolve here at all).
     */
    public function sumSuccessfulOtherInstitutionDonorForCampaignOwner(?string $from, ?string $to, ?int $institutionId, ?string $campaignType = null): string
    {
        return (string) DonationPayment::withoutGlobalScopes()
            ->where('donation_payments.status', PaymentStatusEnum::SUCCESSFUL->value)
            ->where('donation_payments.currency', 'NGN')
            ->whereNotNull('donation_payments.user_id')
            ->join('donations', 'donations.id', '=', 'donation_payments.donation_id')
            ->join('users', 'users.id', '=', 'donation_payments.user_id')
            ->leftJoin('institutions', 'institutions.tertiary_institution_id', '=', 'users.tertiary_institution_id')
            ->when($institutionId !== null, fn ($query) => $query->whereExists(function ($sub) use ($institutionId): void {
                $sub->selectRaw('1')
                    ->from('campaign_institutions')
                    ->whereColumn('campaign_institutions.campaign_id', 'donations.campaign_id')
                    ->where('campaign_institutions.institution_id', $institutionId);
            }))
            // The donor's own institution must NOT be one of the campaign's real co-owners - a
            // standard campaign has exactly one, but a shared NGD campaign has many, and a donor
            // from any one of THOSE is legitimate, not a leak, even though they differ from
            // $institutionId above.
            ->where(fn ($query) => $query->whereNull('institutions.id')->orWhereNotExists(function ($sub): void {
                $sub->selectRaw('1')
                    ->from('campaign_institutions as donor_institution_match')
                    ->whereColumn('donor_institution_match.campaign_id', 'donations.campaign_id')
                    ->whereColumn('donor_institution_match.institution_id', 'institutions.id');
            }))
            ->when($campaignType !== null, fn ($query) => $this->ofCampaignType($query, $campaignType))
            ->when($from !== null, fn ($query) => $query->whereDate('donation_payments.paid_at', '>=', $from))
            ->when($to !== null, fn ($query) => $query->whereDate('donation_payments.paid_at', '<=', $to))
            ->sum('donation_payments.amount');
    }

    public function countSuccessfulForAdmin(?string $from, ?string $to): int
    {
        return (int) DonationPayment::query()
            ->where('status', PaymentStatusEnum::SUCCESSFUL->value)
            ->where('currency', 'NGN')
            ->when($from !== null, fn ($query) => $query->whereDate('paid_at', '>=', $from))
            ->when($to !== null, fn ($query) => $query->whereDate('paid_at', '<=', $to))
            ->count();
    }

    public function distinctSuccessfulDonorUserIdsForAdmin(?string $from, ?string $to, ?string $campaignType = null): array
    {
        return DonationPayment::query()
            ->where('status', PaymentStatusEnum::SUCCESSFUL->value)
            ->whereNotNull('user_id')
            ->when($campaignType !== null, fn ($query) => $this->ofCampaignType($query, $campaignType))
            ->when($from !== null, fn ($query) => $query->whereDate('paid_at', '>=', $from))
            ->when($to !== null, fn ($query) => $query->whereDate('paid_at', '<=', $to))
            ->distinct()
            ->pluck('user_id')
            ->all();
    }

    public function distinctCampaignGoalTotalForAdmin(): string
    {
        return $this->campaignGoalTotal(
            fn () => DonationPayment::query()
                ->where('donation_payments.status', PaymentStatusEnum::SUCCESSFUL->value)
                ->where('donation_payments.currency', 'NGN')
        );
    }

    public function resolveTierUpgradeDate(int $userId, string $thresholdAmount): ?CarbonInterface
    {
        $running = '0';

        $payments = DonationPayment::query()
            ->where('user_id', $userId)
            ->where('status', PaymentStatusEnum::SUCCESSFUL->value)
            ->where('currency', 'NGN')
            ->orderBy('paid_at')
            ->get(['amount', 'paid_at']);

        foreach ($payments as $payment) {
            $running = bcadd($running, (string) $payment->amount, 2);
            if (bccomp($running, $thresholdAmount, 2) >= 0) {
                return $payment->paid_at;
            }
        }

        return null;
    }

    public function totalsByInstitutions(array $tertiaryInstitutionIds): array
    {
        if ($tertiaryInstitutionIds === []) {
            return [];
        }

        $rows = DonationPayment::query()
            ->join('users', 'users.id', '=', 'donation_payments.user_id')
            ->where('donation_payments.status', PaymentStatusEnum::SUCCESSFUL->value)
            ->where('donation_payments.currency', 'NGN')
            ->whereIn('users.tertiary_institution_id', $tertiaryInstitutionIds)
            ->groupBy('users.tertiary_institution_id')
            ->selectRaw('users.tertiary_institution_id as institution_id, sum(donation_payments.amount) as total, count(distinct donation_payments.user_id) as donors')
            ->get();

        $totals = [];
        foreach ($rows as $row) {
            $totals[(int) $row->institution_id] = ['total' => (string) $row->total, 'donors' => (int) $row->donors];
        }

        return $totals;
    }

    public function statsByCampaigns(array $campaignIds): array
    {
        if ($campaignIds === []) {
            return [];
        }

        $rows = DonationPayment::query()
            ->join('donations', 'donations.id', '=', 'donation_payments.donation_id')
            ->where('donation_payments.status', PaymentStatusEnum::SUCCESSFUL->value)
            ->whereIn('donations.campaign_id', $campaignIds)
            ->groupBy('donations.campaign_id')
            ->selectRaw('donations.campaign_id as campaign_id, count(*) as donations, count(distinct coalesce(donation_payments.user_id, donations.guest_email)) as donors')
            ->get();

        $stats = [];
        foreach ($rows as $row) {
            $stats[(int) $row->campaign_id] = ['donations' => (int) $row->donations, 'donors' => (int) $row->donors];
        }

        return $stats;
    }

    /**
     * @param  Builder<DonationPayment>  $query
     */
    private function ofCampaignType(Builder $query, string $campaignType): void
    {
        $query->whereIn('donation_payments.donation_id', DB::table('donations')
            ->join('campaigns', 'campaigns.id', '=', 'donations.campaign_id')
            ->where('campaigns.type', $campaignType)
            ->select('donations.id'));
    }

    public function countDonorsForCampaignAndInstitution(int $campaignId, int $tertiaryInstitutionId): int
    {
        return (int) DonationPayment::query()
            ->join('donations', 'donations.id', '=', 'donation_payments.donation_id')
            ->join('users', 'users.id', '=', 'donations.user_id')
            ->where('donations.campaign_id', $campaignId)
            ->where('donation_payments.status', PaymentStatusEnum::SUCCESSFUL->value)
            ->where('users.tertiary_institution_id', $tertiaryInstitutionId)
            ->distinct()
            ->count('donations.user_id');
    }

    public function totalsByUserIds(array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }

        // Summing across currencies isn't meaningful (₦ + $ isn't a real number), same NGN-only
        // scoping as sumSuccessfulForUser().
        $rows = DonationPayment::query()
            ->whereIn('user_id', $userIds)
            ->where('status', PaymentStatusEnum::SUCCESSFUL->value)
            ->where('currency', 'NGN')
            ->groupBy('user_id')
            ->selectRaw('user_id, count(*) as payments, sum(amount) as total')
            ->get();

        $totals = [];
        foreach ($rows as $row) {
            $totals[(int) $row->user_id] = ['count' => (int) $row->payments, 'total' => (string) $row->total];
        }

        return $totals;
    }

    public function donorCountsByConstituentType(?string $from, ?string $to): array
    {
        $rows = DonationPayment::query()
            ->join('users', 'users.id', '=', 'donation_payments.user_id')
            ->where('donation_payments.status', PaymentStatusEnum::SUCCESSFUL->value)
            ->where('donation_payments.currency', 'NGN')
            ->when($from !== null, fn ($query) => $query->whereDate('donation_payments.paid_at', '>=', $from))
            ->when($to !== null, fn ($query) => $query->whereDate('donation_payments.paid_at', '<=', $to))
            ->groupBy('users.constituent_type')
            ->selectRaw('users.constituent_type, count(distinct donation_payments.user_id) as total')
            ->pluck('total', 'constituent_type');

        return [
            'alumni' => (int) ($rows['alumni'] ?? 0),
            'non_alumni' => (int) ($rows['non_alumni'] ?? 0),
            'organization' => (int) ($rows['organization'] ?? 0),
        ];
    }

    public function dailyTotalsByConstituentType(CarbonInterface $start, CarbonInterface $end): Collection
    {
        return DonationPayment::query()
            ->join('users', 'users.id', '=', 'donation_payments.user_id')
            ->where('donation_payments.status', PaymentStatusEnum::SUCCESSFUL->value)
            ->where('donation_payments.currency', 'NGN')
            ->whereBetween('donation_payments.paid_at', [$start, $end])
            ->groupBy('date', 'users.constituent_type')
            ->selectRaw('DATE(donation_payments.paid_at) as date, users.constituent_type, sum(donation_payments.amount) as total')
            ->orderBy('date')
            ->get();
    }

    public function dailyTotalsForCampaign(int $campaignId, CarbonInterface $start, CarbonInterface $end): Collection
    {
        return DonationPayment::query()
            ->join('donations', 'donations.id', '=', 'donation_payments.donation_id')
            ->where('donations.campaign_id', $campaignId)
            ->where('donation_payments.status', PaymentStatusEnum::SUCCESSFUL->value)
            ->whereBetween('donation_payments.paid_at', [$start, $end])
            ->groupBy('date')
            ->selectRaw('DATE(donation_payments.paid_at) as date, sum(donation_payments.amount) as total')
            ->orderBy('date')
            ->get();
    }

    public function geographyDistributionForCampaign(int $campaignId, ?string $from, ?string $to): Collection
    {
        return DonationPayment::query()
            ->join('donations', 'donations.id', '=', 'donation_payments.donation_id')
            ->join('users', 'users.id', '=', 'donation_payments.user_id')
            // Left join: a donor with no resolvable country (common - see country_of_residence_id's
            // registration-form restrictions) must still be counted, grouped under "Unknown", not
            // silently dropped from the chart the way an inner join would drop them.
            ->leftJoin('countries', function (JoinClause $join): void {
                $join->on('countries.id', '=', DB::raw('coalesce(users.country_of_residence_id, users.country_of_operation_id)'));
            })
            ->where('donations.campaign_id', $campaignId)
            ->where('donation_payments.status', PaymentStatusEnum::SUCCESSFUL->value)
            ->when($from !== null, fn ($query) => $query->whereDate('donation_payments.paid_at', '>=', $from))
            ->when($to !== null, fn ($query) => $query->whereDate('donation_payments.paid_at', '<=', $to))
            ->groupByRaw("coalesce(countries.name, 'Unknown')")
            ->selectRaw("coalesce(countries.name, 'Unknown') as country, count(distinct donation_payments.user_id) as donors")
            ->orderByDesc('donors')
            ->get();
    }

    public function fullRankingForCampaign(int $campaignId): Collection
    {
        return $this->campaignDonorAggregateQuery($campaignId)
            ->orderByDesc('total')
            ->get();
    }

    public function paginateDonorsForCampaign(int $campaignId, array $filters, int $perPage): LengthAwarePaginator
    {
        $search = filled($filters['search'] ?? null) ? (string) $filters['search'] : null;
        $query = $this->campaignDonorAggregateQuery($campaignId, $search);

        ListingFilterRules::applySort($query, $filters, [
            'rank' => fn ($q, string $dir) => $q->orderBy('total', $dir === 'asc' ? 'desc' : 'asc'),
            'total' => fn ($q, string $dir) => $q->orderBy('total', $dir),
            'donor_name' => fn ($q, string $dir) => $q
                ->leftJoin('users', 'users.id', '=', 'donation_payments.user_id')
                ->groupBy('users.id')
                ->orderBy('users.firstname', $dir)
                ->orderBy('users.lastname', $dir),
        ], 'total', 'desc');

        return $query->paginate($perPage);
    }

    private function campaignDonorAggregateQuery(int $campaignId, ?string $search = null): Builder
    {
        $query = DonationPayment::query()
            ->join('donations', 'donations.id', '=', 'donation_payments.donation_id')
            ->where('donations.campaign_id', $campaignId)
            ->where('donation_payments.status', PaymentStatusEnum::SUCCESSFUL->value)
            ->where('donations.is_anonymous', false)
            ->whereNotNull('donation_payments.user_id')
            ->groupBy('donation_payments.user_id')
            ->selectRaw('donation_payments.user_id, sum(donation_payments.amount) as total');

        if ($search !== null) {
            $query->whereHas('user', fn ($u) => $u
                ->where('firstname', 'like', '%'.$search.'%')
                ->orWhere('lastname', 'like', '%'.$search.'%')
                ->orWhere('email', 'like', '%'.$search.'%'));
        }

        return $query;
    }

    public function campaignTotalsForUser(int $userId, ?string $search, ?string $from, ?string $to): Collection
    {
        return DonationPayment::query()
            ->join('donations', 'donations.id', '=', 'donation_payments.donation_id')
            ->join('campaigns', 'campaigns.id', '=', 'donations.campaign_id')
            ->where('donation_payments.user_id', $userId)
            ->where('donation_payments.status', PaymentStatusEnum::SUCCESSFUL->value)
            ->where('donation_payments.currency', 'NGN')
            ->when($search !== null, fn ($q) => $q->where('campaigns.title', 'like', '%'.$search.'%'))
            ->when($from !== null, fn ($q) => $q->whereDate('donation_payments.paid_at', '>=', $from))
            ->when($to !== null, fn ($q) => $q->whereDate('donation_payments.paid_at', '<=', $to))
            ->groupBy('donations.campaign_id')
            ->selectRaw('donations.campaign_id, sum(donation_payments.amount) as total')
            ->get();
    }

    public function nonAnonymousDonorsCountByCampaigns(array $campaignIds): array
    {
        if ($campaignIds === []) {
            return [];
        }

        $rows = DonationPayment::query()
            ->join('donations', 'donations.id', '=', 'donation_payments.donation_id')
            ->whereIn('donations.campaign_id', $campaignIds)
            ->where('donation_payments.status', PaymentStatusEnum::SUCCESSFUL->value)
            ->where('donations.is_anonymous', false)
            ->whereNotNull('donation_payments.user_id')
            ->groupBy('donations.campaign_id')
            ->selectRaw('donations.campaign_id, count(distinct donation_payments.user_id) as donors_count')
            ->get();

        $counts = [];
        foreach ($rows as $row) {
            $counts[(int) $row->campaign_id] = (int) $row->donors_count;
        }

        return $counts;
    }

    public function positionForUserInCampaign(int $userId, int $campaignId): ?int
    {
        $ownTotal = (string) $this->campaignDonorAggregateQuery($campaignId)
            ->where('donation_payments.user_id', $userId)
            ->value('total');

        if ($ownTotal === '' || (float) $ownTotal <= 0) {
            return null;
        }

        $higherCount = $this->campaignDonorAggregateQuery($campaignId)
            ->havingRaw('SUM(donation_payments.amount) > ?', [$ownTotal])
            ->get()
            ->count();

        return $higherCount + 1;
    }
}
