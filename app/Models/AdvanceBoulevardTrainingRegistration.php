<?php

namespace App\Models;

use App\Traits\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One nominee's complimentary training seat. */
class AdvanceBoulevardTrainingRegistration extends Model
{
    use HasUuid;

    protected $table = 'advance_boulevard_training_registrations';

    protected $guarded = ['id', 'uuid'];

    protected function casts(): array
    {
        return [
            'training_date' => 'date',
            'email_opt_in' => 'boolean',
            'whatsapp_opt_in' => 'boolean',
        ];
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(AdvanceBoulevardTrainingInstitution::class, 'training_institution_id');
    }

    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }
}
