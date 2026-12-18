<?php

namespace App\Http\Requests\AdvanceBoulevard;

use App\Http\Requests\ApiFormRequest;
use Illuminate\Validation\Rule;

class ComplimentaryTrainingRegistrationRequest extends ApiFormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => strtolower(trim($this->input('email')))]);
        }

        if (is_string($this->input('institution_code'))) {
            $this->merge(['institution_code' => strtoupper(trim($this->input('institution_code')))]);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'institution_code' => ['required', 'string', Rule::exists('advance_boulevard_training_institutions', 'code')],
            'full_name' => ['required', 'string', 'max:255'],
            'job_title' => ['required', 'string', 'max:255'],
            'department' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['required', 'string', 'max:30', 'regex:/^\+?[0-9 ()\-]{7,}$/'],
            'country_uuid' => ['required', 'uuid', Rule::exists('countries', 'uuid')->where('is_active', true)],
            'confirm_nominee' => ['required', 'accepted'],
            'email_opt_in' => ['sometimes', 'boolean'],
            'whatsapp_opt_in' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'institution_code' => 'institution code',
            'full_name' => 'participant full name',
            'job_title' => 'job title',
            'department' => 'department / office',
            'phone' => 'phone / WhatsApp number',
            'country_uuid' => 'country',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $confirm = 'Please confirm that you are registering as one of your institution\'s nominated complimentary participants.';

        return [
            ...parent::messages(),
            'phone.regex' => 'Please enter a valid phone / WhatsApp number.',
            'confirm_nominee.required' => $confirm,
            'confirm_nominee.accepted' => $confirm,
        ];
    }
}
