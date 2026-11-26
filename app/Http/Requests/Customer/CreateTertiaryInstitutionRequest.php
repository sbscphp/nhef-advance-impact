<?php

namespace App\Http\Requests\Customer;

use App\Http\Requests\ApiFormRequest;

class CreateTertiaryInstitutionRequest extends ApiFormRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:255'],
        ];
    }
}
