<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('research_assessments', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('research_id')->constrained('researches')->cascadeOnDelete();
            $table->string('eligibility');
            $table->string('mission_alignment');
            $table->string('capacity');
            $table->string('financial_suitability');
            $table->text('concerns')->nullable();
            $table->text('recommendation')->nullable();
            $table->date('last_verified_at')->nullable();
            $table->foreignId('assessed_by_admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('research_assessments');
    }
};
