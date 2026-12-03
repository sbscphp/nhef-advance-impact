<?php

namespace App\Http\Controllers\v1\Customer;

use App\Helpers\GeneralHelper;
use App\Http\Controllers\Controller;
use App\Http\Requests\Customer\CreateDepartmentRequest;
use App\Http\Requests\Customer\DepartmentListRequest;
use App\Http\Resources\DepartmentResource;
use App\Repositories\Contracts\Department\DepartmentRepositoryInterface;
use App\Responser\JsonResponser;
use Illuminate\Pagination\LengthAwarePaginator;

class DepartmentController extends Controller
{
    public function __construct(private readonly DepartmentRepositoryInterface $departmentRepository) {}

    public function index(DepartmentListRequest $request)
    {
        try {
            $filters = $request->validated();
            $perPage = max(1, min((int) ($filters['per_page'] ?? 15), 100));
            $paginator = $this->departmentRepository->paginate($filters, $perPage);

            return JsonResponser::send(false, 'Departments retrieved.', $this->paginatedPayload($paginator));
        } catch (\Throwable $th) {
            return GeneralHelper::handleControllerThrowable($th, 'Customer\DepartmentController@index');
        }
    }

    /** A faculty is Department.category: plain text with no uuid of its own. */
    public function faculties()
    {
        try {
            return JsonResponser::send(false, 'Faculties retrieved.', $this->departmentRepository->faculties());
        } catch (\Throwable $th) {
            return GeneralHelper::handleControllerThrowable($th, 'Customer\DepartmentController@faculties');
        }
    }

    /**
     * "Add it on the spot" for a department missing from the dropdown: returns an existing
     * case-insensitive name match if one exists, otherwise creates a new unverified row. Either
     * way the returned uuid is immediately usable as `department_uuid` on signup/profile update -
     * unverified just means it won't show up for anyone else until an admin approves it.
     */
    public function store(CreateDepartmentRequest $request)
    {
        try {
            $department = $this->departmentRepository->findOrCreateByName($request->validated('name'));
            $message = $department->wasRecentlyCreated ? 'Department added.' : 'Department already exists.';

            return JsonResponser::send(false, $message, DepartmentResource::make($department)->resolve(), $department->wasRecentlyCreated ? 201 : 200);
        } catch (\Throwable $th) {
            return GeneralHelper::handleControllerThrowable($th, 'Customer\DepartmentController@store');
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function paginatedPayload(LengthAwarePaginator $paginator): array
    {
        $payload = $paginator->toArray();
        $payload['data'] = DepartmentResource::collection($paginator)->resolve();

        return $payload;
    }
}
