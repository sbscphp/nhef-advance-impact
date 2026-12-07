<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('research_results', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('research_run_id')->constrained('research_runs')->cascadeOnDelete();
            $table->unsignedInteger('position');
            $table->string('title', 1024);
            $table->string('url', 2048);
            $table->string('domain');
            $table->text('snippet')->nullable();
            $table->longText('content')->nullable();
            $table->json('potential_fields')->nullable();
            $table->date('published_at')->nullable();
            $table->timestamp('retrieved_at')->nullable();
            $table->boolean('is_selected')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('research_results');
    }
};
