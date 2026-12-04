<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('checklist_templates')) {
            Schema::create('checklist_templates', function (Blueprint $table) {
                $table->id();
                $table->string('name', 150);
                $table->integer('service_id');
                $table->integer('created_by')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamp('archived_at')->nullable();
                $table->timestamps();

                $table->foreign('service_id')
                    ->references('service_id')
                    ->on('services')
                    ->cascadeOnDelete();

                $table->foreign('created_by')
                    ->references('user_id')
                    ->on('users')
                    ->nullOnDelete();

                $table->index(['service_id', 'is_active']);
            });
        }

        if (! Schema::hasTable('checklist_template_unit_types')) {
            Schema::create('checklist_template_unit_types', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('checklist_template_id');
                $table->unsignedBigInteger('unit_type_id');
                $table->timestamps();

                $table->foreign('checklist_template_id', 'cl_tpl_ut_template_fk')
                    ->references('id')
                    ->on('checklist_templates')
                    ->cascadeOnDelete();

                $table->foreign('unit_type_id', 'cl_tpl_ut_unit_type_fk')
                    ->references('id')
                    ->on('unit_types')
                    ->cascadeOnDelete();

                $table->unique(['checklist_template_id', 'unit_type_id'], 'cl_tpl_unit_types_unique');
            });
        }

        if (! Schema::hasTable('checklist_template_items')) {
            Schema::create('checklist_template_items', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('checklist_template_id');
                $table->integer('inventory_item_id');
                $table->string('category', 30); // material | hand_tool | power_tool
                $table->integer('default_quantity')->default(1);
                $table->timestamps();

                $table->foreign('checklist_template_id', 'cl_tpl_items_template_fk')
                    ->references('id')
                    ->on('checklist_templates')
                    ->cascadeOnDelete();

                $table->foreign('inventory_item_id', 'cl_tpl_items_inv_fk')
                    ->references('item_id')
                    ->on('inventory_items')
                    ->cascadeOnDelete();

                $table->unique(['checklist_template_id', 'inventory_item_id'], 'cl_tpl_items_unique');
            });
        }

        if (Schema::hasTable('tool_checklists')) {
            Schema::table('tool_checklists', function (Blueprint $table) {
                if (! Schema::hasColumn('tool_checklists', 'checklist_template_id')) {
                    $table->unsignedBigInteger('checklist_template_id')->nullable()->after('team_id');
                    $table->foreign('checklist_template_id', 'tool_cl_template_fk')
                        ->references('id')
                        ->on('checklist_templates')
                        ->nullOnDelete();
                }

                if (! Schema::hasColumn('tool_checklists', 'partially_approved_by')) {
                    $table->integer('partially_approved_by')->nullable()->after('notes');
                    $table->foreign('partially_approved_by', 'tool_cl_partial_approver_fk')
                        ->references('user_id')
                        ->on('users')
                        ->nullOnDelete();
                }

                if (! Schema::hasColumn('tool_checklists', 'partially_approved_at')) {
                    $table->timestamp('partially_approved_at')->nullable()->after('partially_approved_by');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('tool_checklists')) {
            Schema::table('tool_checklists', function (Blueprint $table) {
                if (Schema::hasColumn('tool_checklists', 'partially_approved_at')) {
                    $table->dropColumn('partially_approved_at');
                }
                if (Schema::hasColumn('tool_checklists', 'partially_approved_by')) {
                    $table->dropForeign('tool_cl_partial_approver_fk');
                    $table->dropColumn('partially_approved_by');
                }
                if (Schema::hasColumn('tool_checklists', 'checklist_template_id')) {
                    $table->dropForeign('tool_cl_template_fk');
                    $table->dropColumn('checklist_template_id');
                }
            });
        }

        Schema::dropIfExists('checklist_template_items');
        Schema::dropIfExists('checklist_template_unit_types');
        Schema::dropIfExists('checklist_templates');
    }
};
