<?php

namespace App\Http\Requests\Admin\Research;

use App\Enums\ResearchAssessmentResponseEnum;
use App\Http\Requests\ApiFormRequest;
use Illuminate\Validation\Rule;

class CreateResearchAssessmentRequest extends ApiFormRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return self::assessmentRules(['required']);
    }

    /**
     * @param  list<string>  $presence
     * @return array<string, array<int, mixed>>
     */
    public static function assessmentRules(array $presence): array
    {
        $eligibility = ResearchAssessmentResponseEnum::valuesOf(ResearchAssessmentResponseEnum::eligibilityOptions());
        $suitability = ResearchAssessmentResponseEnum::valuesOf(ResearchAssessmentResponseEnum::suitabilityOptions());

        return [
            'eligibility' => [...$presence, Rule::in($eligibility)],
            'mission_alignment' => [...$presence, Rule::in($suitability)],
            'capacity' => [...$presence, Rule::in($suitability)],
            'financial_suitability' => [...$presence, Rule::in($suitability)],
            'concerns' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'recommendation' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'last_verified_at' => ['sometimes', 'nullable', 'date', 'before_or_equal:today'],
        ];
    }
}
