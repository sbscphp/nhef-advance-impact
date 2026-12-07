<?php

namespace App\Http\Resources\Admin\Research;

use App\Models\ResearchResult;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ResearchResult */
class ResearchResultResource extends JsonResource
{
    private bool $withContent = false;

    /** The page text is only sent for the Source Preview panel, not with the whole result list. */
    public function withContent(): self
    {
        $this->withContent = true;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'position' => $this->position,
            'title' => $this->title,
            'url' => $this->url,
            'domain' => $this->domain,
            'snippet' => $this->snippet,
            'potential_fields' => $this->potential_fields ?? [],
            'is_retrieved' => $this->retrieved_at !== null,
            'retrieved_at' => $this->retrieved_at?->toIso8601String(),
            'published_at' => $this->published_at?->toDateString(),
            'is_selected' => $this->is_selected,
            'content' => $this->when($this->withContent, $this->content),
        ];
    }
}
