<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('networking_channels', function (Blueprint $table) {
            // Who can see and join the community; null means "All Constituents".
            $table->string('constituent_type')->nullable()->index()->after('institution_id');
        });
    }

    public function down(): void
    {
        Schema::table('networking_channels', function (Blueprint $table) {
            $table->dropIndex(['constituent_type']);
            $table->dropColumn('constituent_type');
        });
    }
};
