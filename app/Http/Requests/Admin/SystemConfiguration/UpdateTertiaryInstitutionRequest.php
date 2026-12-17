<?php

namespace App\Http\Requests\Admin\SystemConfiguration;

use App\Enums\TertiaryInstitutionTypeEnum;
use App\Http\Requests\ApiFormRequest;
use Illuminate\Validation\Rule;

class UpdateTertiaryInstitutionRequest extends ApiFormRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'min:2', 'max:255', Rule::unique('tertiary_institutions', 'name')->ignore($this->route('uuid'), 'uuid')],
            'type' => ['sometimes', 'nullable', Rule::in(TertiaryInstitutionTypeEnum::values())],
            'state' => ['sometimes', 'nullable', 'string', 'max:255'],
            'city' => ['sometimes', 'nullable', 'string', 'max:255'],
            'abbreviation' => ['sometimes', 'nullable', 'string', 'max:50'],
        ];
    }
}
