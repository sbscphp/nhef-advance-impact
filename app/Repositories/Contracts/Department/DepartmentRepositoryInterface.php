<?php

namespace App\Repositories\Contracts\Department;

use App\Models\Department;
use Illuminate\Pagination\LengthAwarePaginator;

interface DepartmentRepositoryInterface
{
    public function findByUuid(string $uuid): ?Department;

    /**
     * Verified rows only - see DepartmentRepository::paginate().
     *
     * @param  array<string, mixed>  $filters
     */
    public function paginate(array $filters, int $perPage): LengthAwarePaginator;

    /**
     * Distinct faculty names (Department.category) across verified departments, A to Z.
     *
     * @return list<string>
     */
    public function faculties(): array;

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
    public function findOrCreateByName(string $name): Department;

    /**
     * Corrects name/category - e.g. a spelling fix on an unverified, donor-submitted row.
     * Does not touch `is_verified`; see approve()/reject() for that.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(string $uuid, array $data): Department;

    public function approve(string $uuid): Department;

    /** Deletes the row outright - a rejected name was never a real department. */
    public function reject(string $uuid): void;
}
