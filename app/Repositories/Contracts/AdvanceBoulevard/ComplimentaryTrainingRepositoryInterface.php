<?php

namespace App\Repositories\Contracts\AdvanceBoulevard;

use App\Models\AdvanceBoulevardTrainingInstitution;
use App\Models\AdvanceBoulevardTrainingRegistration;

interface ComplimentaryTrainingRepositoryInterface
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function findOrCreateInstitution(int $tertiaryInstitutionId, array $data): AdvanceBoulevardTrainingInstitution;

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateInstitution(AdvanceBoulevardTrainingInstitution $institution, array $data): AdvanceBoulevardTrainingInstitution;

    /** Must run inside a transaction: the row lock stops two nominees taking the last seat together. */
    public function lockInstitutionByCode(string $code): ?AdvanceBoulevardTrainingInstitution;

    public function countRegistrations(AdvanceBoulevardTrainingInstitution $institution, string $programmeKey): int;

    public function emailIsRegistered(string $email, string $programmeKey): bool;

    /**
     * @param  array<string, mixed>  $data
     */
    public function createRegistration(AdvanceBoulevardTrainingInstitution $institution, array $data): AdvanceBoulevardTrainingRegistration;
}
