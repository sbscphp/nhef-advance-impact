<?php

namespace App\Http\Resources\Admin\Research;

use App\Models\ResearchActivity;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ResearchActivity */
class ResearchActivityResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'type' => $this->type,
            'description' => $this->description,
            'actor' => $this->whenLoaded('actor', fn () => $this->actor === null ? null : [
                'uuid' => $this->actor->uuid,
                'name' => $this->actor->displayName(),
            ]),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
