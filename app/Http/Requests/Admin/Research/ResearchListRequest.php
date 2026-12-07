<?php

namespace App\Http\Requests\Admin\Research;

use App\Enums\ResearchOriginEnum;
use App\Enums\ResearchStatusEnum;
use App\Enums\ResearchTypeEnum;
use App\Http\Requests\ApiFormRequest;
use App\Http\Requests\Concerns\ListingFilterRules;
use Illuminate\Validation\Rule;

class ResearchListRequest extends ApiFormRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return array_merge(ListingFilterRules::rules(['title', 'status', 'next_action_at', 'deadline_at', 'created_at']), [
            'filters.status' => ['sometimes', 'nullable', Rule::in(ResearchStatusEnum::values())],
            'filters.research_type' => ['sometimes', 'nullable', Rule::in(ResearchTypeEnum::values())],
            'filters.origin' => ['sometimes', 'nullable', Rule::in(ResearchOriginEnum::values())],
            'filters.owner_uuid' => ['sometimes', 'nullable', 'uuid'],
            'filters.card' => ['sometimes', 'nullable', Rule::in(['active', 'qualified', 'overdue_follow_ups', 'deadlines_in_30_days'])],
        ]);
    }

    public function messages(): array
    {
        return array_merge(parent::messages(), ListingFilterRules::listingMessages());
    }
}
