<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Advance Boulevard's own public marketing website - a separate site from the Advance Impact
 * SaaS application's own marketing website, and from the Advance Impact SaaS application and its
 * Institution/Workspace tenants entirely. Table name is prefixed since there is a second,
 * similarly-shaped site (Advance Impact's own) that may need its own "Contact Us" form later.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('advance_boulevard_contact_messages', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('firstname');
            $table->string('lastname');
            $table->string('email');
            $table->text('message');
            $table->timestamps();

            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('advance_boulevard_contact_messages');
    }
};
