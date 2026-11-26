<?php

use Database\Seeders\DepartmentSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Mirrors the earlier `university` -> `tertiary_institution_id` migration: `department` becomes a
 * dropdown backed by the `departments` reference table instead of free text.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('department_id')->nullable()->after('department')
                ->constrained('departments')->nullOnDelete();
        });

        // Seeds the canonical 714-entry list before backfilling below, so a plain `php artisan
        // migrate` works correctly end to end - without this, the match-or-create loop below would
        // run against an empty `departments` table on any environment where the create-table
        // migration and this one are both brand new (idempotent: updateOrCreate, safe to re-run).
        (new DepartmentSeeder)->run();

        $rawValues = DB::table('users')->whereNotNull('department')->where('department', '!=', '')->distinct()->pluck('department');

        foreach ($rawValues as $raw) {
            $departmentId = DB::table('departments')->whereRaw('LOWER(name) = ?', [strtolower(trim($raw))])->value('id');

            if ($departmentId === null) {
                $departmentId = DB::table('departments')->insertGetId([
                    'uuid' => (string) Str::uuid(),
                    'name' => trim($raw),
                    'is_verified' => false,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            DB::table('users')->where('department', $raw)->update(['department_id' => $departmentId]);
        }

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('department');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('department')->nullable()->after('matric_no');
        });

        DB::table('users')
            ->join('departments', 'departments.id', '=', 'users.department_id')
            ->update(['users.department' => DB::raw('departments.name')]);

        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('department_id');
        });
    }
};
