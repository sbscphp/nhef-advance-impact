<?php

namespace App\Models;

use App\Enums\AdvanceBoulevardTrainingOptionEnum;
use App\Traits\HasUuid;
use Illuminate\Database\Eloquent\Model;

/** "Book Now" training registration on Advance Boulevard's public website. */
class AdvanceBoulevardTrainingBooking extends Model
{
    use HasUuid;

    protected $table = 'advance_boulevard_training_bookings';

    protected $guarded = ['id', 'uuid'];

    protected function casts(): array
    {
        return [
            'training_option' => AdvanceBoulevardTrainingOptionEnum::class,
        ];
    }

    public function fullName(): string
    {
        return trim($this->firstname.' '.$this->lastname);
    }
}
