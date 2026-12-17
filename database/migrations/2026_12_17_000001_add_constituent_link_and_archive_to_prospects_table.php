<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('prospects', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->after('phone')->constrained('users')->nullOnDelete();
            $table->timestamp('archived_at')->nullable()->index()->after('assigned_admin_id');
            $table->string('archived_reason')->nullable()->after('archived_at');
        });

        // Backfill: prospects created before this link existed are matched to a constituent by
        // email within the prospect's own institution; any whose constituent is already deleted
        // is archived straight away.
        DB::table('prospects')
            ->join('institutions', 'institutions.id', '=', 'prospects.institution_id')
            ->join('users', function ($join) {
                $join->on('users.email', '=', 'prospects.email')
                    ->on('users.tertiary_institution_id', '=', 'institutions.tertiary_institution_id');
            })
            ->whereNull('prospects.user_id')
            ->update(['prospects.user_id' => DB::raw('users.id')]);

        DB::table('prospects')
            ->join('users', 'users.id', '=', 'prospects.user_id')
            ->whereNotNull('users.deleted_at')
            ->whereNull('prospects.archived_at')
            ->update([
                'prospects.archived_at' => DB::raw('users.deleted_at'),
                'prospects.archived_reason' => 'constituent_deleted',
            ]);
    }

    public function down(): void
    {
        Schema::table('prospects', function (Blueprint $table) {
            $table->dropConstrainedForeignId('user_id');
            $table->dropIndex(['archived_at']);
            $table->dropColumn(['archived_at', 'archived_reason']);
        });
    }
};
