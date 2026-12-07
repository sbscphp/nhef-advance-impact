<?php

namespace App\Http\Resources\Admin\Research;

use App\Enums\ResearchOriginEnum;
use App\Enums\ResearchStatusEnum;
use App\Enums\ResearchTypeEnum;
use App\Models\Research;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;

/** @mixin Research */
class ResearchResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $type = ResearchTypeEnum::tryFrom((string) $this->research_type);
        $status = ResearchStatusEnum::tryFrom((string) $this->status);

        return [
            'uuid' => $this->uuid,
            'title' => $this->title,
            'research_type' => $this->research_type,
            'research_type_label' => $type?->label(),
            'origin' => $this->origin,
            'origin_label' => ResearchOriginEnum::tryFrom((string) $this->origin)?->label(),
            'status' => $this->status,
            'status_label' => $status?->label(),
            'constituent' => $this->whenLoaded('constituent', fn () => $this->constituentSummary()),
            'owner' => $this->whenLoaded('owner', fn () => $this->owner === null ? null : [
                'uuid' => $this->owner->uuid,
                'name' => $this->owner->displayName(),
            ]),
            'research_question' => $this->research_question,
            'keywords' => array_values(array_filter(array_map('trim', explode(';', (string) $this->research_question)))),
            'country' => $this->whenLoaded('country', fn () => $this->country === null ? null : [
                'uuid' => $this->country->uuid,
                'name' => $this->country->name,
            ]),
            'state' => $this->state,
            'focus_areas' => $this->focus_areas ?? [],
            'website_url' => $this->website_url,
            'currency' => $this->currency,
            'funding_amount' => $this->funding_amount,
            'summary' => $this->summary,
            'next_action_at' => $this->next_action_at === null ? null : Carbon::parse($this->next_action_at)->toDateString(),
            'deadline' => [
                'date' => $this->deadline_at?->toDateString(),
                'status' => $this->deadline_status,
                'label' => $this->deadline_at?->format('j M Y') ?? ($this->deadline_status === 'unconfirmed' ? 'Unconfirmed' : null),
            ],
            'can_start_proposal' => $this->status === ResearchStatusEnum::QUALIFIED->value
                && in_array($type, [ResearchTypeEnum::FUNDER_DONOR, ResearchTypeEnum::FUNDING_OPPORTUNITY], true),
            'latest_run' => $this->whenLoaded('latestRun', fn () => $this->latestRun === null ? null : [
                'uuid' => $this->latestRun->uuid,
                'status' => $this->latestRun->status,
                'results_count' => $this->latestRun->results_count,
                'completed_at' => $this->latestRun->completed_at?->toIso8601String(),
            ]),
            'latest_decision' => $this->whenLoaded('latestDecision', fn () => $this->latestDecision === null
                ? null
                : ResearchDecisionResource::make($this->latestDecision)->resolve()),
            'linked_records' => $this->whenLoaded('constituent', fn () => [
                'constituent' => $this->constituentSummary(),
            ]),
            'created_by' => $this->whenLoaded('creator', fn () => $this->creator === null ? null : [
                'uuid' => $this->creator->uuid,
                'name' => $this->creator->displayName(),
            ]),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function constituentSummary(): ?array
    {
        return $this->constituent === null ? null : [
            'uuid' => $this->constituent->uuid,
            'name' => $this->constituent->displayName(),
            'constituent_type' => $this->constituent->constituent_type,
            'email' => $this->constituent->email,
            'website' => $this->constituent->website,
        ];
    }
}
