<?php

namespace App\Http\Requests\Admin\Settings;

use App\Http\Requests\ApiFormRequest;

class UpdateInstitutionLogoRequest extends ApiFormRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            // Uploaded image file, an existing http(s) URL, a base64/data-URI string, or null to
            // remove (see FileUploadHelper and InstitutionLogoService::update()).
            'logo' => ['sometimes', 'nullable'],
        ];
    }
}
