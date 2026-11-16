<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Backfill events with no end date before enforcing NOT NULL: treat them as ending when
        // they start, so Event::timelineStatus() resolves them to "completed" instead of leaving
        // them stuck "ongoing" forever.
        DB::table('events')->whereNull('ends_at')->update(['ends_at' => DB::raw('starts_at')]);

        Schema::table('events', function (Blueprint $table) {
            $table->dateTime('ends_at')->nullable(false)->change();
        });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->dateTime('ends_at')->nullable()->change();
        });
    }
};
