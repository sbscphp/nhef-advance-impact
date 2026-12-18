<?php

namespace App\Repositories\AdvanceBoulevard;

use App\Models\AdvanceBoulevardTrainingInstitution;
use App\Models\AdvanceBoulevardTrainingRegistration;
use App\Repositories\Contracts\AdvanceBoulevard\ComplimentaryTrainingRepositoryInterface;

class ComplimentaryTrainingRepository implements ComplimentaryTrainingRepositoryInterface
{
    public function findOrCreateInstitution(int $tertiaryInstitutionId, array $data): AdvanceBoulevardTrainingInstitution
    {
        return AdvanceBoulevardTrainingInstitution::query()->firstOrCreate(['tertiary_institution_id' => $tertiaryInstitutionId], $data);
    }

    public function updateInstitution(AdvanceBoulevardTrainingInstitution $institution, array $data): AdvanceBoulevardTrainingInstitution
    {
        $institution->update($data);

        return $institution;
    }

    public function lockInstitutionByCode(string $code): ?AdvanceBoulevardTrainingInstitution
    {
        return AdvanceBoulevardTrainingInstitution::query()->where('code', $code)->lockForUpdate()->first();
    }

    public function countRegistrations(AdvanceBoulevardTrainingInstitution $institution, string $programmeKey): int
    {
        return $institution->registrations()->where('programme_key', $programmeKey)->count();
    }

    public function emailIsRegistered(string $email, string $programmeKey): bool
    {
        return AdvanceBoulevardTrainingRegistration::query()->where('programme_key', $programmeKey)->where('email', $email)->exists();
    }

    public function createRegistration(AdvanceBoulevardTrainingInstitution $institution, array $data): AdvanceBoulevardTrainingRegistration
    {
        return $institution->registrations()->create($data);
    }
}
