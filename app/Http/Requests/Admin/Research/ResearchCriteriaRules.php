<?php

namespace App\Http\Requests\Admin\Research;

use App\Enums\CurrencyEnum;
use App\Enums\ResearchTypeEnum;
use Illuminate\Validation\Rule;

/** The Conduct Research criteria, shared by create (all required as marked), edit and refine (all optional). */
final class ResearchCriteriaRules
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(bool $partial): array
    {
        $required = $partial ? ['sometimes', 'required'] : ['required'];

        return [
            'constituent_uuid' => ['sometimes', 'nullable', 'uuid', 'exists:users,uuid'],
            'research_type' => [...$required, Rule::in(ResearchTypeEnum::values())],
            'research_question' => [...$required, 'string', 'max:2000'],
            'country_uuid' => ['sometimes', 'nullable', 'uuid', 'exists:countries,uuid'],
            'state' => ['sometimes', 'nullable', 'string', 'max:255'],
            'focus_areas' => ['sometimes', 'nullable', 'array', 'max:20'],
            'focus_areas.*' => ['string', 'max:100'],
            'website_url' => ['sometimes', 'nullable', 'url', 'max:2048'],
            'currency' => ['sometimes', 'nullable', Rule::in(CurrencyEnum::values()), 'required_with:funding_amount'],
            'funding_amount' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:9999999999999'],
        ];
    }
}
