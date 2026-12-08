<?php

namespace App\Http\Resources\Networking;

use App\Enums\ConstituentTypeEnum;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Backs the admin Networking "View Member" screen. Expects `performance`, `mentees` and `mentors`
 * attributes set by NetworkingService::getMemberProfileForAdmin().
 *
 * @mixin User
 */
class NetworkingMemberProfileResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $type = ConstituentTypeEnum::tryFrom((string) $this->constituent_type);

        return [
            'uuid' => $this->uuid,
            'name' => $this->displayName(),
            'first_name' => $this->firstname,
            'last_name' => $this->lastname,
            'email' => $this->email,
            'phone' => $this->phone_number,
            'avatar_url' => $this->profile_picture_url,
            'constituent_type' => $type === null ? null : ['value' => $type->value, 'label' => $type->label()],
            'year_of_graduation' => $this->year_of_graduation,
            'class_label' => $this->year_of_graduation === null ? null : "Class of '".substr((string) $this->year_of_graduation, -2),
            'headline' => self::headlineFor($this->resource),
            'bio' => $this->mentorProfile?->professional_summary
                ?? $this->menteeProfile?->professional_summary
                ?? $this->organisation_description,
            'about' => [
                'department' => $this->department === null ? null : ['uuid' => $this->department->uuid, 'name' => $this->department->name],
                'current_job_title' => $this->position ?? $this->mentorProfile?->current_job_title,
                'current_organisation' => $this->organisation_name ?? $this->mentorProfile?->company,
                'industry' => $this->sector_of_employment ?? $this->sector_of_operation,
            ],
            'skills' => self::skillsFor($this->resource),
            'performance' => $this->performance,
            'mentees' => $this->mentees,
            'mentors' => $this->mentors,
        ];
    }

    /** "Senior Lecturer at UNN": profile position/organisation first, mentor profile as fallback. */
    public static function headlineFor(User $user): ?string
    {
        $title = $user->position ?? $user->mentorProfile?->current_job_title;
        $organisation = $user->organisation_name ?? $user->mentorProfile?->company;

        return match (true) {
            filled($title) && filled($organisation) => $title.' at '.$organisation,
            filled($title) => $title,
            filled($organisation) => $organisation,
            default => null,
        };
    }

    /**
     * Mentor expertise tags and mentee skills, de-duplicated case-insensitively.
     *
     * @return list<string>
     */
    private static function skillsFor(User $user): array
    {
        $skills = [];

        foreach ([...($user->mentorProfile?->expertise_tags ?? []), ...($user->menteeProfile?->skills ?? [])] as $skill) {
            if (is_string($skill) && trim($skill) !== '') {
                $skills[mb_strtolower(trim($skill))] ??= trim($skill);
            }
        }

        return array_values($skills);
    }
}
