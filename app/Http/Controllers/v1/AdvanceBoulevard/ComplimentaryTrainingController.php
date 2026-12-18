<?php

namespace App\Http\Controllers\v1\AdvanceBoulevard;

use App\Helpers\GeneralHelper;
use App\Http\Controllers\Controller;
use App\Http\Requests\AdvanceBoulevard\ComplimentaryTrainingInstitutionListRequest;
use App\Http\Requests\AdvanceBoulevard\ComplimentaryTrainingInstitutionRequest;
use App\Http\Requests\AdvanceBoulevard\ComplimentaryTrainingRegistrationRequest;
use App\Http\Resources\AdvanceBoulevard\TrainingInstitutionOptionResource;
use App\Http\Resources\CountryResource;
use App\Responser\JsonResponser;
use App\Services\AdvanceBoulevard\ComplimentaryTrainingService;

class ComplimentaryTrainingController extends Controller
{
    public function __construct(private readonly ComplimentaryTrainingService $trainingService) {}

    public function show()
    {
        try {
            return JsonResponser::send(false, 'Complimentary training retrieved.', [
                'programme' => $this->trainingService->programme(),
                'institution_types' => $this->trainingService->institutionTypes(),
            ]);
        } catch (\Throwable $th) {
            return GeneralHelper::handleControllerThrowable($th, 'AdvanceBoulevard\ComplimentaryTrainingController@show');
        }
    }

    public function institutions(ComplimentaryTrainingInstitutionListRequest $request)
    {
        try {
            $institutions = $this->trainingService->institutions($request->validated('search'));

            return JsonResponser::send(false, 'Institutions retrieved.', TrainingInstitutionOptionResource::collection($institutions)->resolve());
        } catch (\Throwable $th) {
            return GeneralHelper::handleControllerThrowable($th, 'AdvanceBoulevard\ComplimentaryTrainingController@institutions');
        }
    }

    public function countries()
    {
        try {
            return JsonResponser::send(false, 'Countries retrieved.', CountryResource::collection($this->trainingService->countries())->resolve());
        } catch (\Throwable $th) {
            return GeneralHelper::handleControllerThrowable($th, 'AdvanceBoulevard\ComplimentaryTrainingController@countries');
        }
    }

    public function confirmInstitution(ComplimentaryTrainingInstitutionRequest $request)
    {
        try {
            $institution = $this->trainingService->confirmInstitution($request->validated(), $request);

            return JsonResponser::send(false, 'Institution confirmed.', [
                'institution' => $this->trainingService->institutionPayload($institution),
                'programme' => $this->trainingService->programme(),
            ], $institution->wasRecentlyCreated ? 201 : 200);
        } catch (\Throwable $th) {
            return GeneralHelper::handleControllerThrowable($th, 'AdvanceBoulevard\ComplimentaryTrainingController@confirmInstitution');
        }
    }

    public function register(ComplimentaryTrainingRegistrationRequest $request)
    {
        try {
            $registration = $this->trainingService->register($request->validated(), $request);

            return JsonResponser::send(false, 'Your complimentary seat is reserved.', [
                'participant' => [
                    'uuid' => $registration->uuid,
                    'full_name' => $registration->full_name,
                    'job_title' => $registration->job_title,
                    'department' => $registration->department,
                    'email' => $registration->email,
                    'phone' => $registration->phone,
                ],
                'institution' => $this->trainingService->institutionPayload($registration->institution),
                'programme' => $this->trainingService->programme(),
            ], 201);
        } catch (\Throwable $th) {
            return GeneralHelper::handleControllerThrowable($th, 'AdvanceBoulevard\ComplimentaryTrainingController@register');
        }
    }
}
