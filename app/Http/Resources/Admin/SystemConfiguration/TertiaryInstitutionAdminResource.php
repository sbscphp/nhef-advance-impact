<?php

namespace App\Http\Resources\Admin\SystemConfiguration;

use App\Models\TertiaryInstitution;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin TertiaryInstitution */
class TertiaryInstitutionAdminResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'name' => $this->name,
            'type' => $this->type,
            'state' => $this->state,
            'city' => $this->city,
            'abbreviation' => $this->abbreviation,
            'is_verified' => (bool) $this->is_verified,
            'created_at' => $this->created_at,
        ];
    }
}
