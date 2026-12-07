<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('research_findings', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('research_id')->constrained('researches')->cascadeOnDelete();
            $table->foreignId('research_run_id')->nullable()->constrained('research_runs')->nullOnDelete();
            $table->foreignId('research_result_id')->nullable()->constrained('research_results')->nullOnDelete();
            $table->foreignId('research_source_id')->nullable()->constrained('research_sources')->nullOnDelete();
            $table->string('field');
            $table->text('suggested_value')->nullable();
            $table->text('value')->nullable();
            $table->text('evidence')->nullable();
            $table->boolean('has_conflict')->default(false);
            $table->string('status')->default('suggested')->index();
            $table->foreignId('reviewed_by_admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('research_findings');
    }
};
