<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('tool_checklists')) {
            Schema::table('tool_checklists', function (Blueprint $table) {
                if (! Schema::hasColumn('tool_checklists', 'partially_completed_by')) {
                    $table->integer('partially_completed_by')->nullable()->after('approved_at');
                    $table->foreign('partially_completed_by', 'tool_cl_partial_completer_fk')
                        ->references('user_id')
                        ->on('users')
                        ->nullOnDelete();
                }

                if (! Schema::hasColumn('tool_checklists', 'partially_completed_at')) {
                    $table->timestamp('partially_completed_at')->nullable()->after('partially_completed_by');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('tool_checklists')) {
            Schema::table('tool_checklists', function (Blueprint $table) {
                if (Schema::hasColumn('tool_checklists', 'partially_completed_at')) {
                    $table->dropColumn('partially_completed_at');
                }
                if (Schema::hasColumn('tool_checklists', 'partially_completed_by')) {
                    $table->dropForeign('tool_cl_partial_completer_fk');
                    $table->dropColumn('partially_completed_by');
                }
            });
        }
    }
};
