<?php

namespace App\Http\Requests\Admin\Research;

use App\Enums\ResearchEntryTypeEnum;
use App\Http\Requests\ApiFormRequest;
use Illuminate\Validation\Rule;

class CreateResearchNoteRequest extends ApiFormRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $followUp = ResearchEntryTypeEnum::FOLLOW_UP->value;

        return [
            'entry_type' => ['required', Rule::in(ResearchEntryTypeEnum::values())],
            'body' => ['required', 'string', 'max:5000'],
            'owner_uuid' => ['required_if:entry_type,'.$followUp, 'nullable', 'uuid', 'exists:admins,uuid'],
            'due_at' => ['required_if:entry_type,'.$followUp, 'nullable', 'date', 'after_or_equal:today'],
        ];
    }
}
