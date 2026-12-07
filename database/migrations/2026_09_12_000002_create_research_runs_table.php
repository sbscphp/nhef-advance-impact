<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('research_runs', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('research_id')->constrained('researches')->cascadeOnDelete();
            $table->string('provider');
            $table->text('query');
            $table->string('status')->default('ready')->index();
            $table->unsignedInteger('results_count')->default(0);
            $table->text('error')->nullable();
            $table->json('summary')->nullable();
            $table->json('identity_match')->nullable();
            $table->foreignId('triggered_by_admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('research_runs');
    }
};
