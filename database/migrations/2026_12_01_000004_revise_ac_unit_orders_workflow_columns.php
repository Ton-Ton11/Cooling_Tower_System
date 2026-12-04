<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ac_unit_orders')) {
            return;
        }

        Schema::table('ac_unit_orders', function (Blueprint $table) {
            if (Schema::hasColumn('ac_unit_orders', 'fulfillment_type')) {
                $table->string('fulfillment_type', 40)->nullable()->default(null)->change();
            }

            if (! Schema::hasColumn('ac_unit_orders', 'down_payment_status')) {
                $table->string('down_payment_status', 40)->default('Pending Review')->after('down_payment_receipt_path');
            }

            if (! Schema::hasColumn('ac_unit_orders', 'down_payment_reviewed_by')) {
                $table->integer('down_payment_reviewed_by')->nullable()->after('down_payment_status');
                $table->foreign('down_payment_reviewed_by', 'fk_ac_orders_dp_reviewed_by')
                    ->references('user_id')
                    ->on('users')
                    ->nullOnDelete();
            }

            if (! Schema::hasColumn('ac_unit_orders', 'down_payment_reviewed_at')) {
                $table->timestamp('down_payment_reviewed_at')->nullable()->after('down_payment_reviewed_by');
            }

            if (! Schema::hasColumn('ac_unit_orders', 'down_payment_review_notes')) {
                $table->string('down_payment_review_notes', 500)->nullable()->after('down_payment_reviewed_at');
            }

            if (! Schema::hasColumn('ac_unit_orders', 'warranty_waiver_acknowledged')) {
                $table->boolean('warranty_waiver_acknowledged')->default(false)->after('fulfillment_type');
            }

            if (! Schema::hasColumn('ac_unit_orders', 'warranty_waiver_acknowledged_at')) {
                $table->timestamp('warranty_waiver_acknowledged_at')->nullable()->after('warranty_waiver_acknowledged');
            }
        });

        // Backfill pre-existing orders that already progressed beyond down payment review
        DB::table('ac_unit_orders')
            ->whereNotIn('order_status', ['Pending Down Payment Review', 'Down Payment Rejected'])
            ->where('down_payment_status', 'Pending Review')
            ->update([
                'down_payment_status' => 'Approved',
                'down_payment_reviewed_at' => now(),
            ]);
    }

    public function down(): void
    {
        if (! Schema::hasTable('ac_unit_orders')) {
            return;
        }

        Schema::table('ac_unit_orders', function (Blueprint $table) {
            if (Schema::hasColumn('ac_unit_orders', 'down_payment_reviewed_by')) {
                $table->dropForeign('fk_ac_orders_dp_reviewed_by');
            }

            $dropCols = array_filter([
                Schema::hasColumn('ac_unit_orders', 'down_payment_status') ? 'down_payment_status' : null,
                Schema::hasColumn('ac_unit_orders', 'down_payment_reviewed_by') ? 'down_payment_reviewed_by' : null,
                Schema::hasColumn('ac_unit_orders', 'down_payment_reviewed_at') ? 'down_payment_reviewed_at' : null,
                Schema::hasColumn('ac_unit_orders', 'down_payment_review_notes') ? 'down_payment_review_notes' : null,
                Schema::hasColumn('ac_unit_orders', 'warranty_waiver_acknowledged') ? 'warranty_waiver_acknowledged' : null,
                Schema::hasColumn('ac_unit_orders', 'warranty_waiver_acknowledged_at') ? 'warranty_waiver_acknowledged_at' : null,
            ]);

            if (! empty($dropCols)) {
                $table->dropColumn($dropCols);
            }
        });
    }
};
