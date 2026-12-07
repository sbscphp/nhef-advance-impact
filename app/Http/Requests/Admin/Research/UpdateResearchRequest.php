<?php

namespace App\Http\Requests\Admin\Research;

use App\Http\Requests\ApiFormRequest;

class UpdateResearchRequest extends ApiFormRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            ...ResearchCriteriaRules::rules(true),
            'research_question' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'owner_uuid' => ['sometimes', 'required', 'uuid', 'exists:admins,uuid'],
            'summary' => ['sometimes', 'nullable', 'string', 'max:5000'],
        ];
    }
}
