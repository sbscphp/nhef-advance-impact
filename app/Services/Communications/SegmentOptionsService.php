<?php

namespace App\Services\Communications;

use App\Enums\ConstituentTypeEnum;
use App\Exceptions\ApiException;
use App\Models\Admin;
use App\Models\Department;
use App\Models\User;
use App\Repositories\Contracts\DonorTier\DonorTierRepositoryInterface;
use Carbon\Carbon;

/**
 * Everything the "Send To" segmentation form needs to build its dropdowns in one call, rather
 * than the FE hardcoding lists or making several separate requests. Institution-scoped throughout
 * (donor tiers, sector values) - Communications is an institution-admin-only module, so there's
 * no NHEF-wide variant of this to worry about.
 *
 * Deliberately NOT included: a full events list. An institution can accumulate hundreds of
 * events over the years, so the event_uuid dropdown must be a search-as-you-type against the
 * existing paginated `GET /admin/events?search=...` (same UX as the "Other Recipient" constituent
 * search box), not a preloaded list here - that would make this endpoint's response grow
 * unbounded over time instead of staying a small, fixed-size payload.
 */
class SegmentOptionsService
{
    public function __construct(private readonly DonorTierRepositoryInterface $donorTierRepository) {}

    /**
     * @return array<string, mixed>
     */
    public function forAdmin(Admin $actor): array
    {
        if ($actor->institution_id === null) {
            throw new ApiException('Only an institution admin can view segment options.', 422);
        }

        return [
            'faculties' => Department::query()
                ->whereNotNull('category')
                ->distinct()
                ->orderBy('category')
                ->pluck('category')
                ->values(),

            'constituent_types' => collect(ConstituentTypeEnum::cases())
                ->map(fn (ConstituentTypeEnum $type): array => ['value' => $type->value, 'label' => $type->label()])
                ->values(),

            // The admin's own institution's tier ladder, same source as the Donation Tier
            // Configuration module.
            'donor_tiers' => $this->donorTierRepository->activeOrderedByThreshold($actor->institution_id)
                ->map(fn ($tier): array => [
                    'uuid' => $tier->uuid,
                    'name' => $tier->name,
                    'color' => $tier->color,
                    'minimum_amount' => $tier->minimum_amount,
                ])
                ->values(),

            // Organisation accounts' sector is free text at signup (no fixed list exists yet) -
            // the most common distinct values actually on file for this institution's own
            // constituents, capped so this stays a small, bounded payload rather than growing
            // with every slightly-different sector string anyone's ever typed. Not exhaustive -
            // `sector_of_operation` itself still accepts any value, this is just a dropdown hint.
            'sector_of_operation_options' => User::query()
                ->whereNotNull('sector_of_operation')
                ->where('sector_of_operation', '!=', '')
                ->select('sector_of_operation')
                ->selectRaw('COUNT(*) as uses')
                ->groupBy('sector_of_operation')
                ->orderByDesc('uses')
                ->limit(50)
                ->pluck('sector_of_operation')
                ->sort()
                ->values(),

            'months' => collect(range(1, 12))
                ->map(fn (int $month): array => ['value' => $month, 'label' => Carbon::create()->month($month)->format('F')])
                ->values(),
        ];
    }
}
