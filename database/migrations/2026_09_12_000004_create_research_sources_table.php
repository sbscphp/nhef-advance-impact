<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('research_sources', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('research_id')->constrained('researches')->cascadeOnDelete();
            $table->foreignId('research_result_id')->nullable()->constrained('research_results')->nullOnDelete();
            $table->string('title', 1024);
            $table->string('url', 2048)->nullable();
            $table->string('file_url', 2048)->nullable();
            $table->string('domain')->nullable();
            $table->text('evidence_note')->nullable();
            $table->timestamp('retrieved_at')->nullable();
            $table->date('checked_at')->nullable();
            $table->foreignId('added_by_admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('research_sources');
    }
};
