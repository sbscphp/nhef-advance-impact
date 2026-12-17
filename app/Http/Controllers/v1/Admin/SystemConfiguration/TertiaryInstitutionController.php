<?php

namespace App\Http\Controllers\v1\Admin\SystemConfiguration;

use App\Helpers\GeneralHelper;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SystemConfiguration\TertiaryInstitutionPendingListRequest;
use App\Http\Requests\Admin\SystemConfiguration\UpdateTertiaryInstitutionRequest;
use App\Http\Resources\Admin\SystemConfiguration\TertiaryInstitutionAdminResource;
use App\Models\Admin;
use App\Responser\JsonResponser;
use App\Services\TertiaryInstitution\TertiaryInstitutionService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Pagination\LengthAwarePaginator;

class TertiaryInstitutionController extends Controller
{
    public function __construct(private readonly TertiaryInstitutionService $institutionService) {}

    /** The queue of donor-submitted institutions awaiting admin review. */
    public function pending(TertiaryInstitutionPendingListRequest $request)
    {
        try {
            $filters = $request->validated();
            $perPage = max(1, min((int) ($filters['per_page'] ?? 15), 100));
            $paginator = $this->institutionService->paginatePendingApproval($filters, $perPage);

            return JsonResponser::send(false, 'Pending institutions retrieved.', $this->paginatedPayload(
                $paginator,
                TertiaryInstitutionAdminResource::class
            ));
        } catch (\Throwable $th) {
            return GeneralHelper::handleControllerThrowable($th, 'Admin\SystemConfiguration\TertiaryInstitutionController@pending');
        }
    }

    /** Corrects name/type/state/city/abbreviation - e.g. a spelling fix on an unverified, donor-submitted row. */
    public function update(UpdateTertiaryInstitutionRequest $request, string $uuid)
    {
        try {
            $admin = $this->requireAdmin($request);
            $institution = $this->institutionService->update($uuid, $request->validated(), $admin, $request);

            return JsonResponser::send(false, 'Institution updated.', TertiaryInstitutionAdminResource::make($institution)->resolve());
        } catch (\Throwable $th) {
            return GeneralHelper::handleControllerThrowable($th, 'Admin\SystemConfiguration\TertiaryInstitutionController@update');
        }
    }

    public function approve(Request $request, string $uuid)
    {
        try {
            $admin = $this->requireAdmin($request);
            $institution = $this->institutionService->approve($uuid, $admin, $request);

            return JsonResponser::send(false, 'Institution approved.', TertiaryInstitutionAdminResource::make($institution)->resolve());
        } catch (\Throwable $th) {
            return GeneralHelper::handleControllerThrowable($th, 'Admin\SystemConfiguration\TertiaryInstitutionController@approve');
        }
    }

    public function reject(Request $request, string $uuid)
    {
        try {
            $admin = $this->requireAdmin($request);
            $this->institutionService->reject($uuid, $admin, $request);

            return JsonResponser::send(false, 'Institution rejected.', null);
        } catch (\Throwable $th) {
            return GeneralHelper::handleControllerThrowable($th, 'Admin\SystemConfiguration\TertiaryInstitutionController@reject');
        }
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
