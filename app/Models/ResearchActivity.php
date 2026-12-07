<?php

namespace App\Models;

use App\Traits\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ResearchActivity extends Model
{
    use HasUuid;

    protected $guarded = ['id', 'uuid'];

    public function research(): BelongsTo
    {
        return $this->belongsTo(Research::class);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'actor_admin_id');
    }
}
