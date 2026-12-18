<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('advance_boulevard_training_registrations', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('training_institution_id')
                ->constrained('advance_boulevard_training_institutions', indexName: 'ab_training_registrations_institution_fk')->restrictOnDelete();
            $table->string('programme_key', 100);
            $table->string('programme_name');
            $table->date('training_date');
            $table->string('full_name');
            $table->string('job_title');
            $table->string('department');
            $table->string('email');
            $table->string('phone', 30);
            $table->foreignId('country_id')->constrained('countries', indexName: 'ab_training_registrations_country_fk')->restrictOnDelete();
            $table->boolean('email_opt_in')->default(false);
            $table->boolean('whatsapp_opt_in')->default(false);
            $table->timestamps();

            $table->unique(['programme_key', 'email'], 'ab_training_registrations_programme_email_unique');
            $table->index(['training_institution_id', 'programme_key'], 'ab_training_registrations_seats_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('advance_boulevard_training_registrations');
    }
};
