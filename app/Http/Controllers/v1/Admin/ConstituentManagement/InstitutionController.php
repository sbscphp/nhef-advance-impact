<?php

namespace App\Http\Controllers\v1\Admin\ConstituentManagement;

use App\Enums\ModuleEnums;
use App\Helpers\GeneralHelper;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ConstituentManagement\AddInstitutionOfficerRequest;
use App\Http\Requests\Admin\ConstituentManagement\InstitutionAdminListRequest;
use App\Http\Requests\Admin\ConstituentManagement\InstitutionAlumniListRequest;
use App\Http\Requests\Admin\ConstituentManagement\InstitutionCampaignListRequest;
use App\Http\Requests\Admin\ConstituentManagement\InstitutionListRequest;
use App\Http\Requests\Admin\ConstituentManagement\InviteInstitutionRequest;
use App\Http\Requests\Admin\ConstituentManagement\TertiaryInstitutionOptionListRequest;
use App\Http\Requests\Admin\ConstituentManagement\UpdateInstitutionModulesRequest;
use App\Http\Requests\Admin\ConstituentManagement\UpdateInstitutionOfficerRequest;
use App\Http\Requests\Admin\ConstituentManagement\UpdateInstitutionRequest;
use App\Http\Requests\Admin\DateRangeStatsRequest;
use App\Http\Requests\Concerns\ListingFilterRules;
use App\Http\Resources\Admin\AdminListResource;
use App\Http\Resources\Admin\ConstituentManagement\InstitutionAdminResource;
use App\Http\Resources\Admin\ConstituentManagement\InstitutionAlumniResource;
use App\Http\Resources\Admin\ConstituentManagement\InstitutionCampaignResource;
use App\Http\Resources\Admin\ConstituentManagement\InstitutionDetailResource;
use App\Http\Resources\Admin\ConstituentManagement\InstitutionOfficerResource;
use App\Http\Resources\Admin\ConstituentManagement\TertiaryInstitutionOptionResource;
use App\Models\Admin;
use App\Models\Institution;
use App\Responser\JsonResponser;
use App\Services\ConstituentManagement\AdminInstitutionService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InstitutionController extends Controller
{
    public function __construct(private readonly AdminInstitutionService $institutionService) {}

    public function store(InviteInstitutionRequest $request)
    {
        try {
            $admin = $this->requireAdmin($request);
            $institution = $this->institutionService->invite($request->validated(), $admin, $request);

            return JsonResponser::send(false, 'Institution invited successfully.', InstitutionDetailResource::make($institution)->resolve(), 201);
        } catch (\Throwable $th) {
            return GeneralHelper::handleControllerThrowable($th, 'Admin\ConstituentManagement\InstitutionController@store');
        }
    }

    public function index(InstitutionListRequest $request)
    {
        try {
            $paginator = $this->institutionService->paginateForAdmin($request->validated());

            return JsonResponser::send(false, 'Institutions retrieved.', $this->paginatedPayload($paginator, InstitutionAdminResource::class));
        } catch (\Throwable $th) {
            return GeneralHelper::handleControllerThrowable($th, 'Admin\ConstituentManagement\InstitutionController@index');
        }
    }

    public function tertiaryOptions(TertiaryInstitutionOptionListRequest $request)
    {
        try {
            $paginator = $this->institutionService->tertiaryOptions($request->validated());

            return JsonResponser::send(false, 'Tertiary institutions retrieved.', $this->paginatedPayload($paginator, TertiaryInstitutionOptionResource::class));
        } catch (\Throwable $th) {
            return GeneralHelper::handleControllerThrowable($th, 'Admin\ConstituentManagement\InstitutionController@tertiaryOptions');
        }
    }

    /**
     * The "System Access Allowable" checklist options for the Invite Institution screen (and for
     * updating an existing institution's grant via updateModules()). `gateable: false` entries are
     * always granted regardless of the checklist - EnsureInstitutionModuleGranted never checks
     * them - so the frontend should show those as always-on, not an interactive checkbox.
     */
    public function moduleOptions()
    {
        try {
            $gateable = ModuleEnums::institutionGateableModuleKeys();
            $options = array_map(fn (string $key): array => [
                'value' => $key,
                'label' => ModuleEnums::from($key)->label(),
                'gateable' => in_array($key, $gateable, true),
            ], ModuleEnums::institutionModuleKeys());

            return JsonResponser::send(false, 'Module options retrieved.', $options);
        } catch (\Throwable $th) {
            return GeneralHelper::handleControllerThrowable($th, 'Admin\ConstituentManagement\InstitutionController@moduleOptions');
        }
    }

    public function overview(DateRangeStatsRequest $request)
    {
        try {
            $window = ListingFilterRules::resolveDateWindow($request->validated());
            $overview = $this->institutionService->overview($window['start'], $window['end']);

            return JsonResponser::send(false, 'Institution overview retrieved.', $overview);
        } catch (\Throwable $th) {
            return GeneralHelper::handleControllerThrowable($th, 'Admin\ConstituentManagement\InstitutionController@overview');
        }
    }

    public function show(string $uuid)
    {
        try {
            $institution = $this->institutionService->showForAdmin($uuid);

            return JsonResponser::send(false, 'Institution retrieved.', InstitutionDetailResource::make($institution)->resolve());
        } catch (\Throwable $th) {
            return GeneralHelper::handleControllerThrowable($th, 'Admin\ConstituentManagement\InstitutionController@show');
        }
    }

    public function update(UpdateInstitutionRequest $request, string $uuid)
    {
        try {
            $admin = $this->requireAdmin($request);
            $institution = $this->institutionService->update($uuid, $request->validated(), $admin, $request);

            return JsonResponser::send(false, 'Institution updated.', InstitutionDetailResource::make($institution)->resolve());
        } catch (\Throwable $th) {
            return GeneralHelper::handleControllerThrowable($th, 'Admin\ConstituentManagement\InstitutionController@update');
        }
    }

    public function revoke(Request $request, string $uuid)
    {
        try {
            $admin = $this->requireAdmin($request);
            $institution = $this->institutionService->revokeAccess($uuid, $admin, $request);

            return JsonResponser::send(false, 'Institution access revoked.', InstitutionDetailResource::make($institution)->resolve());
        } catch (\Throwable $th) {
            return GeneralHelper::handleControllerThrowable($th, 'Admin\ConstituentManagement\InstitutionController@revoke');
        }
    }

    public function reactivate(Request $request, string $uuid)
    {
        try {
            $admin = $this->requireAdmin($request);
            $institution = $this->institutionService->reactivateAccess($uuid, $admin, $request);

            return JsonResponser::send(false, 'Institution access reactivated.', InstitutionDetailResource::make($institution)->resolve());
        } catch (\Throwable $th) {
            return GeneralHelper::handleControllerThrowable($th, 'Admin\ConstituentManagement\InstitutionController@reactivate');
        }
    }

    public function resendInvite(Request $request, string $uuid)
    {
        try {
            $admin = $this->requireAdmin($request);
            $institution = $this->institutionService->resendInvite($uuid, $admin, $request);

            return JsonResponser::send(false, 'Onboarding invite resent.', InstitutionDetailResource::make($institution)->resolve());
        } catch (\Throwable $th) {
            return GeneralHelper::handleControllerThrowable($th, 'Admin\ConstituentManagement\InstitutionController@resendInvite');
        }
    }

    public function alumni(InstitutionAlumniListRequest $request, string $uuid)
    {
        try {
            $institution = $this->institutionService->findForAdmin($uuid);

            if ($request->validated('export') === 'csv') {
                return $this->respondAlumniCsv($institution, $request->validated());
            }

            $paginator = $this->institutionService->paginateAlumni($institution, $request->validated());

            return JsonResponser::send(false, 'Institution alumni retrieved.', $this->paginatedPayload($paginator, InstitutionAlumniResource::class));
        } catch (\Throwable $th) {
            return GeneralHelper::handleControllerThrowable($th, 'Admin\ConstituentManagement\InstitutionController@alumni');
        }
    }

    public function campaigns(InstitutionCampaignListRequest $request, string $uuid)
    {
        try {
            $institution = $this->institutionService->findForAdmin($uuid);
            $paginator = $this->institutionService->paginateCampaigns($institution, $request->validated());

            return JsonResponser::send(false, 'Institution campaigns retrieved.', $this->paginatedPayload($paginator, InstitutionCampaignResource::class));
        } catch (\Throwable $th) {
            return GeneralHelper::handleControllerThrowable($th, 'Admin\ConstituentManagement\InstitutionController@campaigns');
        }
    }

    public function updateModules(UpdateInstitutionModulesRequest $request, string $uuid)
    {
        try {
            $admin = $this->requireAdmin($request);
            $institution = $this->institutionService->updateModules($uuid, $request->validated('modules'), $admin, $request);

            return JsonResponser::send(false, 'Institution modules updated.', InstitutionDetailResource::make($institution)->resolve());
        } catch (\Throwable $th) {
            return GeneralHelper::handleControllerThrowable($th, 'Admin\ConstituentManagement\InstitutionController@updateModules');
        }
    }

    public function addOfficer(AddInstitutionOfficerRequest $request, string $uuid)
    {
        try {
            $admin = $this->requireAdmin($request);
            $officer = $this->institutionService->addOfficer($uuid, $request->validated(), $admin, $request);

            return JsonResponser::send(false, 'Officer added.', InstitutionOfficerResource::make($officer)->resolve(), 201);
        } catch (\Throwable $th) {
            return GeneralHelper::handleControllerThrowable($th, 'Admin\ConstituentManagement\InstitutionController@addOfficer');
        }
    }

    public function updateOfficer(UpdateInstitutionOfficerRequest $request, string $uuid, string $officerUuid)
    {
        try {
            $admin = $this->requireAdmin($request);
            $officer = $this->institutionService->updateOfficer($uuid, $officerUuid, $request->validated(), $admin, $request);

            return JsonResponser::send(false, 'Officer updated.', InstitutionOfficerResource::make($officer)->resolve());
        } catch (\Throwable $th) {
            return GeneralHelper::handleControllerThrowable($th, 'Admin\ConstituentManagement\InstitutionController@updateOfficer');
        }
    }

    public function removeOfficer(Request $request, string $uuid, string $officerUuid)
    {
        try {
            $admin = $this->requireAdmin($request);
            $this->institutionService->removeOfficer($uuid, $officerUuid, $admin, $request);

            return JsonResponser::send(false, 'Officer removed.', null);
        } catch (\Throwable $th) {
            return GeneralHelper::handleControllerThrowable($th, 'Admin\ConstituentManagement\InstitutionController@removeOfficer');
        }
    }

    public function admins(InstitutionAdminListRequest $request, string $uuid)
    {
        try {
            $institution = $this->institutionService->findForAdmin($uuid);
            $paginator = $this->institutionService->paginateAdmins($institution, $request->validated());

            return JsonResponser::send(false, 'Institution admins retrieved.', $this->paginatedPayload($paginator, AdminListResource::class));
        } catch (\Throwable $th) {
            return GeneralHelper::handleControllerThrowable($th, 'Admin\ConstituentManagement\InstitutionController@admins');
        }
    }

    private function respondAlumniCsv(Institution $institution, array $filters): StreamedResponse
    {
        $filters['per_page'] = 5000;
        $paginator = $this->institutionService->paginateAlumni($institution, $filters);
        $filename = 'alumni-'.Str::slug($institution->name).'-'.now()->format('Y-m-d-His').'.csv';

        return response()->streamDownload(function () use ($paginator): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }

            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['ID', 'Alumni Name', 'Email Address', 'No. of Donations', 'Department', 'Status', 'Last Active']);

            foreach ($paginator->items() as $user) {
                fputcsv($out, [
                    'NHEF-AD-'.strtoupper(substr($user->uuid, 0, 6)),
                    trim($user->firstname.' '.$user->lastname),
                    $user->email,
                    (int) ($user->donation_count ?? 0),
                    $user->department?->name,
                    $user->is_active ? 'active' : 'inactive',
                    $user->last_active_at?->toIso8601String(),
                ]);
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * @param  class-string<JsonResource>  $resourceClass
     * @return array<string, mixed>
     */
    private function paginatedPayload(LengthAwarePaginator $paginator, string $resourceClass): array
    {
        $payload = $paginator->toArray();
        /** @var AnonymousResourceCollection $resource */
        $resource = $resourceClass::collection($paginator);
        $payload['data'] = $resource->resolve();

        return $payload;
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
