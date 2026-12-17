<?php

namespace App\Services\Settings;

use App\Enums\AuditActionEnum;
use App\Enums\ModuleEnums;
use App\Enums\UserTypeEnum;
use App\Exceptions\ApiException;
use App\Helpers\FileUploadHelper;
use App\Helpers\GeneralHelper;
use App\Models\Admin;
use App\Models\TertiaryInstitution;
use App\Repositories\Contracts\TertiaryInstitution\TertiaryInstitutionRepositoryInterface;
use Illuminate\Http\Request;

/**
 * Lets an Institution Admin upload a logo for their own institution. The logo itself lives on
 * the shared `tertiary_institutions` reference row (see TertiaryInstitution::logoUrl() and the
 * 2026-10-23 decision to consolidate institution logos there), not on `institutions` - so this
 * is a write to data every donor who selected that same tertiary institution also sees, not a
 * private setting. Kept as its own endpoint rather than folded into personal profile update,
 * same split as WelcomeMessageController/Service for institution-level vs personal settings.
 */
class InstitutionLogoService
{
    public function __construct(private readonly TertiaryInstitutionRepositoryInterface $institutionRepository) {}

    /**
     * @param  array<string, mixed>  $payload
     * @return array{logo_url: ?string}
     */
    public function update(array $payload, Admin $actor, Request $request): array
    {
        $institution = $actor->institution;
        if ($institution === null) {
            throw new ApiException('Your admin account has no institution to update a logo for.', 422);
        }

        $tertiaryInstitution = $institution->tertiaryInstitution;
        if (! $tertiaryInstitution instanceof TertiaryInstitution) {
            throw new ApiException('Your institution is not linked to a tertiary institution record.', 422);
        }

        $logoFilePath = FileUploadHelper::smartSingleFileUpload($payload['logo'] ?? null, 'institutions/logos');
        $updated = $this->institutionRepository->update($tertiaryInstitution->uuid, ['logo_file_path' => $logoFilePath]);

        GeneralHelper::storeAuditLog(
            UserTypeEnum::ADMIN,
            AuditActionEnum::TERTIARY_INSTITUTION_LOGO_UPDATED,
            $request,
            $actor->uuid,
            ['institution_uuid' => $institution->uuid, 'tertiary_institution_uuid' => $updated->uuid],
            $actor->displayName().' updated the institution logo for '.$updated->name.'.',
            TertiaryInstitution::class,
            $updated->uuid,
            ModuleEnums::dashboard,
            200,
        );

        return ['logo_url' => $updated->logoUrl()];
    }
}
