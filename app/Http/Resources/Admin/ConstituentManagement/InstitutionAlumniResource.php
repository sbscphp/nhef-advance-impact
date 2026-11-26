<?php

namespace App\Http\Resources\Admin\ConstituentManagement;

use App\Http\Resources\DepartmentResource;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Expects `donation_count`, `tier` and `tier_color` already set on the model (see
 * AdminInstitutionService::paginateAlumni()).
 *
 * @mixin User
 */
class InstitutionAlumniResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'id' => 'NHEF-AD-'.strtoupper(substr($this->uuid, 0, 6)),
            'name' => trim($this->firstname.' '.$this->lastname),
            'email' => $this->email,
            'no_of_donations' => (int) ($this->donation_count ?? 0),
            'tier' => $this->tier,
            'tier_color' => $this->tier_color,
            'department' => $this->whenLoaded('department', fn () => $this->department === null ? null : DepartmentResource::make($this->department)),
            'status' => $this->is_active ? 'active' : 'inactive',
            'last_active' => $this->last_active_at?->toIso8601String(),
        ];
    }
}
