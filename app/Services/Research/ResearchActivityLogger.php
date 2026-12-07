<?php

namespace App\Services\Research;

use App\Enums\ResearchActivityTypeEnum;
use App\Enums\ResearchStatusEnum;
use App\Models\Admin;
use App\Models\Research;
use App\Repositories\Contracts\Research\ResearchActivityRepositoryInterface;
use App\Repositories\Contracts\Research\ResearchRepositoryInterface;

/** Writes the record's own activity history (Sources & Activity tab), separate from the audit trail. */
class ResearchActivityLogger
{
    public function __construct(
        private readonly ResearchActivityRepositoryInterface $activityRepository,
        private readonly ResearchRepositoryInterface $researchRepository,
    ) {}

    public function log(Research $research, ResearchActivityTypeEnum $type, string $description, ?Admin $actor = null): void
    {
        $this->activityRepository->create($research, [
            'type' => $type->value,
            'description' => $description,
            'actor_admin_id' => $actor?->id,
        ]);
    }

    /** Any real research work moves a New record into In Review; decided records keep their status. */
    public function markInReview(Research $research): void
    {
        if ($research->status === ResearchStatusEnum::NEW->value) {
            $this->researchRepository->update($research, ['status' => ResearchStatusEnum::IN_REVIEW->value]);
        }
    }
}
