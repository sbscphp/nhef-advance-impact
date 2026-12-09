<?php

namespace App\Http\Requests\Admin\ConstituentManagement;

use App\Enums\ConstituentStatusEnum;
use App\Enums\ConstituentTypeEnum;
use App\Enums\EmploymentStatusEnum;
use App\Http\Requests\ApiFormRequest;
use Illuminate\Validation\Rule;

class UpdateConstituentRequest extends ApiFormRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $userUuid = $this->route('uuid');

        return [
            'first_name' => ['sometimes', 'string', 'max:255'],
            'last_name' => ['sometimes', 'string', 'max:255'],
            'middle_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'email' => ['sometimes', 'email', 'max:255', Rule::unique('users', 'email')->ignore($userUuid, 'uuid')],
            'phone_number' => ['sometimes', 'nullable', 'string', 'max:30'],
            'invite_message' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'constituent_type' => ['sometimes', Rule::in(ConstituentTypeEnum::values())],
            'status' => ['sometimes', Rule::in(ConstituentStatusEnum::values())],
            'department_uuid' => ['sometimes', 'nullable', 'uuid', Rule::exists('departments', 'uuid')],
            'year_of_graduation' => ['sometimes', 'nullable', 'integer', 'min:1960', 'max:'.now()->year],

            // Organisation fields (see InviteConstituentRequest's create-time equivalents).
            // Left unconditional here (not `prohibited_unless`/`required_if` on constituent_type
            // like create) - this FormRequest has no way to know the EXISTING record's type when
            // the edit form doesn't resend constituent_type, so these just validate format when
            // present and are otherwise no-ops for a person constituent.
            'organisation_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'organisation_type' => ['sometimes', 'nullable', 'string', 'max:255'],
            'organisation_description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'rc_number' => ['sometimes', 'nullable', 'string', 'max:100'],
            'date_of_incorporation' => ['sometimes', 'nullable', 'date', 'before_or_equal:today'],
            'website' => ['sometimes', 'nullable', 'url', 'max:255'],
            'country_of_operation_uuid' => ['sometimes', 'nullable', 'uuid', Rule::exists('countries', 'uuid')->where('is_active', true)],
            'organisation_size' => ['sometimes', 'nullable', 'string', 'max:100'],
            'sector_of_operation' => ['sometimes', 'nullable', 'string', 'max:255'],
            'engagement_preference' => ['sometimes', 'nullable', 'array'],
            'engagement_preference.*' => ['string', 'max:255'],
            'address' => ['sometimes', 'nullable', 'string', 'max:500'],

            // Non-Alumni fields, same names and formats as CustomerRegisterRequest.
            'gender' => ['sometimes', 'nullable', 'string', 'max:50'],
            'date_of_birth' => ['sometimes', 'nullable', 'date', 'before:today'],
            'country_of_residence_uuid' => ['sometimes', 'nullable', 'uuid', Rule::exists('countries', 'uuid')->where('is_active', true)],
            'employment_status' => ['sometimes', 'nullable', Rule::in(EmploymentStatusEnum::values())],
            'sector_of_employment' => ['sometimes', 'nullable', 'string', 'max:255'],
            'area_of_interest' => ['sometimes', 'nullable', 'array'],
            'area_of_interest.*' => ['string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return array_merge(parent::messages(), [
            'email.unique' => 'A constituent with this email already exists.',
        ]);
    }
}
