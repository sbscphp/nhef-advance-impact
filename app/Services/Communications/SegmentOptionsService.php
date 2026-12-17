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

            // Every filter key `segment`/the picker's query params actually accept (see
            // UserRepository::segmentQuery()), so the FE has one authoritative list instead of
            // reading it off documentation. `options_key` points at another key in this same
            // response holding that field's dropdown values; `options_endpoint` means the values
            // come from a separate, searchable endpoint instead (too large to preload here).
            'segments' => $this->segmentDefinitions(),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function segmentDefinitions(): array
    {
        return [
            ['key' => 'all', 'label' => 'Send to everyone', 'type' => 'boolean', 'note' => 'Bypasses every other filter below.'],
            ['key' => 'tertiary_institution_uuid', 'label' => 'Institution', 'type' => 'search_select', 'options_endpoint' => 'GET /tertiary-institutions?search='],
            ['key' => 'department_uuid', 'label' => 'Department', 'type' => 'search_select', 'options_endpoint' => 'GET /departments?search='],
            ['key' => 'faculty', 'label' => 'Faculty', 'type' => 'select', 'options_key' => 'faculties'],
            ['key' => 'graduation_year_from', 'label' => 'Graduation year (from)', 'type' => 'year', 'pairs_with' => 'graduation_year_to'],
            ['key' => 'graduation_year_to', 'label' => 'Graduation year (to)', 'type' => 'year', 'pairs_with' => 'graduation_year_from'],
            ['key' => 'constituent_type', 'label' => 'Constituent type', 'type' => 'multi_select', 'options_key' => 'constituent_types'],
            ['key' => 'sector_of_operation', 'label' => 'Organisation sector', 'type' => 'select_or_text', 'options_key' => 'sector_of_operation_options', 'note' => 'Dropdown is a hint of common values on file, not exhaustive - any value is still accepted.'],
            ['key' => 'donor_tier_uuid', 'label' => 'Donor tier', 'type' => 'select', 'options_key' => 'donor_tiers'],
            ['key' => 'is_mentor', 'label' => 'Is a mentor', 'type' => 'boolean'],
            ['key' => 'is_mentee', 'label' => 'Is a mentee', 'type' => 'boolean'],
            ['key' => 'event_uuid', 'label' => 'Registered for a specific event', 'type' => 'search_select', 'options_endpoint' => 'GET /admin/events?search=', 'note' => 'Takes priority over any_event_registration if both are sent.'],
            ['key' => 'any_event_registration', 'label' => 'Registered for any event', 'type' => 'boolean'],
            ['key' => 'birthday_month_from', 'label' => 'Birthday month (from)', 'type' => 'select', 'options_key' => 'months', 'pairs_with' => 'birthday_month_to', 'note' => 'Month only, ignores year and day. Currently only ever set for Non-Alumni accounts - Alumni/Organisation have no date_of_birth on file.'],
            ['key' => 'birthday_month_to', 'label' => 'Birthday month (to)', 'type' => 'select', 'options_key' => 'months', 'pairs_with' => 'birthday_month_from'],
        ];
    }
}
