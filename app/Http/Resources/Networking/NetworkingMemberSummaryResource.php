<?php

namespace App\Http\Resources\Networking;

use App\Models\MentorshipMatch;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One row of the Mentees / Mentors cards on View Member: the other person in a mentorship match.
 *
 * @mixin MentorshipMatch
 */
class NetworkingMemberSummaryResource extends JsonResource
{
    public function __construct(MentorshipMatch $resource, private readonly string $side = 'mentee')
    {
        parent::__construct($resource);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var User $person */
        $person = $this->side === 'mentee' ? $this->menteeProfile->user : $this->mentorProfile->user;

        return [
            'uuid' => $person->uuid,
            'name' => $person->displayName(),
            'avatar_url' => $person->profile_picture_url,
            'headline' => NetworkingMemberProfileResource::headlineFor($person),
            'match_status' => $this->status,
            'matched_at' => $this->matched_at?->toIso8601String(),
        ];
    }
}
