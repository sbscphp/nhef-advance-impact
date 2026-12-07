<?php

namespace App\Http\Resources\Admin\Research;

use App\Enums\ResearchAssessmentResponseEnum;
use App\Models\ResearchAssessment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ResearchAssessment */
class ResearchAssessmentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $answer = fn (?string $value): array => [
            'value' => $value,
            'label' => ResearchAssessmentResponseEnum::tryFrom((string) $value)?->label(),
        ];

        return [
            'uuid' => $this->uuid,
            'eligibility' => $answer($this->eligibility),
            'mission_alignment' => $answer($this->mission_alignment),
            'capacity' => $answer($this->capacity),
            'financial_suitability' => $answer($this->financial_suitability),
            'concerns' => $this->concerns,
            'recommendation' => $this->recommendation,
            'last_verified_at' => $this->last_verified_at?->toDateString(),
            'assessed_by' => $this->whenLoaded('assessedBy', fn () => $this->assessedBy === null ? null : [
                'uuid' => $this->assessedBy->uuid,
                'name' => $this->assessedBy->displayName(),
            ]),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
