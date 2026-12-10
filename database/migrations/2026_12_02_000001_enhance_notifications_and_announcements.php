<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('user_notification_states')) {
            Schema::create('user_notification_states', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->index();
                $table->string('notification_key', 191);
                $table->timestamp('read_at')->nullable();
                $table->timestamp('deleted_at')->nullable();
                $table->timestamps();

                $table->unique(['user_id', 'notification_key'], 'user_notif_state_unique');
            });
        }

        if (Schema::hasTable('announcements')) {
            Schema::table('announcements', function (Blueprint $table) {
                if (! Schema::hasColumn('announcements', 'audience_type')) {
                    $table->string('audience_type', 20)->default('all')->after('target_role_id');
                }
                if (! Schema::hasColumn('announcements', 'target_role_ids')) {
                    $table->json('target_role_ids')->nullable()->after('audience_type');
                }
                if (! Schema::hasColumn('announcements', 'target_user_ids')) {
                    $table->json('target_user_ids')->nullable()->after('target_role_ids');
                }
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('user_notification_states');

        if (Schema::hasTable('announcements')) {
            Schema::table('announcements', function (Blueprint $table) {
                if (Schema::hasColumn('announcements', 'target_user_ids')) {
                    $table->dropColumn('target_user_ids');
                }
                if (Schema::hasColumn('announcements', 'target_role_ids')) {
                    $table->dropColumn('target_role_ids');
                }
                if (Schema::hasColumn('announcements', 'audience_type')) {
                    $table->dropColumn('audience_type');
                }
            });
        }
    }
};
