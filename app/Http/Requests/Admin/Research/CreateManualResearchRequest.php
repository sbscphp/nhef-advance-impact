<?php

namespace App\Http\Requests\Admin\Research;

use App\Enums\ResearchTypeEnum;
use App\Http\Requests\ApiFormRequest;
use Illuminate\Validation\Rule;

class CreateManualResearchRequest extends ApiFormRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'research_type' => ['required', Rule::in(ResearchTypeEnum::values())],
            'constituent_uuid' => ['sometimes', 'nullable', 'uuid', 'exists:users,uuid'],
            'owner_uuid' => ['required', 'uuid', 'exists:admins,uuid'],
            'website_url' => ['sometimes', 'nullable', 'url', 'max:2048'],
            'summary' => ['sometimes', 'nullable', 'string', 'max:5000'],
        ];
    }
}
