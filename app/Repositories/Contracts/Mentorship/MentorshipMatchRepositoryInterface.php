<?php

namespace App\Repositories\Contracts\Mentorship;

use App\Models\MentorshipMatch;
use Illuminate\Pagination\LengthAwarePaginator;

interface MentorshipMatchRepositoryInterface
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): MentorshipMatch;

    public function findByUuid(string $uuid): ?MentorshipMatch;

    public function findActiveForMentee(int $menteeProfileId): ?MentorshipMatch;

    public function findByUuidForMentee(int $menteeProfileId, string $uuid): ?MentorshipMatch;

    public function findActiveForMentorAndMentee(int $mentorProfileId, int $menteeProfileId): ?MentorshipMatch;

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(MentorshipMatch $match, array $data): MentorshipMatch;

    /** Active and completed matches where the user is the mentor, newest first, mentee user loaded. */
    public function paginateMenteesOfUser(int $userId, int $perPage): LengthAwarePaginator;

    /** Active and completed matches where the user is the mentee, newest first, mentor user loaded. */
    public function paginateMentorsOfUser(int $userId, int $perPage): LengthAwarePaginator;
}
