<?php

namespace App\Repositories\AdvanceBoulevard;

use App\Models\AdvanceBoulevardTrainingBooking;
use App\Repositories\Contracts\AdvanceBoulevard\TrainingBookingRepositoryInterface;

class TrainingBookingRepository implements TrainingBookingRepositoryInterface
{
    public function create(array $data): AdvanceBoulevardTrainingBooking
    {
        return AdvanceBoulevardTrainingBooking::create($data);
    }
}
