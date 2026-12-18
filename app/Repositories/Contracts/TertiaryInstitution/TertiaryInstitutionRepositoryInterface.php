<?php

namespace App\Repositories\Contracts\TertiaryInstitution;

use App\Models\TertiaryInstitution;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

interface TertiaryInstitutionRepositoryInterface
{
    public function findByUuid(string $uuid): ?TertiaryInstitution;

    /**
     * Verified rows only - see TertiaryInstitutionRepository::paginate().
     *
     * @param  array<string, mixed>  $filters
     */
    public function paginate(array $filters, int $perPage): LengthAwarePaginator;

    /**
     * Every verified row, onboarded or not, for Advance Boulevard's training form.
     *
     * @return Collection<int, TertiaryInstitution>
     */
    public function listVerified(?string $search): Collection;

    /**
     * Only universities onboarded as an active institution, for the public signup/profile dropdown.
     *
     * @param  array<string, mixed>  $filters
     */
    public function paginateOnboarded(array $filters, int $perPage): LengthAwarePaginator;

    /**
     * The unverified queue an admin reviews (see approve()/reject()).
     *
     * @param  array<string, mixed>  $filters
     */
    public function paginatePendingApproval(array $filters, int $perPage): LengthAwarePaginator;

    /**
     * Case-insensitive exact match if one exists, otherwise creates a new, unverified row so the
     * name is available for future search/select instead of being lost as a one-off free-text value.
     */
    public function findOrCreateByName(string $name): TertiaryInstitution;

    /**
     * Corrects name/type/state/city/abbreviation - e.g. a spelling fix on an unverified,
     * donor-submitted row. Does not touch `is_verified`; see approve()/reject() for that.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(string $uuid, array $data): TertiaryInstitution;

    public function approve(string $uuid): TertiaryInstitution;

    /** Deletes the row outright - a rejected name was never a real institution. */
    public function reject(string $uuid): void;
}
