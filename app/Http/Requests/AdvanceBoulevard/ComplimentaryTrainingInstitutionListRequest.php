<?php

namespace App\Http\Requests\AdvanceBoulevard;

use App\Http\Requests\ApiFormRequest;

class ComplimentaryTrainingInstitutionListRequest extends ApiFormRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }
}
