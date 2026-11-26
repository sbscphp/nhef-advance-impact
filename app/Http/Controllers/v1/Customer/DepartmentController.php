<?php

namespace App\Http\Controllers\v1\Customer;

use App\Helpers\GeneralHelper;
use App\Http\Controllers\Controller;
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
