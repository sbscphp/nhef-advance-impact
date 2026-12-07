<?php

namespace App\Http\Requests\Admin\Research;

use App\Http\Requests\ApiFormRequest;

class UpdateResearchAssessmentRequest extends ApiFormRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return CreateResearchAssessmentRequest::assessmentRules(['sometimes', 'required']);
    }
}
