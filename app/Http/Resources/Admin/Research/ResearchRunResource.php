<?php

namespace App\Http\Resources\Admin\Research;

use App\Enums\ResearchRunStatusEnum;
use App\Models\ResearchRun;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ResearchRun */
class ResearchRunResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $status = ResearchRunStatusEnum::tryFrom((string) $this->status);

        return [
            'uuid' => $this->uuid,
            'status' => $this->status,
            'status_label' => $status?->label(),
            'is_finished' => $status?->isFinished() ?? false,
            'provider' => $this->provider,
            'query' => $this->query,
            'results_count' => $this->results_count,
            'error' => $this->error,
            'results' => $this->whenLoaded('results', fn () => ResearchResultResource::collection($this->results)->resolve()),
            'triggered_by' => $this->whenLoaded('triggeredBy', fn () => $this->triggeredBy === null ? null : [
                'uuid' => $this->triggeredBy->uuid,
                'name' => $this->triggeredBy->displayName(),
            ]),
            'started_at' => $this->started_at?->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
            'reviewed_at' => $this->reviewed_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
