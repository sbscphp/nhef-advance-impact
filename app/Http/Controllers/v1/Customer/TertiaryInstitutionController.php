<?php

namespace App\Http\Controllers\v1\Customer;

use App\Helpers\GeneralHelper;
use App\Http\Controllers\Controller;
use App\Http\Requests\Customer\CreateTertiaryInstitutionRequest;
use App\Http\Requests\Customer\TertiaryInstitutionListRequest;
use App\Http\Resources\TertiaryInstitutionResource;
use App\Repositories\Contracts\TertiaryInstitution\TertiaryInstitutionRepositoryInterface;
use App\Responser\JsonResponser;
use Illuminate\Pagination\LengthAwarePaginator;

class TertiaryInstitutionController extends Controller
{
    public function __construct(private readonly TertiaryInstitutionRepositoryInterface $institutionRepository) {}

    public function index(TertiaryInstitutionListRequest $request)
    {
        try {
            $filters = $request->validated();
            $perPage = max(1, min((int) ($filters['per_page'] ?? 15), 100));
            $paginator = $this->institutionRepository->paginateOnboarded($filters, $perPage);

            return JsonResponser::send(false, 'Institutions retrieved.', $this->paginatedPayload($paginator));
        } catch (\Throwable $th) {
            return GeneralHelper::handleControllerThrowable($th, 'Customer\TertiaryInstitutionController@index');
        }
    }

    /**
     * "Add it on the spot" for an institution missing from the dropdown: returns an existing
     * case-insensitive name match if one exists, otherwise creates a new unverified row. Either
     * way the returned uuid is immediately usable as `tertiary_institution_uuid` on signup/profile
     * update - unverified just means it won't show up for anyone else until an admin approves it.
     */
    public function store(CreateTertiaryInstitutionRequest $request)
    {
        try {
            $institution = $this->institutionRepository->findOrCreateByName($request->validated('name'));
            $message = $institution->wasRecentlyCreated ? 'Institution added.' : 'Institution already exists.';

            return JsonResponser::send(false, $message, TertiaryInstitutionResource::make($institution)->resolve(), $institution->wasRecentlyCreated ? 201 : 200);
        } catch (\Throwable $th) {
            return GeneralHelper::handleControllerThrowable($th, 'Customer\TertiaryInstitutionController@store');
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function paginatedPayload(LengthAwarePaginator $paginator): array
    {
        $payload = $paginator->toArray();
        $payload['data'] = TertiaryInstitutionResource::collection($paginator)->resolve();

        return $payload;
    }
}
