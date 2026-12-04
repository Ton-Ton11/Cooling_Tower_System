<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('announcement_reads')) {
            Schema::create('announcement_reads', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('announcement_id');
                $table->integer('user_id');
                $table->timestamp('read_at')->useCurrent();

                $table->unique(['announcement_id', 'user_id'], 'announcement_reads_unique');
                $table->index(['user_id', 'announcement_id'], 'announcement_reads_user_idx');

                $table->foreign('announcement_id')
                    ->references('id')
                    ->on('announcements')
                    ->onDelete('cascade');

                $table->foreign('user_id')
                    ->references('user_id')
                    ->on('users')
                    ->onDelete('cascade');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('announcement_reads');
    }
};
