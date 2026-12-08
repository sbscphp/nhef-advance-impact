<?php

namespace App\Http\Requests\Admin\Networking;

use App\Enums\ConstituentTypeEnum;
use App\Enums\NetworkingChannelTypeEnum;
use App\Http\Requests\ApiFormRequest;
use App\Http\Requests\Concerns\ListingFilterRules;
use Illuminate\Validation\Rule;

class ChannelListRequest extends ApiFormRequest
{
    protected function prepareForValidation(): void
    {
        ListingFilterRules::applyPeriodDateRangeToRequest($this);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return array_merge(
            ListingFilterRules::rules(['name', 'created_at', 'members_count']),
            [
                'type' => ['sometimes', Rule::in(NetworkingChannelTypeEnum::browsableValues())],
                'constituent_type' => ['sometimes', 'nullable', Rule::in(['all', ...ConstituentTypeEnum::values()])],
            ]
        );
    }

    public function messages(): array
    {
        return array_merge(parent::messages(), ListingFilterRules::listingMessages());
    }
}
