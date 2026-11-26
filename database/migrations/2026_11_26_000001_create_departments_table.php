<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('departments', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('name')->unique();
            // Faculty-level grouping (e.g. Sciences, Engineering and Technology), seeded from the
            // source dataset; purely informational, not used for any access control.
            $table->string('category')->nullable();
            // False for anything added on the fly by a donor whose department wasn't in the seeded
            // list (see DepartmentRepository::findOrCreateByName()), same convention as
            // tertiary_institutions.is_verified; an admin approves or rejects it later.
            $table->boolean('is_verified')->default(true);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('departments');
    }
};
