<?php

namespace App\Http\Requests\Admin\Research;

use App\Http\Requests\ApiFormRequest;

class ReviewResearchResultsRequest extends ApiFormRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'result_uuids' => ['required', 'array', 'min:1', 'max:20'],
            'result_uuids.*' => ['required', 'uuid', 'distinct'],
        ];
    }
}
