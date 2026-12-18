<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('advance_boulevard_training_institutions', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            // Null once an admin rejects a pending institution; the name is kept so registrations survive.
            $table->foreignId('tertiary_institution_id')->nullable()->unique('ab_training_institutions_tertiary_unique')
                ->constrained('tertiary_institutions', indexName: 'ab_training_institutions_tertiary_fk')->nullOnDelete();
            $table->string('name');
            $table->string('code', 40)->unique();
            $table->string('short_name', 20);
            $table->string('institution_type');
            $table->foreignId('country_id')->constrained('countries', indexName: 'ab_training_institutions_country_fk')->restrictOnDelete();
            $table->string('website');
            $table->string('head_name')->nullable();
            $table->string('advancement_director_name')->nullable();
            $table->string('submitter_position')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('advance_boulevard_training_institutions');
    }
};
