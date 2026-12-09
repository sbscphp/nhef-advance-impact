<?php

namespace App\Http\Requests\AdvanceBoulevard;

use App\Enums\AdvanceBoulevardTrainingOptionEnum;
use App\Http\Requests\ApiFormRequest;
use Illuminate\Validation\Rule;

class TrainingBookingRequest extends ApiFormRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'training' => ['nullable', 'string', 'max:255'],
            'firstname' => ['required', 'string', 'max:255'],
            'lastname' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['required', 'string', 'max:30'],
            'address' => ['required', 'string', 'max:500'],
            'company_name' => ['required', 'string', 'max:255'],
            'position' => ['required', 'string', 'max:255'],
            'training_option' => ['required', Rule::in(AdvanceBoulevardTrainingOptionEnum::values())],
            'id_document' => ['nullable', 'file', 'mimes:jpeg,jpg,png', 'max:10240'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'training_option' => 'training option',
            'company_name' => 'company name',
            'id_document' => 'ID',
        ];
    }
}
