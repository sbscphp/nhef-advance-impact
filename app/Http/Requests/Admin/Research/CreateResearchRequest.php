<?php

namespace App\Http\Requests\Admin\Research;

use App\Http\Requests\ApiFormRequest;

class CreateResearchRequest extends ApiFormRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            ...ResearchCriteriaRules::rules(false),
            'run_research' => ['sometimes', 'boolean'],
        ];
    }
}
