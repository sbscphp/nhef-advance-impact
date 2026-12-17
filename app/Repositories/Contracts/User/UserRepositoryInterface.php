<?php

namespace App\Repositories\Contracts\User;

use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

interface UserRepositoryInterface
{
    public function create(array $data): User;

    public function findById(int $id): ?User;

    public function findByEmail(string $email): ?User;

    public function findByUuid(string $uuid): ?User;

    public function update(User $user, array $data): User;

    public function delete(User $user): bool;

    /**
     * Admin usage only.
     */
    public function all(): Collection;

    /**
     * Alumni matching by name, email, or organisation. Pass `exclude_user_id` to omit the
     * viewer from their own results.
     *
     * @param  array<string, mixed>  $filters
     */
    public function paginateAlumniSearch(array $filters, int $perPage): LengthAwarePaginator;

    public function emailExists(string $email): bool;

    /**
     * @param  array<string, mixed>  $filters
     */
    public function paginateForAdmin(array $filters, int $perPage): LengthAwarePaginator;

    /**
     * @param  list<string>  $constituentTypes  empty means every type
     * @return array{all: int, active: int, access_revoked: int}
     */
    public function countByStatus(?CarbonInterface $start, ?CarbonInterface $end, array $constituentTypes = []): array;

    public function countVerified(?CarbonInterface $start, ?CarbonInterface $end): int;

    /**
     * Same filters as {@see self::paginateForAdmin()} but capped instead of paginated, for
     * CSV/PDF export of the Alumni Management list.
     *
     * @param  array<string, mixed>  $filters
     * @return array{0: Collection<int, User>, 1: bool}
     */
    public function exportForAdmin(array $filters): array;

    /**
     * Constituent picker for Communications: search plus tertiary institution/department/
     * graduation-year segmentation, all optional and AND'd together.
     *
     * @param  array<string, mixed>  $filters
     */
    public function paginateForSegment(array $filters, int $perPage): LengthAwarePaginator;

    /**
     * Every user matching the given segment criteria, unpaginated, for resolving a mail's
     * recipient list. Only `id` and `email` are selected.
     *
     * @param  array<string, mixed>  $segment
     * @return Collection<int, User>
     */
    public function resolveSegmentMembers(array $segment): Collection;

    /**
     * @param  list<string>  $uuids
     * @return Collection<int, User>
     */
    public function findManyByUuids(array $uuids): Collection;

    /**
     * The subset of $userIds visible to the caller that fall in a networking channel's audience:
     * optionally one tertiary institution and/or one constituent type.
     *
     * @param  list<int>  $userIds
     * @return list<int>
     */
    public function audienceIds(array $userIds, ?int $tertiaryInstitutionId, ?string $constituentType): array;

    /**
     * @param  list<string>  $emails
     * @return Collection<int, User>
     */
    public function findManyByEmails(array $emails): Collection;

    /**
     * Alumni belonging to one tertiary institution, matched by `users.tertiary_institution_id`.
     *
     * @param  array<string, mixed>  $filters
     */
    public function paginateForInstitution(int $tertiaryInstitutionId, array $filters, int $perPage): LengthAwarePaginator;

    /**
     * Headcount per constituent type for each tertiary institution, for the institution list.
     *
     * @param  list<int>  $tertiaryInstitutionIds
     * @return array<int, array{alumni: int, non_alumni: int, organization: int}>
     */
    public function countByConstituentTypeForInstitutions(array $tertiaryInstitutionIds): array;

    /**
     * Headcount per constituent type, optionally limited to accounts created in the window.
     *
     * @return array{alumni: int, non_alumni: int, organization: int}
     */
    public function countByConstituentType(?CarbonInterface $start, ?CarbonInterface $end): array;

    /**
     * Institutions ranked by total constituents, with the per-type split, for the dashboard ranking table.
     *
     * @return list<array{institution_uuid: string, name: string, alumni: int, non_alumni: int, organization: int, total: int}>
     */
    public function rankInstitutionsByConstituents(?CarbonInterface $start, ?CarbonInterface $end, int $limit): array;

    /**
     * Count of constituents whose `last_active_at` falls on/after $since; feeds the institution
     * admin dashboard's "X% active last 30 days" figure.
     */
    public function countActiveSince(CarbonInterface $since): int;

    /**
     * Constituents bucketed by engagement: signals are a successful donation and a completed event
     * registration since $windowStart, plus platform activity since $recentlyActiveSince.
     * High = 2+ signals, Medium = 1, Low = none but active since $windowStart, Inactive = the rest.
     *
     * @return array{high: int, medium: int, low: int, inactive: int}
     */
    public function countByEngagementBucket(CarbonInterface $windowStart, CarbonInterface $recentlyActiveSince): array;

    /**
     * Daily count of new accounts by constituent_type within the window; feeds the dashboard's
     * Alumni Intelligence "New Alumni Onboarded" trend chart.
     *
     * @return \Illuminate\Support\Collection<int, object{date: string, constituent_type: string, total: int}>
     */
    public function dailyOnboardedByConstituentType(CarbonInterface $start, CarbonInterface $end): \Illuminate\Support\Collection;

    /**
     * Constituents of every type matching a name, organisation or email search, for lookup dropdowns.
     *
     * @return Collection<int, User>
     */
    public function searchConstituentOptions(?string $search, int $limit): Collection;
}
