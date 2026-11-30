<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ac_units_inventory') && ! Schema::hasColumn('ac_units_inventory', 'warranty_tiers')) {
            Schema::table('ac_units_inventory', function (Blueprint $table) {
                $table->json('warranty_tiers')->nullable()->after('warranty_period');
            });
        }

        if (Schema::hasTable('inventory_sales') && ! Schema::hasColumn('inventory_sales', 'warranty_tiers_snapshot')) {
            Schema::table('inventory_sales', function (Blueprint $table) {
                $table->json('warranty_tiers_snapshot')->nullable()->after('warranty_period');
            });
        }

        if (Schema::hasTable('ac_unit_orders') && ! Schema::hasColumn('ac_unit_orders', 'warranty_tiers_snapshot')) {
            Schema::table('ac_unit_orders', function (Blueprint $table) {
                $table->json('warranty_tiers_snapshot')->nullable()->after('ac_unit_id');
            });
        }

        if (Schema::hasTable('service_forecasts')) {
            Schema::table('service_forecasts', function (Blueprint $table) {
                if (! Schema::hasColumn('service_forecasts', 'manually_adjusted_by')) {
                    $table->integer('manually_adjusted_by')->nullable()->after('alert_acknowledged_at');
                    $table->foreign('manually_adjusted_by')
                        ->references('user_id')
                        ->on('users')
                        ->nullOnDelete();
                }
                if (! Schema::hasColumn('service_forecasts', 'manually_adjusted_at')) {
                    $table->timestamp('manually_adjusted_at')->nullable()->after('manually_adjusted_by');
                }
                if (! Schema::hasColumn('service_forecasts', 'adjustment_note')) {
                    $table->string('adjustment_note', 500)->nullable()->after('manually_adjusted_at');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('service_forecasts')) {
            Schema::table('service_forecasts', function (Blueprint $table) {
                if (Schema::hasColumn('service_forecasts', 'manually_adjusted_by')) {
                    try {
                        $table->dropForeign(['manually_adjusted_by']);
                    } catch (\Throwable $e) {
                        // Ignore if foreign key name differs or already dropped
                    }
                    $table->dropColumn('manually_adjusted_by');
                }
                if (Schema::hasColumn('service_forecasts', 'manually_adjusted_at')) {
                    $table->dropColumn('manually_adjusted_at');
                }
                if (Schema::hasColumn('service_forecasts', 'adjustment_note')) {
                    $table->dropColumn('adjustment_note');
                }
            });
        }

        if (Schema::hasTable('ac_unit_orders') && Schema::hasColumn('ac_unit_orders', 'warranty_tiers_snapshot')) {
            Schema::table('ac_unit_orders', function (Blueprint $table) {
                $table->dropColumn('warranty_tiers_snapshot');
            });
        }

        if (Schema::hasTable('inventory_sales') && Schema::hasColumn('inventory_sales', 'warranty_tiers_snapshot')) {
            Schema::table('inventory_sales', function (Blueprint $table) {
                $table->dropColumn('warranty_tiers_snapshot');
            });
        }

        if (Schema::hasTable('ac_units_inventory') && Schema::hasColumn('ac_units_inventory', 'warranty_tiers')) {
            Schema::table('ac_units_inventory', function (Blueprint $table) {
                $table->dropColumn('warranty_tiers');
            });
        }
    }
};
