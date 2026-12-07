<?php

namespace App\Http\Requests\Admin\Research;

use App\Enums\ResearchDecisionEnum;
use App\Http\Requests\ApiFormRequest;
use Illuminate\Validation\Rule;

class RecordResearchDecisionRequest extends ApiFormRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'decision' => ['required', Rule::in(ResearchDecisionEnum::values())],
            'reason' => ['required', 'string', 'max:5000'],
            'follow_up_at' => ['required_if:decision,'.ResearchDecisionEnum::REVISIT_LATER->value, 'nullable', 'date', 'after_or_equal:today'],
        ];
    }
}
