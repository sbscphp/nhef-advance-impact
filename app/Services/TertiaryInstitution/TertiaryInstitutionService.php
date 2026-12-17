<?php

namespace App\Services\TertiaryInstitution;

use App\Enums\AuditActionEnum;
use App\Enums\ModuleEnums;
use App\Enums\UserTypeEnum;
use App\Helpers\GeneralHelper;
use App\Models\Admin;
use App\Models\TertiaryInstitution;
use App\Repositories\Contracts\TertiaryInstitution\TertiaryInstitutionRepositoryInterface;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class TertiaryInstitutionService
{
    public function __construct(private readonly TertiaryInstitutionRepositoryInterface $institutionRepository) {}

    /**
     * @param  array<string, mixed>  $filters
     */
    public function paginatePendingApproval(array $filters, int $perPage): LengthAwarePaginator
    {
        return $this->institutionRepository->paginatePendingApproval($filters, $perPage);
    }

    /**
     * Corrects name/type/state/city/abbreviation - e.g. a spelling fix on an unverified,
     * donor-submitted row.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(string $uuid, array $data, Admin $actor, Request $request): TertiaryInstitution
    {
        $institution = $this->institutionRepository->update($uuid, $data);

        GeneralHelper::storeAuditLog(
            UserTypeEnum::ADMIN,
            AuditActionEnum::TERTIARY_INSTITUTION_UPDATED,
            $request,
            $actor->uuid,
            ['institution_uuid' => $institution->uuid, 'name' => $institution->name],
            $actor->displayName().' updated a tertiary institution: '.$institution->name.'.',
            TertiaryInstitution::class,
            $institution->uuid,
            ModuleEnums::tertiary_institution,
            200,
        );

        return $institution;
    }

    public function approve(string $uuid, Admin $actor, Request $request): TertiaryInstitution
    {
        $institution = $this->institutionRepository->approve($uuid);

        GeneralHelper::storeAuditLog(
            UserTypeEnum::ADMIN,
            AuditActionEnum::TERTIARY_INSTITUTION_APPROVED,
            $request,
            $actor->uuid,
            ['institution_uuid' => $institution->uuid, 'name' => $institution->name],
            $actor->displayName().' approved a tertiary institution: '.$institution->name.'.',
            TertiaryInstitution::class,
            $institution->uuid,
            ModuleEnums::tertiary_institution,
            200,
        );

        return $institution;
    }

    public function reject(string $uuid, Admin $actor, Request $request): void
    {
        $institution = $this->institutionRepository->findByUuid($uuid);
        $name = $institution?->name ?? $uuid;

        $this->institutionRepository->reject($uuid);

        GeneralHelper::storeAuditLog(
            UserTypeEnum::ADMIN,
            AuditActionEnum::TERTIARY_INSTITUTION_REJECTED,
            $request,
            $actor->uuid,
            ['institution_uuid' => $uuid, 'name' => $name],
            $actor->displayName().' rejected a tertiary institution: '.$name.'.',
            TertiaryInstitution::class,
            $uuid,
            ModuleEnums::tertiary_institution,
            200,
        );
    }
}
