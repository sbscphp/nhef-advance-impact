<?php

namespace Database\Seeders;

use App\Models\Department;
use Illuminate\Database\Seeder;

/**
 * Seeds a merged snapshot of Nigerian tertiary-education department/programme names, extracted
 * from NUC's cumulative accreditation results publication; see database/seeders/data/departments.json.
 * Not a live sync, no official single source exists.
 */
class DepartmentSeeder extends Seeder
{
    public function run(): void
    {
        $path = __DIR__.'/data/departments.json';
        $departments = json_decode(file_get_contents($path), true);

        foreach ($departments as $department) {
            Department::updateOrCreate(
                ['name' => $department['name']],
                [
                    'category' => $department['category'] ?? null,
                    'is_verified' => true,
                ]
            );
        }
    }
}
