<?php

namespace App\Http\Resources\AdvanceBoulevard;

use App\Models\TertiaryInstitution;
use App\Support\InstitutionAcronym;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin TertiaryInstitution */
class TrainingInstitutionOptionResource extends JsonResource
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
            'website' => $this->website,
            'suggested_short_name' => InstitutionAcronym::forInstitution($this->name, $this->abbreviation),
        ];
    }
}
