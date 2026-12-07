<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('researches', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('institution_id')->nullable()->constrained('institutions')->restrictOnDelete();
            $table->string('title');
            $table->string('research_type')->index();
            $table->string('origin')->default('conduct_research')->index();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('owner_admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $table->text('research_question')->nullable();
            $table->foreignId('country_id')->nullable()->constrained('countries')->nullOnDelete();
            $table->string('state')->nullable();
            $table->json('focus_areas')->nullable();
            $table->string('website_url', 2048)->nullable();
            $table->string('currency', 3)->nullable();
            $table->decimal('funding_amount', 15, 2)->nullable();
            $table->text('summary')->nullable();
            $table->string('status')->default('new')->index();
            $table->date('deadline_at')->nullable();
            $table->string('deadline_status')->nullable();
            $table->uuid('created_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('researches');
    }
};
