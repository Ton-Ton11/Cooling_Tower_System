<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('user_notification_reads') && ! Schema::hasColumn('user_notification_reads', 'messages_cleared_until_id')) {
            Schema::table('user_notification_reads', function (Blueprint $table) {
                $table->unsignedBigInteger('messages_cleared_until_id')->default(0)->after('last_read_at');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('user_notification_reads') && Schema::hasColumn('user_notification_reads', 'messages_cleared_until_id')) {
            Schema::table('user_notification_reads', function (Blueprint $table) {
                $table->dropColumn('messages_cleared_until_id');
            });
        }
    }
};
