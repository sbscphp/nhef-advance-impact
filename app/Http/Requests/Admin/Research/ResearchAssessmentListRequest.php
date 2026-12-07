<?php

namespace App\Http\Requests\Admin\Research;

use App\Enums\ResearchAssessmentResponseEnum;
use App\Http\Requests\ApiFormRequest;
use App\Http\Requests\Concerns\ListingFilterRules;
use Illuminate\Validation\Rule;

class ResearchAssessmentListRequest extends ApiFormRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $eligibility = ResearchAssessmentResponseEnum::valuesOf(ResearchAssessmentResponseEnum::eligibilityOptions());
        $suitability = ResearchAssessmentResponseEnum::valuesOf(ResearchAssessmentResponseEnum::suitabilityOptions());

        return array_merge(ListingFilterRules::rules(['created_at', 'updated_at', 'last_verified_at', 'assessed_by']), [
            'filters.eligibility' => ['sometimes', 'nullable', Rule::in($eligibility)],
            'filters.mission_alignment' => ['sometimes', 'nullable', Rule::in($suitability)],
            'filters.capacity' => ['sometimes', 'nullable', Rule::in($suitability)],
            'filters.financial_suitability' => ['sometimes', 'nullable', Rule::in($suitability)],
            'filters.assessed_by_uuid' => ['sometimes', 'nullable', 'uuid'],
            'filters.last_verified_from' => ['sometimes', 'nullable', 'date'],
            'filters.last_verified_to' => ['sometimes', 'nullable', 'date', 'after_or_equal:filters.last_verified_from'],
        ]);
    }

    public function messages(): array
    {
        return array_merge(parent::messages(), ListingFilterRules::listingMessages());
    }
}
