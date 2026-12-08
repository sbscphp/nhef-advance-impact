<?php

namespace App\Repositories\Mentorship;

use App\Enums\MentorshipMatchStatusEnum;
use App\Models\MentorshipMatch;
use App\Repositories\Contracts\Mentorship\MentorshipMatchRepositoryInterface;
use Illuminate\Pagination\LengthAwarePaginator;

class MentorshipMatchRepository implements MentorshipMatchRepositoryInterface
{
    public function create(array $data): MentorshipMatch
    {
        return MentorshipMatch::create($data);
    }

    public function findByUuid(string $uuid): ?MentorshipMatch
    {
        return MentorshipMatch::query()
            ->with(['mentorProfile.user', 'menteeProfile.user'])
            ->where('uuid', $uuid)
            ->first();
    }

    public function findActiveForMentee(int $menteeProfileId): ?MentorshipMatch
    {
        return MentorshipMatch::query()
            ->with(['mentorProfile.user', 'menteeProfile.user'])
            ->where('mentee_profile_id', $menteeProfileId)
            ->where('status', MentorshipMatchStatusEnum::ACTIVE->value)
            ->first();
    }

    public function findByUuidForMentee(int $menteeProfileId, string $uuid): ?MentorshipMatch
    {
        return MentorshipMatch::query()
            ->with(['mentorProfile.user', 'menteeProfile.user'])
            ->where('mentee_profile_id', $menteeProfileId)
            ->where('uuid', $uuid)
            ->first();
    }

    public function findActiveForMentorAndMentee(int $mentorProfileId, int $menteeProfileId): ?MentorshipMatch
    {
        return MentorshipMatch::query()
            ->where('mentor_profile_id', $mentorProfileId)
            ->where('mentee_profile_id', $menteeProfileId)
            ->where('status', MentorshipMatchStatusEnum::ACTIVE->value)
            ->first();
    }

    public function update(MentorshipMatch $match, array $data): MentorshipMatch
    {
        $match->forceFill($data)->save();

        return $match;
    }

    public function paginateMenteesOfUser(int $userId, int $perPage): LengthAwarePaginator
    {
        return MentorshipMatch::query()
            ->with(['menteeProfile.user', 'menteeProfile.user.mentorProfile'])
            ->whereHas('mentorProfile', fn ($query) => $query->where('user_id', $userId))
            ->whereHas('menteeProfile.user')
            ->whereIn('status', [MentorshipMatchStatusEnum::ACTIVE->value, MentorshipMatchStatusEnum::COMPLETED->value])
            ->orderByDesc('matched_at')
            ->paginate($perPage);
    }

    public function paginateMentorsOfUser(int $userId, int $perPage): LengthAwarePaginator
    {
        return MentorshipMatch::query()
            ->with('mentorProfile.user')
            ->whereHas('menteeProfile', fn ($query) => $query->where('user_id', $userId))
            ->whereHas('mentorProfile.user')
            ->whereIn('status', [MentorshipMatchStatusEnum::ACTIVE->value, MentorshipMatchStatusEnum::COMPLETED->value])
            ->orderByDesc('matched_at')
            ->paginate($perPage);
    }
}
