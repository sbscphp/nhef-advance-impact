<?php

namespace App\Http\Requests\Admin\Research;

use App\Http\Requests\ApiFormRequest;
use App\Http\Requests\Concerns\ValidatesFileUploads;

class CreateResearchSourceRequest extends ApiFormRequest
{
    use ValidatesFileUploads;

    private const ALLOWED_MIME_TYPES = [
        'application/pdf',
        'application/msword',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'text/plain',
        'image/jpeg', 'image/jpg', 'image/png',
    ];

    private const MAX_BYTES = 10 * 1024 * 1024;

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:1000'],
            'url' => ['required_without:file', 'nullable', 'url', 'max:2048'],
            'file' => ['required_without:url', 'nullable', $this->fileUploadRule(self::ALLOWED_MIME_TYPES, self::MAX_BYTES, 'source file')],
            'evidence_note' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'checked_at' => ['sometimes', 'nullable', 'date', 'before_or_equal:today'],
        ];
    }
}
