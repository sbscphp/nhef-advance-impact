<?php

namespace App\Http\Controllers\v1\Admin\Research;

use App\Helpers\GeneralHelper;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Research\CreateManualResearchRequest;
use App\Http\Requests\Admin\Research\CreateResearchRequest;
use App\Http\Requests\Admin\Research\RecordResearchDecisionRequest;
use App\Http\Requests\Admin\Research\ResearchConstituentOptionsRequest;
use App\Http\Requests\Admin\Research\ResearchListRequest;
use App\Http\Requests\Admin\Research\UpdateResearchRequest;
use App\Http\Resources\Admin\Research\ResearchDecisionResource;
use App\Http\Resources\Admin\Research\ResearchResource;
use App\Models\Admin;
use App\Responser\JsonResponser;
use App\Services\Research\ResearchService;
use Illuminate\Http\Request;

class ResearchController extends Controller
{
    public function __construct(
        private readonly ResearchService $researchService,
    ) {}

    public function metadata()
    {
        try {
            return JsonResponser::send(false, 'Research metadata retrieved.', $this->researchService->metadata());
        } catch (\Throwable $th) {
            return GeneralHelper::handleControllerThrowable($th, 'Admin\Research\ResearchController@metadata');
        }
    }

    public function overview()
    {
        try {
            return JsonResponser::send(false, 'Research overview retrieved.', $this->researchService->overview());
        } catch (\Throwable $th) {
            return GeneralHelper::handleControllerThrowable($th, 'Admin\Research\ResearchController@overview');
        }
    }

    public function constituentOptions(ResearchConstituentOptionsRequest $request)
    {
        try {
            return JsonResponser::send(false, 'Constituents retrieved.', $this->researchService->constituentOptions($request->validated('search')));
        } catch (\Throwable $th) {
            return GeneralHelper::handleControllerThrowable($th, 'Admin\Research\ResearchController@constituentOptions');
        }
    }

    public function index(ResearchListRequest $request)
    {
        try {
            $paginator = $this->researchService->paginate($request->validated());

            $payload = $paginator->toArray();
            $payload['data'] = ResearchResource::collection($paginator)->resolve();

            return JsonResponser::send(false, 'Research retrieved.', $payload);
        } catch (\Throwable $th) {
            return GeneralHelper::handleControllerThrowable($th, 'Admin\Research\ResearchController@index');
        }
    }

    public function store(CreateResearchRequest $request)
    {
        try {
            $research = $this->researchService->createFromWorkspace($request->validated(), $this->requireAdmin($request), $request);
            $message = $request->boolean('run_research') ? 'Research started.' : 'Research saved as draft.';

            return JsonResponser::send(false, $message, ResearchResource::make($research)->resolve(), 201);
        } catch (\Throwable $th) {
            return GeneralHelper::handleControllerThrowable($th, 'Admin\Research\ResearchController@store');
        }
    }

    public function storeManual(CreateManualResearchRequest $request)
    {
        try {
            $research = $this->researchService->createManual($request->validated(), $this->requireAdmin($request), $request);

            return JsonResponser::send(false, 'Research saved.', ResearchResource::make($research)->resolve(), 201);
        } catch (\Throwable $th) {
            return GeneralHelper::handleControllerThrowable($th, 'Admin\Research\ResearchController@storeManual');
        }
    }

    public function show(string $uuid)
    {
        try {
            return JsonResponser::send(false, 'Research retrieved.', ResearchResource::make($this->researchService->findForAdmin($uuid))->resolve());
        } catch (\Throwable $th) {
            return GeneralHelper::handleControllerThrowable($th, 'Admin\Research\ResearchController@show');
        }
    }

    public function update(UpdateResearchRequest $request, string $uuid)
    {
        try {
            $research = $this->researchService->update($uuid, $request->validated(), $this->requireAdmin($request), $request);

            return JsonResponser::send(false, 'Research updated.', ResearchResource::make($research)->resolve());
        } catch (\Throwable $th) {
            return GeneralHelper::handleControllerThrowable($th, 'Admin\Research\ResearchController@update');
        }
    }

    public function recordDecision(RecordResearchDecisionRequest $request, string $uuid)
    {
        try {
            $research = $this->researchService->recordDecision($uuid, $request->validated(), $this->requireAdmin($request), $request);

            return JsonResponser::send(false, 'Decision recorded.', ResearchResource::make($research)->resolve());
        } catch (\Throwable $th) {
            return GeneralHelper::handleControllerThrowable($th, 'Admin\Research\ResearchController@recordDecision');
        }
    }

    public function decisions(string $uuid)
    {
        try {
            return JsonResponser::send(false, 'Decisions retrieved.', ResearchDecisionResource::collection($this->researchService->decisions($uuid))->resolve());
        } catch (\Throwable $th) {
            return GeneralHelper::handleControllerThrowable($th, 'Admin\Research\ResearchController@decisions');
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
