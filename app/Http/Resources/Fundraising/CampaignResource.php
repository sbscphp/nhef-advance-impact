<?php

namespace App\Http\Resources\Fundraising;

use App\Enums\CampaignTypeEnum;
use App\Http\Resources\Concerns\PresentsCampaign;
use App\Models\Campaign;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Campaign */
class CampaignResource extends JsonResource
{
    use PresentsCampaign;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'title' => $this->title,
            'slug' => $this->slug,
            'description' => $this->description,
            'cover_image_url' => $this->cover_image_url,
            'share_url' => rtrim((string) config('app.frontend_url'), '/').'/campaigns/'.$this->slug,
            'currency' => $this->currency,
            'goal_amount' => (string) $this->goal_amount,
            'goal_amount_formatted' => Money::format($this->goal_amount, $this->currency),
            'raised_amount' => (string) $this->raised_amount,
            'raised_amount_formatted' => Money::format($this->raised_amount, $this->currency),
            'progress_percentage' => $this->progressPercentage(),
            'allow_one_time' => (bool) $this->allow_one_time,
            'allow_recurring' => (bool) $this->allow_recurring,
            'allow_anonymous' => (bool) $this->allow_anonymous,
            'status' => $this->status,
            'type' => $this->type,
            'cover_media_type' => $this->cover_media_type,
            'starts_at' => $this->starts_at?->toIso8601String(),
            'ends_at' => $this->ends_at?->toIso8601String(),
            'timer' => $this->timer(),
            ...$this->projectsPayload(),
            'organizer' => $this->assigneePayload(),
            // Only on the campaign list/detail endpoints, which attach it; same shape as CampaignAdminResource.
            'institutions' => $this->when(array_key_exists('institutions', $this->resource->getAttributes()), fn () => $this->institutions),
            'institution' => $this->when(
                array_key_exists('institutions', $this->resource->getAttributes()),
                fn () => $this->type === CampaignTypeEnum::STANDARD->value ? ($this->institutions[0] ?? null) : null
            ),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
