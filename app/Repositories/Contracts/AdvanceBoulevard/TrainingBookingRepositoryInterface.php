<?php

namespace App\Repositories\Contracts\AdvanceBoulevard;

use App\Models\AdvanceBoulevardTrainingBooking;

interface TrainingBookingRepositoryInterface
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): AdvanceBoulevardTrainingBooking;
}
