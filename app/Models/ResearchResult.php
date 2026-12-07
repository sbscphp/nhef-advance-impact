<?php

namespace App\Models;

use App\Traits\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ResearchResult extends Model
{
    use HasUuid;

    protected $guarded = ['id', 'uuid'];

    protected function casts(): array
    {
        return [
            'potential_fields' => 'array',
            'published_at' => 'date',
            'retrieved_at' => 'datetime',
            'is_selected' => 'boolean',
        ];
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(ResearchRun::class, 'research_run_id');
    }
}
