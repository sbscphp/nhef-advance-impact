<?php

namespace App\Http\Requests\Admin\Donation;

use App\Http\Requests\Recognition\LeaderboardListRequest;
use Illuminate\Validation\Rule;

class DonationLeaderboardListRequest extends LeaderboardListRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'export' => ['sometimes', 'nullable', Rule::in(['csv'])],
        ]);
    }
}
