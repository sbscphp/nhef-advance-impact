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

    public function approve(string $uuid): Department;

    /** Deletes the row outright - a rejected name was never a real department. */
    public function reject(string $uuid): void;
}
