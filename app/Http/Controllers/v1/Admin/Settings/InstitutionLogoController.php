<?php

namespace App\Http\Controllers\v1\Admin\Settings;

use App\Helpers\GeneralHelper;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Settings\UpdateInstitutionLogoRequest;
use App\Models\Admin;
use App\Responser\JsonResponser;
use App\Services\Settings\InstitutionLogoService;
use Illuminate\Http\Request;

class InstitutionLogoController extends Controller
{
    public function __construct(private readonly InstitutionLogoService $institutionLogoService) {}

    public function update(UpdateInstitutionLogoRequest $request)
    {
        try {
            $admin = $this->requireAdmin($request);
            $result = $this->institutionLogoService->update($request->validated('logo'), $admin, $request);

            return JsonResponser::send(false, 'Institution logo updated.', $result);
        } catch (\Throwable $th) {
            return GeneralHelper::handleControllerThrowable($th, 'Admin\Settings\InstitutionLogoController@update');
        }
    }

    private function requireAdmin(Request $request): Admin
    {
        $admin = $request->user();
        if (! $admin instanceof Admin) {
            abort(403, 'Forbidden.');
        }

        return $admin;
    }
}
