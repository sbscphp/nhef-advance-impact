<?php

namespace App\Http\Resources\Admin\Research;

use App\Enums\ResearchFindingFieldEnum;
use App\Enums\ResearchFindingStatusEnum;
use App\Models\ResearchFinding;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ResearchFinding */
class ResearchFindingResource extends JsonResource
{
    /** @var array<int, int> research_result_id => "Source N" number */
    private array $sourceNumbers = [];

    /**
     * @param  array<int, int>  $sourceNumbers
     */
    public function withSourceNumbers(array $sourceNumbers): self
    {
        $this->sourceNumbers = $sourceNumbers;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $result = $this->relationLoaded('result') ? $this->result : null;

        return [
            'uuid' => $this->uuid,
            'field' => $this->field,
            'field_label' => ResearchFindingFieldEnum::tryFrom((string) $this->field)?->label() ?? $this->field,
            'suggested_value' => $this->suggested_value,
            'value' => $this->value,
            'needs_verification' => $this->suggested_value === null,
            'evidence' => $this->evidence,
            'has_conflict' => $this->has_conflict,
            'status' => $this->status,
            'status_label' => ResearchFindingStatusEnum::tryFrom((string) $this->status)?->label(),
            'is_officer_edited' => $this->status === ResearchFindingStatusEnum::EDITED->value,
            'source' => $result === null ? null : [
                'number' => $this->sourceNumbers[$result->id] ?? null,
                'result_uuid' => $result->uuid,
                'title' => $result->title,
                'url' => $result->url,
                'domain' => $result->domain,
                'retrieved_at' => $result->retrieved_at?->toIso8601String(),
            ],
            'saved_source_uuid' => $this->whenLoaded('source', fn () => $this->source?->uuid),
            'reviewed_by' => $this->whenLoaded('reviewedBy', fn () => $this->reviewedBy === null ? null : [
                'uuid' => $this->reviewedBy->uuid,
                'name' => $this->reviewedBy->displayName(),
            ]),
            'reviewed_at' => $this->reviewed_at?->toIso8601String(),
        ];
    }
}
