<?php

namespace App\Http\Resources\Admin\Research;

use App\Enums\ResearchEntryTypeEnum;
use App\Models\ResearchNote;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ResearchNote */
class ResearchNoteResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $isFollowUp = $this->entry_type === ResearchEntryTypeEnum::FOLLOW_UP->value;

        return [
            'uuid' => $this->uuid,
            'entry_type' => $this->entry_type,
            'entry_type_label' => ResearchEntryTypeEnum::tryFrom((string) $this->entry_type)?->label(),
            'body' => $this->body,
            'owner' => $this->whenLoaded('owner', fn () => $this->owner === null ? null : [
                'uuid' => $this->owner->uuid,
                'name' => $this->owner->displayName(),
            ]),
            'due_at' => $this->due_at?->toDateString(),
            'is_overdue' => $isFollowUp && $this->completed_at === null && $this->due_at !== null && $this->due_at->isBefore(today()),
            'completed_at' => $this->completed_at?->toIso8601String(),
            'created_by' => $this->whenLoaded('createdBy', fn () => $this->createdBy === null ? null : [
                'uuid' => $this->createdBy->uuid,
                'name' => $this->createdBy->displayName(),
            ]),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
