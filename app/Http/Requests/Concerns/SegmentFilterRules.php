<?php

namespace App\Http\Requests\Concerns;

use App\Enums\ConstituentTypeEnum;
use Illuminate\Validation\Rule;

/**
 * The 2026-11-27 segmentation criteria, shared between the mail composer
 * (CreateMailRequest/UpdateMailRequest, nested under `segment.*`) and the constituent picker
 * (ConstituentSegmentListRequest, bare fields) - same underlying filters, applied by
 * UserRepository::segmentQuery(), just two different places to type them in.
 */
trait SegmentFilterRules
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public static function segmentFilterRules(string $prefix = ''): array
    {
        return [
            // Bypasses every other criterion below - see UserRepository::segmentQuery().
            $prefix.'all' => ['sometimes', 'boolean'],

            // Faculty is Department.category (e.g. COMPUTING, EDUCATION) - a broader net than
            // picking one department. Validated against real category values on file, not a
            // hardcoded list, so it never drifts from the actual seeded data.
            $prefix.'faculty' => ['sometimes', 'nullable', 'string', 'exists:departments,category'],

            $prefix.'constituent_type' => ['sometimes', 'nullable', 'array'],
            $prefix.'constituent_type.*' => [Rule::in(ConstituentTypeEnum::values())],

            // Organisation accounts only; free text at signup (no fixed list exists yet), so
            // this is an exact match against whatever's already on file - see the
            // segment-options endpoint for the distinct values currently in use.
            $prefix.'sector_of_operation' => ['sometimes', 'nullable', 'string', 'max:255'],

            $prefix.'donor_tier_uuid' => ['sometimes', 'nullable', 'uuid', 'exists:donor_tiers,uuid'],

            // An approved mentor / anyone with a mentee profile - see UserRepository::segmentQuery().
            $prefix.'is_mentor' => ['sometimes', 'boolean'],
            $prefix.'is_mentee' => ['sometimes', 'boolean'],

            // event_uuid (a specific event) takes priority over any_event_registration (anyone
            // registered for anything) when both are somehow sent - see segmentQuery().
            $prefix.'event_uuid' => ['sometimes', 'nullable', 'uuid', 'exists:events,uuid'],
            $prefix.'any_event_registration' => ['sometimes', 'boolean'],

            // Month-only (1-12), not a full date range - "anyone with a birthday in this
            // window", ignoring year and day. Wraps across the year boundary (e.g. 11 to 1 means
            // Nov, Dec, and Jan) - see segmentQuery(). Both or neither; one alone is ambiguous.
            $prefix.'birthday_month_from' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:12', 'required_with:'.$prefix.'birthday_month_to'],
            $prefix.'birthday_month_to' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:12', 'required_with:'.$prefix.'birthday_month_from'],
        ];
    }
}
