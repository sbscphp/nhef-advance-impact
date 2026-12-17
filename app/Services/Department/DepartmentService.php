<?php

namespace App\Services\Department;

use App\Enums\AuditActionEnum;
use App\Enums\ModuleEnums;
use App\Enums\UserTypeEnum;
use App\Helpers\GeneralHelper;
use App\Models\Admin;
use App\Models\Department;
use App\Repositories\Contracts\Department\DepartmentRepositoryInterface;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class DepartmentService
{
    public function __construct(private readonly DepartmentRepositoryInterface $departmentRepository) {}

    /**
     * @param  array<string, mixed>  $filters
     */
    public function paginatePendingApproval(array $filters, int $perPage): LengthAwarePaginator
    {
        return $this->departmentRepository->paginatePendingApproval($filters, $perPage);
    }

    /**
     * Corrects name/category - e.g. a spelling fix on an unverified, donor-submitted row.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(string $uuid, array $data, Admin $actor, Request $request): Department
    {
        $department = $this->departmentRepository->update($uuid, $data);

        GeneralHelper::storeAuditLog(
            UserTypeEnum::ADMIN,
            AuditActionEnum::DEPARTMENT_UPDATED,
            $request,
            $actor->uuid,
            ['department_uuid' => $department->uuid, 'name' => $department->name],
            $actor->displayName().' updated a department: '.$department->name.'.',
            Department::class,
            $department->uuid,
            ModuleEnums::department,
            200,
        );

        return $department;
    }

    public function approve(string $uuid, Admin $actor, Request $request): Department
    {
        $department = $this->departmentRepository->approve($uuid);

        GeneralHelper::storeAuditLog(
            UserTypeEnum::ADMIN,
            AuditActionEnum::DEPARTMENT_APPROVED,
            $request,
            $actor->uuid,
            ['department_uuid' => $department->uuid, 'name' => $department->name],
            $actor->displayName().' approved a department: '.$department->name.'.',
            Department::class,
            $department->uuid,
            ModuleEnums::department,
            200,
        );

        return $department;
    }

    public function reject(string $uuid, Admin $actor, Request $request): void
    {
        $department = $this->departmentRepository->findByUuid($uuid);
        $name = $department?->name ?? $uuid;

        $this->departmentRepository->reject($uuid);

        GeneralHelper::storeAuditLog(
            UserTypeEnum::ADMIN,
            AuditActionEnum::DEPARTMENT_REJECTED,
            $request,
            $actor->uuid,
            ['department_uuid' => $uuid, 'name' => $name],
            $actor->displayName().' rejected a department: '.$name.'.',
            Department::class,
            $uuid,
            ModuleEnums::department,
            200,
        );
    }
}
