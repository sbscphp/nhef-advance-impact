<?php

namespace App\Repositories\Department;

use App\Exceptions\ApiException;
use App\Models\Department;
use App\Repositories\Contracts\Department\DepartmentRepositoryInterface;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;

class DepartmentRepository implements DepartmentRepositoryInterface
{
    public function findByUuid(string $uuid): ?Department
    {
        return Department::query()->where('uuid', $uuid)->first();
    }

    public function paginate(array $filters, int $perPage): LengthAwarePaginator
    {
        return Department::query()
            ->where('is_verified', true)
            ->when(filled($filters['search'] ?? null), fn ($builder) => $builder->where('name', 'like', '%'.$filters['search'].'%'))
            ->orderBy('name')
            ->paginate($perPage);
    }

    public function faculties(): array
    {
        return Department::query()
            ->where('is_verified', true)
            ->whereNotNull('category')
            ->distinct()
            ->orderBy('category')
            ->pluck('category')
            // Stored in capitals; "and" stays lowercase.
            ->map(fn (string $category): string => str_replace(' And ', ' and ', Str::title($category)))
            ->all();
    }

    public function paginatePendingApproval(array $filters, int $perPage): LengthAwarePaginator
    {
        return Department::query()
            ->where('is_verified', false)
            ->when(filled($filters['search'] ?? null), fn ($builder) => $builder->where('name', 'like', '%'.$filters['search'].'%'))
            ->orderBy('created_at')
            ->paginate($perPage);
    }

    public function findOrCreateByName(string $name): Department
    {
        $name = trim($name);

        $existing = Department::query()->whereRaw('LOWER(name) = ?', [strtolower($name)])->first();
        if ($existing instanceof Department) {
            return $existing;
        }

        return Department::create([
            'name' => $name,
            'is_verified' => false,
        ]);
    }

    public function update(string $uuid, array $data): Department
    {
        $department = $this->findByUuid($uuid);
        if (! $department instanceof Department) {
            throw new ApiException('Department not found.', 404);
        }

        $department->update($data);

        return $department;
    }

    public function approve(string $uuid): Department
    {
        $department = $this->findByUuid($uuid);
        if (! $department instanceof Department) {
            throw new ApiException('Department not found.', 404);
        }

        $department->forceFill(['is_verified' => true])->save();

        return $department;
    }

    public function reject(string $uuid): void
    {
        $department = $this->findByUuid($uuid);
        if (! $department instanceof Department) {
            throw new ApiException('Department not found.', 404);
        }

        $department->delete();
    }
}
