<?php

namespace App\Models;

use App\Enums\AdvanceBoulevardInstitutionTypeEnum;
use App\Traits\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** An institution taking up complimentary training seats, with the code its nominees share. */
class AdvanceBoulevardTrainingInstitution extends Model
{
    use HasUuid;

    protected $table = 'advance_boulevard_training_institutions';

    protected $guarded = ['id', 'uuid'];

    protected function casts(): array
    {
        return [
            'institution_type' => AdvanceBoulevardInstitutionTypeEnum::class,
        ];
    }

    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }

    public function registrations(): HasMany
    {
        return $this->hasMany(AdvanceBoulevardTrainingRegistration::class, 'training_institution_id');
    }
}
