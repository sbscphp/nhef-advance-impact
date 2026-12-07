<?php

namespace App\Http\Resources\Admin\Research;

use App\Enums\ResearchDecisionEnum;
use App\Models\ResearchDecision;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ResearchDecision */
class ResearchDecisionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'decision' => $this->decision,
            'decision_label' => ResearchDecisionEnum::tryFrom((string) $this->decision)?->label(),
            'reason' => $this->reason,
            'follow_up_at' => $this->follow_up_at?->toDateString(),
            'decided_by' => $this->whenLoaded('decidedBy', fn () => $this->decidedBy === null ? null : [
                'uuid' => $this->decidedBy->uuid,
                'name' => $this->decidedBy->displayName(),
            ]),
            'decided_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
