<?php

namespace App\Http\Controllers\v1\AdvanceBoulevard;

use App\Helpers\GeneralHelper;
use App\Http\Controllers\Controller;
use App\Http\Requests\AdvanceBoulevard\TrainingBookingRequest;
use App\Responser\JsonResponser;
use App\Services\AdvanceBoulevard\TrainingBookingService;

class TrainingBookingController extends Controller
{
    public function __construct(private readonly TrainingBookingService $trainingBookingService) {}

    public function options()
    {
        try {
            return JsonResponser::send(false, 'Training options retrieved.', $this->trainingBookingService->trainingOptions());
        } catch (\Throwable $th) {
            return GeneralHelper::handleControllerThrowable($th, 'AdvanceBoulevard\TrainingBookingController@options');
        }
    }

    public function store(TrainingBookingRequest $request)
    {
        try {
            $this->trainingBookingService->book($request->validated(), $request);

            return JsonResponser::send(false, 'Booking received. We will contact you with the relevant details.', null, 201);
        } catch (\Throwable $th) {
            return GeneralHelper::handleControllerThrowable($th, 'AdvanceBoulevard\TrainingBookingController@store');
        }
    }
}
