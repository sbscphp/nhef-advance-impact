<?php

namespace App\Http\Requests\Admin\Research;

use App\Http\Requests\ApiFormRequest;

class SaveResearchFindingsRequest extends ApiFormRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'findings' => ['required', 'array', 'min:1', 'max:100'],
            'findings.*.uuid' => ['required', 'uuid', 'distinct'],
            'findings.*.action' => ['required', 'in:accept,edit,dismiss'],
            'findings.*.value' => ['required_if:findings.*.action,edit', 'nullable', 'string', 'max:5000'],
        ];
    }
}
