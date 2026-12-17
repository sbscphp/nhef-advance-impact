<?php

namespace App\Http\Resources\Admin\SystemConfiguration;

use App\Models\Department;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Department */
class DepartmentAdminResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'name' => $this->name,
            'category' => $this->category,
            'is_verified' => (bool) $this->is_verified,
            'created_at' => $this->created_at,
        ];
    }
}
