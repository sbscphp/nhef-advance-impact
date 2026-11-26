<?php

namespace App\Http\Resources\Communications;

use App\Http\Resources\DepartmentResource;
use App\Http\Resources\TertiaryInstitutionResource;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin User */
class ConstituentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'name' => $this->displayName(),
            'email' => $this->email,
            'university' => $this->whenLoaded('tertiaryInstitution', fn () => $this->tertiaryInstitution === null ? null : TertiaryInstitutionResource::make($this->tertiaryInstitution)),
            'department' => $this->whenLoaded('department', fn () => $this->department === null ? null : DepartmentResource::make($this->department)),
            'year_of_graduation' => $this->year_of_graduation,
        ];
    }
}
