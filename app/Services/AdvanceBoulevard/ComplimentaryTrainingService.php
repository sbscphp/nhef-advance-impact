<?php

namespace App\Services\AdvanceBoulevard;

use App\Enums\AdvanceBoulevardInstitutionTypeEnum;
use App\Enums\AuditActionEnum;
use App\Enums\ModuleEnums;
use App\Enums\UserTypeEnum;
use App\Exceptions\ApiException;
use App\Helpers\GeneralHelper;
use App\Mail\AdvanceBoulevardComplimentaryRegistrationConfirmationMail;
use App\Mail\AdvanceBoulevardComplimentaryRegistrationReceivedMail;
use App\Models\AdvanceBoulevardTrainingInstitution;
use App\Models\AdvanceBoulevardTrainingRegistration;
use App\Models\Country;
use App\Models\TertiaryInstitution;
use App\Repositories\Contracts\AdvanceBoulevard\ComplimentaryTrainingRepositoryInterface;
use App\Repositories\Contracts\Country\CountryRepositoryInterface;
use App\Repositories\Contracts\TertiaryInstitution\TertiaryInstitutionRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class ComplimentaryTrainingService
{
    public function __construct(
        private readonly ComplimentaryTrainingRepositoryInterface $trainingRepository,
        private readonly TertiaryInstitutionRepositoryInterface $tertiaryInstitutionRepository,
        private readonly CountryRepositoryInterface $countryRepository,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function programme(): array
    {
        $date = Carbon::parse($this->setting('date'));

        return [
            'name' => $this->setting('name'),
            'training_date' => $date->toDateString(),
            'training_date_formatted' => $date->format('jS F Y'),
            'registration_fee' => 'COMPLIMENTARY',
            'seats_per_institution' => $this->seatsPerInstitution(),
            'contact_email' => $this->setting('contact_email'),
        ];
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public function institutionTypes(): array
    {
        return array_map(
            fn (AdvanceBoulevardInstitutionTypeEnum $type): array => ['value' => $type->value, 'label' => $type->label()],
            AdvanceBoulevardInstitutionTypeEnum::cases(),
        );
    }

    /**
     * @return Collection<int, TertiaryInstitution>
     */
    public function institutions(?string $search): Collection
    {
        return $this->tertiaryInstitutionRepository->listVerified($search);
    }

    /**
     * @return Collection<int, Country>
     */
    public function countries(): Collection
    {
        return $this->countryRepository->listActive();
    }

    /**
     * The first submission sets the institution's details and code. The form is public, so later ones
     * only fill in blanks and can never overwrite what is there.
     *
     * @param  array<string, mixed>  $payload
     */
    public function confirmInstitution(array $payload, Request $request): AdvanceBoulevardTrainingInstitution
    {
        $tertiaryInstitution = $this->tertiaryInstitutionRepository->findByUuid($payload['institution_uuid'])
            ?? throw new ApiException('Institution not found.', 404);

        $optional = [
            'head_name' => $payload['head_name'] ?? null,
            'advancement_director_name' => $payload['advancement_director_name'] ?? null,
            'submitter_position' => $payload['position'] ?? null,
        ];

        $institution = $this->trainingRepository->findOrCreateInstitution($tertiaryInstitution->id, [
            ...$optional,
            'name' => $tertiaryInstitution->name,
            'institution_type' => $payload['institution_type'],
            'code' => $this->generateCode($payload['short_name']),
            'short_name' => $payload['short_name'],
            'country_id' => $this->countryId($payload['country_uuid']),
            'website' => $payload['website'],
        ]);

        if (! $institution->wasRecentlyCreated) {
            $blanks = array_filter($optional, fn (mixed $value, string $field): bool => filled($value) && blank($institution->{$field}), ARRAY_FILTER_USE_BOTH);

            return $blanks === [] ? $institution : $this->trainingRepository->updateInstitution($institution, $blanks);
        }

        GeneralHelper::storeAuditLog(
            UserTypeEnum::GUEST,
            AuditActionEnum::ADVANCE_BOULEVARD_TRAINING_INSTITUTION_CREATED,
            $request,
            null,
            ['training_institution_uuid' => $institution->uuid, 'code' => $institution->code],
            $institution->name.' was set up for Advance Boulevard complimentary training.',
            AdvanceBoulevardTrainingInstitution::class,
            $institution->uuid,
            ModuleEnums::advance_boulevard,
            201,
        );

        return $institution;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function register(array $payload, Request $request): AdvanceBoulevardTrainingRegistration
    {
        $countryId = $this->countryId($payload['country_uuid']);

        try {
            $registration = DB::transaction(fn (): AdvanceBoulevardTrainingRegistration => $this->reserveSeat($payload, $countryId));
        } catch (UniqueConstraintViolationException) {
            throw $this->alreadyRegistered();
        }

        GeneralHelper::storeAuditLog(
            UserTypeEnum::GUEST,
            AuditActionEnum::ADVANCE_BOULEVARD_TRAINING_REGISTRATION_CREATED,
            $request,
            null,
            ['training_registration_uuid' => $registration->uuid, 'institution_code' => $registration->institution->code],
            $registration->full_name.' registered for Advance Boulevard complimentary training.',
            AdvanceBoulevardTrainingRegistration::class,
            $registration->uuid,
            ModuleEnums::advance_boulevard,
            201,
        );

        $this->send((string) config('mail.advance_boulevard_contact_recipient'), new AdvanceBoulevardComplimentaryRegistrationReceivedMail($registration), $registration, 'notification');
        $this->send($registration->email, new AdvanceBoulevardComplimentaryRegistrationConfirmationMail($registration), $registration, 'confirmation');

        return $registration;
    }

    /**
     * @return array<string, mixed>
     */
    public function institutionPayload(AdvanceBoulevardTrainingInstitution $institution): array
    {
        $total = $this->seatsPerInstitution();
        $taken = $this->trainingRepository->countRegistrations($institution, $this->setting('key'));

        return [
            'name' => $institution->name,
            'short_name' => $institution->short_name,
            'code' => $institution->code,
            'seats_total' => $total,
            'seats_taken' => $taken,
            'seats_remaining' => max(0, $total - $taken),
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function reserveSeat(array $payload, int $countryId): AdvanceBoulevardTrainingRegistration
    {
        $programmeKey = $this->setting('key');
        $institution = $this->trainingRepository->lockInstitutionByCode($payload['institution_code'])
            ?? throw new ApiException('Institution code not found.', 404);

        if ($this->trainingRepository->emailIsRegistered($payload['email'], $programmeKey)) {
            throw $this->alreadyRegistered();
        }

        $seats = $this->seatsPerInstitution();
        if ($this->trainingRepository->countRegistrations($institution, $programmeKey) >= $seats) {
            throw new ApiException("All {$seats} complimentary seats for {$institution->name} have been taken.", 422);
        }

        $registration = $this->trainingRepository->createRegistration($institution, [
            'programme_key' => $programmeKey,
            'programme_name' => $this->setting('name'),
            'training_date' => $this->setting('date'),
            'full_name' => $payload['full_name'],
            'job_title' => $payload['job_title'],
            'department' => $payload['department'],
            'email' => $payload['email'],
            'phone' => $payload['phone'],
            'country_id' => $countryId,
            'email_opt_in' => $payload['email_opt_in'] ?? false,
            'whatsapp_opt_in' => $payload['whatsapp_opt_in'] ?? false,
        ]);

        return $registration->setRelation('institution', $institution);
    }

    private function alreadyRegistered(): ApiException
    {
        return new ApiException('This email address is already registered for this training.', 422);
    }

    /** For example UL-BIA-9FBBE494E4. */
    private function generateCode(string $shortName): string
    {
        $prefix = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $shortName));

        return $prefix.'-BIA-'.strtoupper(bin2hex(random_bytes(5)));
    }

    private function countryId(string $uuid): int
    {
        return $this->countryRepository->findByUuid($uuid)?->id ?? throw new ApiException('Country not found.', 404);
    }

    private function seatsPerInstitution(): int
    {
        return (int) $this->setting('seats_per_institution');
    }

    private function setting(string $key): string
    {
        return (string) config('advance_boulevard.complimentary_training.'.$key);
    }

    /** A mail failure must not fail the registration, which is already saved. */
    private function send(string $to, Mailable $mail, AdvanceBoulevardTrainingRegistration $registration, string $kind): void
    {
        try {
            Mail::to($to)->send($mail);
        } catch (\Throwable $th) {
            Log::warning("Advance Boulevard complimentary training {$kind} email failed.", [
                'training_registration_uuid' => $registration->uuid,
                'error' => $th->getMessage(),
            ]);
        }
    }
}
