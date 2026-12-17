<?php

namespace App\Repositories\User;

use App\Enums\ConstituentStatusEnum;
use App\Enums\EventRegistrationStatusEnum;
use App\Enums\MentorReviewStatusEnum;
use App\Enums\PaymentStatusEnum;
use App\Http\Requests\Concerns\ListingFilterRules;
use App\Models\DonorTier;
use App\Models\Scopes\TenantScope;
use App\Models\User;
use App\Repositories\Contracts\DonorTier\DonorTierRepositoryInterface;
use App\Repositories\Contracts\User\UserRepositoryInterface;
use App\Services\ConstituentManagement\AdminConstituentService;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class UserRepository implements UserRepositoryInterface
{
    private const MAX_EXPORT_ROWS = 5000;

    public function __construct(private readonly DonorTierRepositoryInterface $donorTierRepository) {}

    public function create(array $data): User
    {
        return User::create($data);
    }

    public function findById(int $id): ?User
    {
        return User::find($id);
    }

    public function findByEmail(string $email): ?User
    {
        return User::where('email', $email)->first();
    }

    public function findByUuid(string $uuid): ?User
    {
        return User::where('uuid', $uuid)->first();
    }

    public function update(User $user, array $data): User
    {
        $user->update($data);

        return $user->refresh();
    }

    public function delete(User $user): bool
    {
        return (bool) $user->delete();
    }

    public function all(): Collection
    {
        return User::all();
    }

    public function paginateAlumniSearch(array $filters, int $perPage): LengthAwarePaginator
    {
        $query = User::query()->with('tertiaryInstitution');

        if (! empty($filters['search'])) {
            $search = $filters['search'];
            $query->where(function ($q) use ($search) {
                $q->where('firstname', 'like', '%'.$search.'%')
                    ->orWhere('lastname', 'like', '%'.$search.'%')
                    ->orWhere('email', 'like', '%'.$search.'%')
                    ->orWhere('organisation_name', 'like', '%'.$search.'%');
            });
        }

        if (! empty($filters['exclude_user_id'])) {
            $query->where('id', '!=', $filters['exclude_user_id']);
        }

        ListingFilterRules::applyResolvedDateRange($query, $filters, 'created_at');

        // AlumniSearchRequest defaults sort_by to 'name', so this sortMap branch always runs;
        // the fallback orderBy($defaultColumn) below only matters if called without that default.
        ListingFilterRules::applySort($query, $filters, [
            'name' => fn ($q, string $direction) => $q->orderBy('firstname', $direction)->orderBy('lastname', $direction),
        ], 'firstname', 'asc');

        return $query->paginate($perPage);
    }

    public function emailExists(string $email): bool
    {
        return User::query()->withoutGlobalScope(TenantScope::class)->withTrashed()->where('email', $email)->exists();
    }

    public function paginateForAdmin(array $filters, int $perPage): LengthAwarePaginator
    {
        return $this->adminListQuery($filters)->paginate($perPage);
    }

    public function exportForAdmin(array $filters): array
    {
        $query = $this->adminListQuery($filters);
        $total = (clone $query)->count();
        $truncated = $total > self::MAX_EXPORT_ROWS;
        $rows = $query->limit(self::MAX_EXPORT_ROWS)->get();

        return [$rows, $truncated];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<User>
     */
    private function adminListQuery(array $filters): Builder
    {
        $query = User::query()
            ->with(['tertiaryInstitution', 'department'])
            ->when(
                filled($filters['search'] ?? null),
                fn ($query) => $query->where(function ($query) use ($filters) {
                    $query->where('firstname', 'like', '%'.$filters['search'].'%')
                        ->orWhere('lastname', 'like', '%'.$filters['search'].'%')
                        ->orWhere('email', 'like', '%'.$filters['search'].'%');
                })
            )
            ->when(
                filled($filters['filters']['status'] ?? null),
                fn ($query) => $query->where('status', $filters['filters']['status'])
            )
            ->when(
                filled($filters['filters']['constituent_type'] ?? null),
                fn ($query) => $query->whereIn('constituent_type', (array) $filters['filters']['constituent_type'])
            )
            ->when(
                filled($filters['filters']['tertiary_institution_uuid'] ?? null),
                fn ($query) => $query->whereHas('tertiaryInstitution', fn ($q) => $q->where('uuid', $filters['filters']['tertiary_institution_uuid']))
            )
            ->when(
                filled($filters['filters']['department_uuid'] ?? null),
                fn ($query) => $query->whereHas('department', fn ($q) => $q->where('uuid', $filters['filters']['department_uuid']))
            )
            ->when(
                filled($filters['filters']['graduation_year'] ?? null),
                fn ($query) => $query->where('year_of_graduation', $filters['filters']['graduation_year'])
            );

        $this->applyDonationTotalRange($query, $filters);

        ListingFilterRules::applyResolvedDateRange($query, $filters, 'created_at');

        ListingFilterRules::applySort($query, $filters, [
            'name' => fn ($query, string $direction) => $query->orderBy('firstname', $direction)->orderBy('lastname', $direction),
        ], 'created_at');

        return $query;
    }

    /**
     * Lifetime successful NGN total (non-donors count as 0), matching totalsByUserIds() that
     * feeds the Donor Tier column, so a tier filter returns exactly the rows labelled with it.
     *
     * @param  Builder<User>  $query
     * @param  array<string, mixed>  $filters
     */
    private function applyDonationTotalRange(Builder $query, array $filters): void
    {
        if (($filters['filters']['donation_tier_inactive'] ?? false) === true) {
            $query->whereRaw('1 = 0');

            return;
        }

        $range = $filters['filters']['donation_total_range'] ?? null;
        if (! is_array($range)) {
            return;
        }

        $total = '(SELECT COALESCE(SUM(dp.amount), 0) FROM donation_payments dp WHERE dp.user_id = users.id AND dp.status = ? AND dp.currency = ?)';
        $query->whereRaw($total.' >= ?', [PaymentStatusEnum::SUCCESSFUL->value, 'NGN', $range['min']]);

        if ($range['max'] !== null) {
            $query->whereRaw($total.' < ?', [PaymentStatusEnum::SUCCESSFUL->value, 'NGN', $range['max']]);
        }
    }

    public function countByStatus(?CarbonInterface $start, ?CarbonInterface $end, array $constituentTypes = []): array
    {
        $scoped = fn () => User::query()
            ->when($constituentTypes !== [], fn ($query) => $query->whereIn('constituent_type', $constituentTypes))
            ->when($start !== null, fn ($query) => $query->where('created_at', '>=', $start))
            ->when($end !== null, fn ($query) => $query->where('created_at', '<=', $end));

        return [
            'all' => (int) $scoped()->count(),
            'active' => (int) $scoped()->where('status', ConstituentStatusEnum::ACTIVE->value)->count(),
            'access_revoked' => (int) $scoped()->where('status', ConstituentStatusEnum::ACCESS_REVOKED->value)->count(),
        ];
    }

    public function countVerified(?CarbonInterface $start, ?CarbonInterface $end): int
    {
        return (int) User::query()
            ->when($start !== null, fn ($query) => $query->where('created_at', '>=', $start))
            ->when($end !== null, fn ($query) => $query->where('created_at', '<=', $end))
            ->whereNotNull('email_verified_at')
            ->count();
    }

    public function paginateForSegment(array $filters, int $perPage): LengthAwarePaginator
    {
        return $this->segmentQuery($filters)->with(['tertiaryInstitution', 'department'])->paginate($perPage);
    }

    public function resolveSegmentMembers(array $segment): Collection
    {
        if (! $this->hasSegmentCriteria($segment)) {
            return new Collection;
        }

        return $this->segmentQuery($segment)->select(['id', 'email'])->get();
    }

    public function audienceIds(array $userIds, ?int $tertiaryInstitutionId, ?string $constituentType): array
    {
        return User::query()
            ->whereIn('users.id', $userIds)
            ->when($tertiaryInstitutionId !== null, fn ($query) => $query->where('users.tertiary_institution_id', $tertiaryInstitutionId))
            ->when($constituentType !== null, fn ($query) => $query->where('users.constituent_type', $constituentType))
            ->pluck('users.id')
            ->all();
    }

    public function findManyByUuids(array $uuids): Collection
    {
        if ($uuids === []) {
            return new Collection;
        }

        return User::query()->whereIn('uuid', $uuids)->get();
    }

    public function findManyByEmails(array $emails): Collection
    {
        if ($emails === []) {
            return new Collection;
        }

        return User::query()->whereIn('email', $emails)->get();
    }

    public function paginateForInstitution(int $tertiaryInstitutionId, array $filters, int $perPage): LengthAwarePaginator
    {
        $query = User::query()
            ->with('department')
            ->where('tertiary_institution_id', $tertiaryInstitutionId)
            ->when(
                filled($filters['search'] ?? null),
                fn ($query) => $query->where(function ($query) use ($filters) {
                    $query->where('firstname', 'like', '%'.$filters['search'].'%')
                        ->orWhere('lastname', 'like', '%'.$filters['search'].'%')
                        ->orWhere('email', 'like', '%'.$filters['search'].'%');
                })
            );

        ListingFilterRules::applyResolvedDateRange($query, $filters, 'created_at');

        ListingFilterRules::applySort($query, $filters, [
            'name' => fn ($query, string $direction) => $query->orderBy('firstname', $direction)->orderBy('lastname', $direction),
        ], 'created_at');

        return $query->paginate($perPage);
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function segmentQuery(array $filters): Builder
    {
        // "Send to everyone" bypasses every other criterion outright, rather than being just
        // another `when()` clause - it's meant to mean literally everyone, not "everyone, plus
        // whatever other filters happen to also be set".
        if (self::toBool($filters['all'] ?? false)) {
            return User::query();
        }

        return User::query()
            ->when(
                filled($filters['search'] ?? null),
                fn ($query) => $query->where(function ($query) use ($filters) {
                    $query->where('firstname', 'like', '%'.$filters['search'].'%')
                        ->orWhere('lastname', 'like', '%'.$filters['search'].'%')
                        ->orWhere('email', 'like', '%'.$filters['search'].'%');
                })
            )
            ->when(
                filled($filters['tertiary_institution_uuid'] ?? null),
                fn ($query) => $query->whereHas('tertiaryInstitution', fn ($q) => $q->where('uuid', $filters['tertiary_institution_uuid']))
            )
            ->when(
                filled($filters['department_uuid'] ?? null),
                fn ($query) => $query->whereHas('department', fn ($q) => $q->where('uuid', $filters['department_uuid']))
            )
            ->when(
                filled($filters['graduation_year_from'] ?? null),
                fn ($query) => $query->where('year_of_graduation', '>=', $filters['graduation_year_from'])
            )
            ->when(
                filled($filters['graduation_year_to'] ?? null),
                fn ($query) => $query->where('year_of_graduation', '<=', $filters['graduation_year_to'])
            )
            ->when(
                filled($filters['faculty'] ?? null),
                fn ($query) => $query->whereHas('department', fn ($q) => $q->where('category', $filters['faculty']))
            )
            ->when(
                filled($filters['constituent_type'] ?? null),
                fn ($query) => $query->whereIn('constituent_type', (array) $filters['constituent_type'])
            )
            ->when(
                filled($filters['sector_of_operation'] ?? null),
                fn ($query) => $query->where('sector_of_operation', $filters['sector_of_operation'])
            )
            ->when(
                self::toBool($filters['is_mentor'] ?? false),
                fn ($query) => $query->whereHas('mentorProfile', fn ($q) => $q->where('review_status', MentorReviewStatusEnum::APPROVED->value))
            )
            ->when(
                self::toBool($filters['is_mentee'] ?? false),
                fn ($query) => $query->whereHas('menteeProfile')
            )
            ->when(
                filled($filters['event_uuid'] ?? null),
                fn ($query) => $query->whereHas(
                    'eventRegistrations',
                    fn ($q) => $q->where('status', EventRegistrationStatusEnum::COMPLETED->value)
                        ->whereHas('event', fn ($eq) => $eq->where('uuid', $filters['event_uuid']))
                )
            )
            ->when(
                // Only applied when no specific event_uuid is given - that's the more specific ask.
                empty($filters['event_uuid']) && self::toBool($filters['any_event_registration'] ?? false),
                fn ($query) => $query->whereHas('eventRegistrations', fn ($q) => $q->where('status', EventRegistrationStatusEnum::COMPLETED->value))
            )
            ->when(
                filled($filters['birthday_month_from'] ?? null) && filled($filters['birthday_month_to'] ?? null),
                function ($query) use ($filters) {
                    $from = (int) $filters['birthday_month_from'];
                    $to = (int) $filters['birthday_month_to'];

                    $query->whereNotNull('date_of_birth');

                    // Wraps across the year boundary (e.g. 11 to 1 means Nov, Dec, and Jan).
                    if ($from <= $to) {
                        $query->whereRaw('MONTH(date_of_birth) BETWEEN ? AND ?', [$from, $to]);
                    } else {
                        $query->where(fn ($inner) => $inner
                            ->whereRaw('MONTH(date_of_birth) >= ?', [$from])
                            ->orWhereRaw('MONTH(date_of_birth) <= ?', [$to]));
                    }
                }
            )
            ->when(
                filled($filters['donor_tier_uuid'] ?? null),
                fn ($query) => $this->applyDonorTierFilter($query, $filters['donor_tier_uuid'])
            );
    }

    /**
     * Buckets donors by lifetime successful-donation total against the tier's own ladder (same
     * ladder, same "highest tier whose minimum the total meets" rule as
     * {@see AdminConstituentService::tierForAmount()}), scoped
     * to the tier's own institution via its linked tertiary institution.
     */
    private function applyDonorTierFilter(Builder $query, string $donorTierUuid): Builder
    {
        $tier = $this->donorTierRepository->findByUuid($donorTierUuid);
        if (! $tier instanceof DonorTier) {
            return $query->whereRaw('1 = 0');
        }

        $ladder = $this->donorTierRepository->activeOrderedByThreshold($tier->institution_id);
        $nextTier = $ladder->first(fn (DonorTier $candidate): bool => bccomp((string) $candidate->minimum_amount, (string) $tier->minimum_amount, 2) > 0);

        return $query->whereIn('id', function ($sub) use ($tier, $nextTier) {
            $sub->select('user_id')
                ->from('donation_payments')
                ->where('status', PaymentStatusEnum::SUCCESSFUL->value)
                ->groupBy('user_id')
                ->havingRaw('SUM(amount) >= ?', [$tier->minimum_amount]);

            if ($nextTier instanceof DonorTier) {
                $sub->havingRaw('SUM(amount) < ?', [$nextTier->minimum_amount]);
            }
        });
    }

    /**
     * Query-string/JSON-body booleans arrive as "1"/"0"/"true"/"false" strings as often as real
     * booleans - a strict `=== true` silently treats every string form as falsy (the filter is
     * just ignored, not rejected), so every boolean criterion goes through this instead.
     */
    private static function toBool(mixed $value): bool
    {
        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * @param  array<string, mixed>  $segment
     */
    private function hasSegmentCriteria(array $segment): bool
    {
        return self::toBool($segment['all'] ?? false)
            || filled($segment['tertiary_institution_uuid'] ?? null)
            || filled($segment['department_uuid'] ?? null)
            || filled($segment['graduation_year_from'] ?? null)
            || filled($segment['graduation_year_to'] ?? null)
            || filled($segment['faculty'] ?? null)
            || filled($segment['constituent_type'] ?? null)
            || filled($segment['sector_of_operation'] ?? null)
            || self::toBool($segment['is_mentor'] ?? false)
            || self::toBool($segment['is_mentee'] ?? false)
            || filled($segment['event_uuid'] ?? null)
            || self::toBool($segment['any_event_registration'] ?? false)
            || (filled($segment['birthday_month_from'] ?? null) && filled($segment['birthday_month_to'] ?? null))
            || filled($segment['donor_tier_uuid'] ?? null);
    }

    public function countByConstituentTypeForInstitutions(array $tertiaryInstitutionIds): array
    {
        if ($tertiaryInstitutionIds === []) {
            return [];
        }

        $counts = [];
        foreach ($tertiaryInstitutionIds as $id) {
            $counts[$id] = ['alumni' => 0, 'non_alumni' => 0, 'organization' => 0];
        }

        $rows = User::query()
            ->select('tertiary_institution_id', 'constituent_type', DB::raw('count(*) as total'))
            ->whereIn('tertiary_institution_id', $tertiaryInstitutionIds)
            ->groupBy('tertiary_institution_id', 'constituent_type')
            ->get();

        foreach ($rows as $row) {
            if (isset($counts[$row->tertiary_institution_id][$row->constituent_type])) {
                $counts[$row->tertiary_institution_id][$row->constituent_type] = (int) $row->total;
            }
        }

        return $counts;
    }

    public function countByConstituentType(?CarbonInterface $start, ?CarbonInterface $end): array
    {
        $rows = User::query()
            ->when($start !== null, fn ($query) => $query->where('created_at', '>=', $start))
            ->when($end !== null, fn ($query) => $query->where('created_at', '<=', $end))
            ->groupBy('constituent_type')
            ->selectRaw('constituent_type, count(*) as total')
            ->pluck('total', 'constituent_type');

        return [
            'alumni' => (int) ($rows['alumni'] ?? 0),
            'non_alumni' => (int) ($rows['non_alumni'] ?? 0),
            'organization' => (int) ($rows['organization'] ?? 0),
        ];
    }

    public function rankInstitutionsByConstituents(?CarbonInterface $start, ?CarbonInterface $end, int $limit): array
    {
        return DB::table('users')
            ->join('institutions', 'institutions.tertiary_institution_id', '=', 'users.tertiary_institution_id')
            ->when($start !== null, fn ($query) => $query->where('users.created_at', '>=', $start))
            ->when($end !== null, fn ($query) => $query->where('users.created_at', '<=', $end))
            ->groupBy('institutions.id', 'institutions.uuid', 'institutions.name')
            ->selectRaw("institutions.uuid as institution_uuid, institutions.name as name,
                sum(users.constituent_type = 'alumni') as alumni,
                sum(users.constituent_type = 'non_alumni') as non_alumni,
                sum(users.constituent_type = 'organization') as organization,
                count(*) as total")
            ->orderByDesc('total')
            ->limit($limit)
            ->get()
            ->map(fn ($row): array => [
                'institution_uuid' => (string) $row->institution_uuid,
                'name' => (string) $row->name,
                'alumni' => (int) $row->alumni,
                'non_alumni' => (int) $row->non_alumni,
                'organization' => (int) $row->organization,
                'total' => (int) $row->total,
            ])
            ->all();
    }

    public function countActiveSince(CarbonInterface $since): int
    {
        return (int) User::query()->where('last_active_at', '>=', $since)->count();
    }

    public function countByEngagementBucket(CarbonInterface $windowStart, CarbonInterface $recentlyActiveSince): array
    {
        // Raw subqueries on purpose: a constituent's giving/attendance counts wherever it happened,
        // so the payment/registration tenant scopes must not narrow it. The outer User query keeps
        // its own tenant scope, which is what limits the result to the admin's institution.
        $donated = DB::table('donation_payments')
            ->selectRaw('1')
            ->whereColumn('donation_payments.user_id', 'users.id')
            ->where('donation_payments.status', PaymentStatusEnum::SUCCESSFUL->value)
            ->where('donation_payments.paid_at', '>=', $windowStart);

        $attended = DB::table('event_registrations')
            ->selectRaw('1')
            ->whereColumn('event_registrations.user_id', 'users.id')
            ->where('event_registrations.status', EventRegistrationStatusEnum::COMPLETED->value)
            ->where('event_registrations.completed_at', '>=', $windowStart);

        $signals = User::query()
            ->select('users.last_active_at')
            ->selectRaw('exists('.$donated->toSql().') as donated', $donated->getBindings())
            ->selectRaw('exists('.$attended->toSql().') as attended', $attended->getBindings());

        $row = DB::query()
            ->fromSub($signals, 's')
            ->selectRaw('
                sum(donated + attended + coalesce(last_active_at >= ?, 0) >= 2) as high,
                sum(donated + attended + coalesce(last_active_at >= ?, 0) = 1) as medium,
                sum(donated + attended + coalesce(last_active_at >= ?, 0) = 0 and coalesce(last_active_at >= ?, 0) = 1) as low,
                sum(donated + attended + coalesce(last_active_at >= ?, 0) = 0 and coalesce(last_active_at >= ?, 0) = 0) as inactive
            ', [
                $recentlyActiveSince,
                $recentlyActiveSince,
                $recentlyActiveSince, $windowStart,
                $recentlyActiveSince, $windowStart,
            ])
            ->first();

        return [
            'high' => (int) ($row->high ?? 0),
            'medium' => (int) ($row->medium ?? 0),
            'low' => (int) ($row->low ?? 0),
            'inactive' => (int) ($row->inactive ?? 0),
        ];
    }

    public function dailyOnboardedByConstituentType(CarbonInterface $start, CarbonInterface $end): \Illuminate\Support\Collection
    {
        return User::query()
            ->whereBetween('created_at', [$start, $end])
            ->groupBy('date', 'constituent_type')
            ->selectRaw('DATE(created_at) as date, constituent_type, count(*) as total')
            ->orderBy('date')
            ->get()
            ->map(fn ($row) => (object) [
                'date' => (string) $row->date,
                'constituent_type' => (string) $row->constituent_type,
                'total' => (int) $row->total,
            ]);
    }

    public function searchConstituentOptions(?string $search, int $limit): Collection
    {
        return User::query()
            ->with(['countryOfResidence', 'countryOfOperation'])
            ->when(filled($search), function (Builder $query) use ($search): void {
                $term = '%'.trim((string) $search).'%';
                $query->where(function (Builder $inner) use ($term): void {
                    $inner->where('organisation_name', 'like', $term)
                        ->orWhere('email', 'like', $term)
                        ->orWhereRaw("CONCAT_WS(' ', firstname, lastname) LIKE ?", [$term]);
                });
            })
            ->orderByRaw("COALESCE(NULLIF(organisation_name, ''), CONCAT_WS(' ', firstname, lastname))")
            ->limit($limit)
            ->get();
    }
}
