<?php

namespace App\Http\Requests\Admin\Research;

use App\Enums\ResearchEntryTypeEnum;
use App\Http\Requests\ApiFormRequest;
use App\Http\Requests\Concerns\ListingFilterRules;
use Illuminate\Validation\Rule;

class ResearchNoteListRequest extends ApiFormRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return array_merge(ListingFilterRules::rules([]), [
            'filters.entry_type' => ['sometimes', 'nullable', Rule::in(ResearchEntryTypeEnum::values())],
            'filters.open' => ['sometimes', 'nullable', 'in:true,false,1,0'],
        ]);
    }

    public function messages(): array
    {
        return array_merge(parent::messages(), ListingFilterRules::listingMessages());
    }
}
