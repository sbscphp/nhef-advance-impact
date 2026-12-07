<?php

namespace App\Http\Controllers\v1\Admin\Research;

use App\Helpers\GeneralHelper;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Research\CreateResearchAssessmentRequest;
use App\Http\Requests\Admin\Research\ResearchAssessmentListRequest;
use App\Http\Requests\Admin\Research\UpdateResearchAssessmentRequest;
use App\Http\Resources\Admin\Research\ResearchAssessmentResource;
use App\Models\Admin;
use App\Responser\JsonResponser;
use App\Services\Research\ResearchAssessmentService;
use Illuminate\Http\Request;

class ResearchAssessmentController extends Controller
{
    public function __construct(
        private readonly ResearchAssessmentService $assessmentService,
    ) {}

    public function index(ResearchAssessmentListRequest $request, string $uuid)
    {
        try {
            $paginator = $this->assessmentService->paginate($uuid, $request->validated());

            $payload = $paginator->toArray();
            $payload['data'] = ResearchAssessmentResource::collection($paginator)->resolve();

            return JsonResponser::send(false, 'Assessments retrieved.', $payload);
        } catch (\Throwable $th) {
            return GeneralHelper::handleControllerThrowable($th, 'Admin\Research\ResearchAssessmentController@index');
        }
    }

    public function store(CreateResearchAssessmentRequest $request, string $uuid)
    {
        try {
            $assessment = $this->assessmentService->create($uuid, $request->validated(), $this->requireAdmin($request), $request);

            return JsonResponser::send(false, 'Assessment saved.', ResearchAssessmentResource::make($assessment)->resolve(), 201);
        } catch (\Throwable $th) {
            return GeneralHelper::handleControllerThrowable($th, 'Admin\Research\ResearchAssessmentController@store');
        }
    }

    public function show(string $uuid, string $assessmentUuid)
    {
        try {
            return JsonResponser::send(false, 'Assessment retrieved.', ResearchAssessmentResource::make($this->assessmentService->find($uuid, $assessmentUuid))->resolve());
        } catch (\Throwable $th) {
            return GeneralHelper::handleControllerThrowable($th, 'Admin\Research\ResearchAssessmentController@show');
        }
    }

    public function update(UpdateResearchAssessmentRequest $request, string $uuid, string $assessmentUuid)
    {
        try {
            $assessment = $this->assessmentService->update($uuid, $assessmentUuid, $request->validated(), $this->requireAdmin($request), $request);

            return JsonResponser::send(false, 'Assessment updated.', ResearchAssessmentResource::make($assessment)->resolve());
        } catch (\Throwable $th) {
            return GeneralHelper::handleControllerThrowable($th, 'Admin\Research\ResearchAssessmentController@update');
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
