<?php

namespace App\Repositories\TertiaryInstitution;

use App\Enums\InstitutionStatusEnum;
use App\Exceptions\ApiException;
use App\Models\TertiaryInstitution;
use App\Repositories\Contracts\TertiaryInstitution\TertiaryInstitutionRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

class TertiaryInstitutionRepository implements TertiaryInstitutionRepositoryInterface
{
    public function findByUuid(string $uuid): ?TertiaryInstitution
    {
        return TertiaryInstitution::query()->where('uuid', $uuid)->first();
    }

    public function paginate(array $filters, int $perPage): LengthAwarePaginator
    {
        return TertiaryInstitution::query()
            ->where('is_verified', true)
            ->when(filled($filters['search'] ?? null), function ($builder) use ($filters) {
                $search = $filters['search'];
                $builder->where(function ($inner) use ($search) {
                    $inner->where('name', 'like', '%'.$search.'%')
                        ->orWhere('abbreviation', 'like', '%'.$search.'%');
                });
            })
            ->when(
                (bool) ($filters['available_only'] ?? false),
                fn ($builder) => $builder->whereNotIn('id', fn ($sub) => $sub->select('tertiary_institution_id')->from('institutions')->whereNotNull('tertiary_institution_id'))
            )
            ->orderBy('name')
            ->paginate($perPage);
    }

    public function listVerified(?string $search): Collection
    {
        return TertiaryInstitution::query()
            ->where('is_verified', true)
            ->when(filled($search), fn ($builder) => $builder->where(fn ($inner) => $inner
                ->where('name', 'like', '%'.$search.'%')
                ->orWhere('abbreviation', 'like', '%'.$search.'%')))
            ->orderBy('name')
            ->get();
    }

    public function paginateOnboarded(array $filters, int $perPage): LengthAwarePaginator
    {
        return TertiaryInstitution::query()
            ->whereIn('id', fn ($sub) => $sub->select('tertiary_institution_id')
                ->from('institutions')
                ->where('status', InstitutionStatusEnum::ACTIVE->value)
                ->whereNotNull('tertiary_institution_id'))
            ->when(filled($filters['search'] ?? null), function ($builder) use ($filters) {
                $search = $filters['search'];
                $builder->where(function ($inner) use ($search) {
                    $inner->where('name', 'like', '%'.$search.'%')
                        ->orWhere('abbreviation', 'like', '%'.$search.'%');
                });
            })
            ->orderBy('name')
            ->paginate($perPage);
    }

    public function paginatePendingApproval(array $filters, int $perPage): LengthAwarePaginator
    {
        return TertiaryInstitution::query()
            ->where('is_verified', false)
            ->when(filled($filters['search'] ?? null), function ($builder) use ($filters) {
                $search = $filters['search'];
                $builder->where(function ($inner) use ($search) {
                    $inner->where('name', 'like', '%'.$search.'%')
                        ->orWhere('abbreviation', 'like', '%'.$search.'%');
                });
            })
            ->orderBy('created_at')
            ->paginate($perPage);
    }

    public function findOrCreateByName(string $name): TertiaryInstitution
    {
        $name = trim($name);

        $existing = TertiaryInstitution::query()->whereRaw('LOWER(name) = ?', [strtolower($name)])->first();
        if ($existing instanceof TertiaryInstitution) {
            return $existing;
        }

        return TertiaryInstitution::create([
            'name' => $name,
            'is_verified' => false,
        ]);
    }

    public function update(string $uuid, array $data): TertiaryInstitution
    {
        $institution = $this->findByUuid($uuid);
        if (! $institution instanceof TertiaryInstitution) {
            throw new ApiException('Institution not found.', 404);
        }

        $institution->update($data);

        return $institution;
    }

    public function approve(string $uuid): TertiaryInstitution
    {
        $institution = $this->findByUuid($uuid);
        if (! $institution instanceof TertiaryInstitution) {
            throw new ApiException('Institution not found.', 404);
        }

        $institution->forceFill(['is_verified' => true])->save();

        return $institution;
    }

    public function reject(string $uuid): void
    {
        $institution = $this->findByUuid($uuid);
        if (! $institution instanceof TertiaryInstitution) {
            throw new ApiException('Institution not found.', 404);
        }

        $institution->delete();
    }
}
