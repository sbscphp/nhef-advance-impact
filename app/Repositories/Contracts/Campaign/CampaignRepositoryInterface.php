<?php

namespace App\Repositories\Contracts\Campaign;

use App\Models\Campaign;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

interface CampaignRepositoryInterface
{
    /**
     * $viewerAuthenticated/$viewerInstitutionId scope the listing to a signed-in donor's own
     * institution (plus platform-wide campaigns with no institution at all); unset for a guest,
     * who sees everything, matching the pre-existing public behaviour.
     *
     * @param  array<string, mixed>  $filters
     */
    public function paginateActive(array $filters, int $perPage, bool $viewerAuthenticated = false, ?int $viewerInstitutionId = null): LengthAwarePaginator;

    /**
     * @param  array<string, mixed>  $filters
     */
    public function paginateAdmin(array $filters, int $perPage): LengthAwarePaginator;

    public function findActiveByUuid(string $uuid): ?Campaign;

    /** Unscoped by status; for admin screens that must load a paused/draft/completed campaign too. */
    public function findByUuid(string $uuid): ?Campaign;

    public function incrementRaisedAmount(Campaign $campaign, string $amount): Campaign;

    public function slugExists(string $slug): bool;

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Campaign;

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Campaign $campaign, array $data): Campaign;

    /** Distinct donor count (registered users by id, guests by email) across the campaign's donations. */
    public function countDistinctDonors(Campaign $campaign): int;

    /**
     * Same as {@see self::countDistinctDonors()} but a single distinct count spanning several
     * campaigns at once - a donor who gave to two campaigns under the same National Giving Day
     * opening is counted once, not twice.
     *
     * @param  list<int>  $campaignIds
     */
    public function countDistinctDonorsForCampaigns(array $campaignIds): int;

    /** Count of campaigns currently marked active, regardless of their start/end dates. */
    public function countActive(): int;

    /** Count of active campaigns actually within their donation window right now. */
    public function countOngoing(?string $type = null): int;

    /** Every campaign regardless of status - matches the unfiltered campaign list's own total. */
    public function countTotal(?string $type = null): int;

    /**
     * Sum of `raised_amount` (NGN only - summing across currencies isn't meaningful) across the
     * given campaigns, for "Available Funding Value" on the Advance Impact project wizard.
     *
     * @param  list<int>  $campaignIds
     */
    public function sumRaisedAmountForCampaigns(array $campaignIds): string;

    /**
     * Every campaign visible under the current tenant scope (every status) - feeds a from-scratch
     * total so it always matches summing the same rows the admin campaign list itself shows.
     */
    public function allForCurrentTenant(?string $type = null): Collection;

    /**
     * Previous campaigns for the same institution (standard campaigns only), newest first,
     * excluding the campaign currently being viewed - backs the "Previous Campaigns" panel on a
     * standard campaign's detail page.
     *
     * @return Collection<int, Campaign>
     */
    public function previousForInstitution(int $institutionId, int $excludeCampaignId, int $limit): Collection;

    /**
     * @param  list<int>  $ids
     * @return Collection<int, Campaign>
     */
    public function findManyByIds(array $ids): Collection;
}
