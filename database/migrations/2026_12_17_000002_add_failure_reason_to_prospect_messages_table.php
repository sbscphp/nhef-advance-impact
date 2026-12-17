<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('prospect_messages', function (Blueprint $table) {
            $table->text('failure_reason')->nullable()->after('sent_at');
        });

        DB::table('prospect_messages')
            ->where('status', 'scheduled')
            ->where('send_at', '<', now())
            ->update([
                'status' => 'failed',
                'failure_reason' => 'Not sent by its send date.',
            ]);
    }

    public function down(): void
    {
        DB::table('prospect_messages')
            ->where('status', 'failed')
            ->update(['status' => 'scheduled']);

        Schema::table('prospect_messages', function (Blueprint $table) {
            $table->dropColumn('failure_reason');
        });
    }
};
