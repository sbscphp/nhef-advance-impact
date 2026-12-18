<?php

namespace App\Http\Requests\AdvanceBoulevard;

use App\Enums\AdvanceBoulevardInstitutionTypeEnum;
use App\Http\Requests\ApiFormRequest;
use App\Support\InstitutionAcronym;
use Illuminate\Validation\Rule;

class ComplimentaryTrainingInstitutionRequest extends ApiFormRequest
{
    protected function prepareForValidation(): void
    {
        $website = $this->input('website');

        if (is_string($website) && filled($website) && ! str_contains($website, '://')) {
            $this->merge(['website' => 'https://'.trim($website)]);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'institution_uuid' => ['required', 'uuid', Rule::exists('tertiary_institutions', 'uuid')],
            'institution_type' => ['required', Rule::in(AdvanceBoulevardInstitutionTypeEnum::values())],
            'country_uuid' => ['required', 'uuid', Rule::exists('countries', 'uuid')->where('is_active', true)],
            'website' => ['required', 'string', 'url:http,https', 'max:255'],
            'short_name' => ['required', 'string', 'max:'.InstitutionAcronym::MAX_LENGTH, 'regex:'.InstitutionAcronym::PATTERN],
            'head_name' => ['nullable', 'string', 'max:255'],
            'advancement_director_name' => ['nullable', 'string', 'max:255'],
            'position' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'institution_uuid' => 'institution',
            'institution_type' => 'institution type',
            'country_uuid' => 'country',
            'website' => 'institution website',
            'short_name' => 'institution short name',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'website.url' => 'Please enter a valid institution website.',
            'short_name.regex' => 'The institution short name must have at least two letters or numbers.',
        ];
    }
}
