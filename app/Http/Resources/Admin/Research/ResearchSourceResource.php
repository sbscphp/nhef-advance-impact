<?php

namespace App\Http\Resources\Admin\Research;

use App\Models\ResearchSource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ResearchSource */
class ResearchSourceResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'title' => $this->title,
            'url' => $this->url,
            'file_url' => $this->file_url,
            'domain' => $this->domain,
            'evidence_note' => $this->evidence_note,
            'from_search' => $this->research_result_id !== null,
            'retrieved_at' => $this->retrieved_at?->toIso8601String(),
            'checked_at' => $this->checked_at?->toDateString(),
            'added_by' => $this->whenLoaded('addedBy', fn () => $this->addedBy === null ? null : [
                'uuid' => $this->addedBy->uuid,
                'name' => $this->addedBy->displayName(),
            ]),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
