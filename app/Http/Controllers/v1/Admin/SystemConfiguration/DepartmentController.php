<?php

namespace App\Http\Controllers\v1\Admin\SystemConfiguration;

use App\Helpers\GeneralHelper;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SystemConfiguration\DepartmentPendingListRequest;
use App\Http\Requests\Admin\SystemConfiguration\UpdateDepartmentRequest;
use App\Http\Resources\Admin\SystemConfiguration\DepartmentAdminResource;
use App\Models\Admin;
use App\Responser\JsonResponser;
use App\Services\Department\DepartmentService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Pagination\LengthAwarePaginator;

class DepartmentController extends Controller
{
    public function __construct(private readonly DepartmentService $departmentService) {}

    /** The queue of donor-submitted departments awaiting admin review. */
    public function pending(DepartmentPendingListRequest $request)
    {
        try {
            $filters = $request->validated();
            $perPage = max(1, min((int) ($filters['per_page'] ?? 15), 100));
            $paginator = $this->departmentService->paginatePendingApproval($filters, $perPage);

            return JsonResponser::send(false, 'Pending departments retrieved.', $this->paginatedPayload(
                $paginator,
                DepartmentAdminResource::class
            ));
        } catch (\Throwable $th) {
            return GeneralHelper::handleControllerThrowable($th, 'Admin\SystemConfiguration\DepartmentController@pending');
        }
    }

    /** Corrects name/category - e.g. a spelling fix on an unverified, donor-submitted row. */
    public function update(UpdateDepartmentRequest $request, string $uuid)
    {
        try {
            $admin = $this->requireAdmin($request);
            $department = $this->departmentService->update($uuid, $request->validated(), $admin, $request);

            return JsonResponser::send(false, 'Department updated.', DepartmentAdminResource::make($department)->resolve());
        } catch (\Throwable $th) {
            return GeneralHelper::handleControllerThrowable($th, 'Admin\SystemConfiguration\DepartmentController@update');
        }
    }

    public function approve(Request $request, string $uuid)
    {
        try {
            $admin = $this->requireAdmin($request);
            $department = $this->departmentService->approve($uuid, $admin, $request);

            return JsonResponser::send(false, 'Department approved.', DepartmentAdminResource::make($department)->resolve());
        } catch (\Throwable $th) {
            return GeneralHelper::handleControllerThrowable($th, 'Admin\SystemConfiguration\DepartmentController@approve');
        }
    }

    public function reject(Request $request, string $uuid)
    {
        try {
            $admin = $this->requireAdmin($request);
            $this->departmentService->reject($uuid, $admin, $request);

            return JsonResponser::send(false, 'Department rejected.', null);
        } catch (\Throwable $th) {
            return GeneralHelper::handleControllerThrowable($th, 'Admin\SystemConfiguration\DepartmentController@reject');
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
