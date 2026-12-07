<?php

namespace App\Models;

use App\Enums\ResearchEntryTypeEnum;
use App\Models\Concerns\OwnedByInstitution;
use App\Traits\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Research extends Model
{
    use HasUuid, OwnedByInstitution;

    protected $table = 'researches';

    protected $guarded = ['id', 'uuid'];

    protected function casts(): array
    {
        return [
            'focus_areas' => 'array',
            'funding_amount' => 'decimal:2',
            'deadline_at' => 'date',
        ];
    }

    public function constituent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'owner_admin_id');
    }

    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'created_by', 'uuid');
    }

    public function runs(): HasMany
    {
        return $this->hasMany(ResearchRun::class);
    }

    public function latestRun(): HasOne
    {
        return $this->hasOne(ResearchRun::class)->latestOfMany();
    }

    public function sources(): HasMany
    {
        return $this->hasMany(ResearchSource::class);
    }

    public function findings(): HasMany
    {
        return $this->hasMany(ResearchFinding::class);
    }

    public function assessments(): HasMany
    {
        return $this->hasMany(ResearchAssessment::class);
    }

    public function decisions(): HasMany
    {
        return $this->hasMany(ResearchDecision::class);
    }

    public function latestDecision(): HasOne
    {
        return $this->hasOne(ResearchDecision::class)->latestOfMany();
    }

    public function notes(): HasMany
    {
        return $this->hasMany(ResearchNote::class);
    }

    public function openFollowUps(): HasMany
    {
        return $this->hasMany(ResearchNote::class)
            ->where('entry_type', ResearchEntryTypeEnum::FOLLOW_UP->value)
            ->whereNull('completed_at');
    }

    public function activities(): HasMany
    {
        return $this->hasMany(ResearchActivity::class);
    }
}
