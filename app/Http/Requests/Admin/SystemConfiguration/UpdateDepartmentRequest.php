<?php

namespace App\Http\Requests\Admin\SystemConfiguration;

use App\Http\Requests\ApiFormRequest;
use Illuminate\Validation\Rule;

class UpdateDepartmentRequest extends ApiFormRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'min:2', 'max:255', Rule::unique('departments', 'name')->ignore($this->route('uuid'), 'uuid')],
            'category' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }
}
