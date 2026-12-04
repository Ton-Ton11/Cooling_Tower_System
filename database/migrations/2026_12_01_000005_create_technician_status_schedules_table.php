<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('technician_status_schedules')) {
            return;
        }

        Schema::create('technician_status_schedules', function (Blueprint $table) {
            $table->id();
            $table->integer('technician_id');
            $table->string('status', 30);
            $table->date('start_date');
            $table->date('end_date')->nullable();
            $table->string('reason', 500)->nullable();
            $table->integer('set_by')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->foreign('technician_id', 'fk_tech_status_technician')
                ->references('user_id')
                ->on('users')
                ->cascadeOnDelete();

            $table->foreign('set_by', 'fk_tech_status_set_by')
                ->references('user_id')
                ->on('users')
                ->nullOnDelete();

            $table->index(['technician_id', 'start_date', 'end_date'], 'idx_tech_status_sched_dates');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('technician_status_schedules');
    }
};
