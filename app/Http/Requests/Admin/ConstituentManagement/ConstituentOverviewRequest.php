<?php

namespace App\Http\Requests\Admin\ConstituentManagement;

use App\Enums\ConstituentTypeEnum;
use App\Http\Requests\Admin\DateRangeStatsRequest;
use Illuminate\Validation\Rule;

/** Same constituent_type filter as ConstituentListRequest, so the cards count what the table lists. */
class ConstituentOverviewRequest extends DateRangeStatsRequest
{
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'filters' => ['sometimes', 'array'],
            'filters.constituent_type' => ['sometimes', 'nullable', 'array'],
            'filters.constituent_type.*' => [Rule::in(ConstituentTypeEnum::values())],
        ]);
    }
}
