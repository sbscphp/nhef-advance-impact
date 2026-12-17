<?php

namespace App\Models;

use App\Traits\HasUuid;
use Illuminate\Database\Eloquent\Model;

/**
 * Reference list of academic departments/programmes. See
 * DepartmentRepository::findOrCreateByName() for how an unlisted name gets added.
 */
class Department extends Model
{
    use HasUuid;

    protected $guarded = ['id', 'uuid'];

    protected function casts(): array
    {
        return [
            'is_verified' => 'boolean',
        ];
    }
}
