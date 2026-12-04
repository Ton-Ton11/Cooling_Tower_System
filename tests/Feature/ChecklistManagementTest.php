<?php

namespace Tests\Feature;

use App\Models\ToolChecklist;
use App\Models\ToolChecklistItem;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ChecklistManagementTest extends TestCase
{
    protected function getToolsMan(): User
    {
        $user = User::where('role_id', 4)->first();
        if (! $user) {
            $user = User::create([
                'given_name' => 'Tools',
                'last_name' => 'Manager',
                'email' => 'toolsman.test@coolingtower.com',
                'password' => 'password',
                'role_id' => 4,
                'is_head_technician' => false,
                'is_active' => true,
                'email_verified_at' => now(),
                'birthdate' => '1990-01-01',
                'sex' => 'Male',
                'contact_number' => '09170000004',
                'address' => 'HQ Warehouse',
            ]);
        }
        $user->email_verified_at = now();
        $user->is_active = true;
        $user->save();

        return $user;
    }

    protected function createTestChecklist(): ToolChecklist
    {
        $nonOcularServiceId = DB::table('services')
            ->where('service_name', 'not like', '%ocular%')
            ->value('service_id') ?: 1;

        $clientId = DB::table('users')->where('role_id', 6)->value('user_id') ?: 1;
        $bookingId = DB::table('bookings')->insertGetId([
            'client_id' => $clientId,
            'service_id' => $nonOcularServiceId,
            'scheduled_date' => now()->addDays(2),
            'booking_status' => 'Pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $techId = DB::table('users')->where('role_id', 5)->value('user_id') ?: 1;

        return ToolChecklist::create([
            'booking_id' => $bookingId,
            'technician_id' => $techId,
            'status' => 'Pending',
            'notes' => 'Test checklist for management validation',
        ]);
    }

    public function test_tools_man_cannot_add_quantity_exceeding_inventory_stock(): void
    {
        $toolsMan = $this->getToolsMan();
        $checklist = $this->createTestChecklist();

        // Create an inventory item with 5 units on hand
        $itemId = DB::table('inventory_items')->insertGetId([
            'item_name' => 'Limited Stock Drill Bit',
            'item_type' => 'Tool',
            'inventory_mode' => 'worker',
            'tool_subtype' => 'hand',
            'quantity_on_hand' => 5,
            'initial_stock' => 5,
            'reorder_level' => 2,
            'unit' => 'pcs',
            'status' => 'Available',
            'created_at' => now(),
            'last_updated' => now(),
        ]);

        // Attempt to add 10 units (exceeds 5)
        $response = $this->actingAs($toolsMan)
            ->patchJson("/tools-man/checklists/{$checklist->checklist_id}/items", [
                'items' => [
                    [
                        'item_id' => $itemId,
                        'quantity_approved' => 10,
                    ],
                ],
            ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['items']);
        $this->assertStringContainsString('Only 5 available in inventory', $response->json('errors.items.0'));

        // Clean up
        DB::table('inventory_items')->where('item_id', $itemId)->delete();
        $checklist->delete();
    }

    public function test_tools_man_cannot_add_sale_inventory_items_to_checklist(): void
    {
        $toolsMan = $this->getToolsMan();
        $checklist = $this->createTestChecklist();

        // Create a sale inventory item
        $itemId = DB::table('inventory_items')->insertGetId([
            'item_name' => 'Commercial Aircon Filter For Sale',
            'item_type' => 'Material',
            'inventory_mode' => 'sale',
            'quantity_on_hand' => 20,
            'initial_stock' => 20,
            'reorder_level' => 5,
            'unit' => 'pcs',
            'status' => 'Available',
            'created_at' => now(),
            'last_updated' => now(),
        ]);

        $response = $this->actingAs($toolsMan)
            ->patchJson("/tools-man/checklists/{$checklist->checklist_id}/items", [
                'items' => [
                    [
                        'item_id' => $itemId,
                        'quantity_approved' => 2,
                    ],
                ],
            ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['items']);
        $this->assertStringContainsString('for customer sale and cannot be added', $response->json('errors.items.0'));

        // Clean up
        DB::table('inventory_items')->where('item_id', $itemId)->delete();
        $checklist->delete();
    }

    public function test_tools_man_can_add_item_within_available_stock_and_materials_get_consumed_status(): void
    {
        $toolsMan = $this->getToolsMan();
        $checklist = $this->createTestChecklist();

        // Create a worker material with 15 units
        $materialId = DB::table('inventory_items')->insertGetId([
            'item_name' => 'Insulation Foam Tape',
            'item_type' => 'Material',
            'inventory_mode' => 'worker',
            'quantity_on_hand' => 15,
            'initial_stock' => 15,
            'reorder_level' => 3,
            'unit' => 'rolls',
            'status' => 'Available',
            'created_at' => now(),
            'last_updated' => now(),
        ]);

        // Create a worker tool with 3 units
        $toolId = DB::table('inventory_items')->insertGetId([
            'item_name' => 'Digital Manifold Gauge',
            'item_type' => 'Tool',
            'inventory_mode' => 'worker',
            'tool_subtype' => 'hand',
            'quantity_on_hand' => 3,
            'initial_stock' => 3,
            'reorder_level' => 1,
            'unit' => 'set',
            'status' => 'Available',
            'created_at' => now(),
            'last_updated' => now(),
        ]);

        $response = $this->actingAs($toolsMan)
            ->patchJson("/tools-man/checklists/{$checklist->checklist_id}/items", [
                'items' => [
                    [
                        'item_id' => $materialId,
                        'quantity_approved' => 4,
                    ],
                    [
                        'item_id' => $toolId,
                        'quantity_approved' => 2,
                    ],
                ],
            ]);

        $response->assertStatus(200);

        // Verify material has 'consumed' status (no return needed)
        $materialChecklistItem = ToolChecklistItem::where('checklist_id', $checklist->checklist_id)
            ->where('item_id', $materialId)
            ->first();
        $this->assertNotNull($materialChecklistItem);
        $this->assertEquals(4, $materialChecklistItem->quantity_approved);
        $this->assertEquals('consumed', $materialChecklistItem->status);

        // Verify tool has 'assigned' status
        $toolChecklistItem = ToolChecklistItem::where('checklist_id', $checklist->checklist_id)
            ->where('item_id', $toolId)
            ->first();
        $this->assertNotNull($toolChecklistItem);
        $this->assertEquals(2, $toolChecklistItem->quantity_approved);
        $this->assertEquals('assigned', $toolChecklistItem->status);

        // Verify Tools Man CANNOT update status on material (rejected)
        $checklist->update(['status' => 'Approved']);
        $materialStatusResponse = $this->actingAs($toolsMan)
            ->patchJson("/tools-man/checklists/{$checklist->checklist_id}/items/{$materialChecklistItem->id}/status", [
                'status' => 'returned',
            ]);
        $materialStatusResponse->assertStatus(422);
        $materialStatusResponse->assertJsonValidationErrors(['status']);

        // Verify Tools Man CAN update status on tool once checklist is approved
        $toolStatusResponse = $this->actingAs($toolsMan)
            ->patchJson("/tools-man/checklists/{$checklist->checklist_id}/items/{$toolChecklistItem->id}/status", [
                'status' => 'returned',
            ]);
        $toolStatusResponse->assertStatus(200);
        $this->assertEquals('returned', $toolChecklistItem->fresh()->status);

        // Clean up
        DB::table('tool_checklist_items')->where('checklist_id', $checklist->checklist_id)->delete();
        DB::table('inventory_items')->whereIn('item_id', [$materialId, $toolId])->delete();
        $bookingId = $checklist->booking_id;
        $checklist->delete();
        DB::table('bookings')->where('booking_id', $bookingId)->delete();
    }

    public function test_technician_can_batch_update_tool_statuses_in_checklist(): void
    {
        $technician = User::where('role_id', 5)->first();
        if (! $technician) {
            $technician = User::create([
                'given_name' => 'Tech',
                'last_name' => 'Tester',
                'email' => 'tech.batch@coolingtower.com',
                'password' => 'password',
                'role_id' => 5,
                'is_head_technician' => false,
                'is_active' => true,
                'email_verified_at' => now(),
                'birthdate' => '1992-05-10',
                'sex' => 'Male',
                'contact_number' => '09170000005',
                'address' => 'Field Station',
            ]);
        }

        $checklist = $this->createTestChecklist();
        $checklist->update(['status' => 'Approved']);

        $tool1Id = DB::table('inventory_items')->insertGetId([
            'item_name' => 'Wrench Set Alpha',
            'item_type' => 'Tool',
            'inventory_mode' => 'worker',
            'tool_subtype' => 'hand',
            'quantity_on_hand' => 5,
            'initial_stock' => 5,
            'reorder_level' => 1,
            'unit' => 'pcs',
            'status' => 'Available',
            'created_at' => now(),
            'last_updated' => now(),
        ]);

        $tool2Id = DB::table('inventory_items')->insertGetId([
            'item_name' => 'Impact Driver Beta',
            'item_type' => 'Tool',
            'inventory_mode' => 'worker',
            'tool_subtype' => 'power',
            'quantity_on_hand' => 2,
            'initial_stock' => 2,
            'reorder_level' => 1,
            'unit' => 'unit',
            'status' => 'Available',
            'created_at' => now(),
            'last_updated' => now(),
        ]);

        $item1 = ToolChecklistItem::create([
            'checklist_id' => $checklist->checklist_id,
            'item_id' => $tool1Id,
            'item_type' => 'Tool',
            'quantity_requested' => 1,
            'quantity_approved' => 1,
            'status' => 'assigned',
        ]);

        $item2 = ToolChecklistItem::create([
            'checklist_id' => $checklist->checklist_id,
            'item_id' => $tool2Id,
            'item_type' => 'Tool',
            'quantity_requested' => 1,
            'quantity_approved' => 1,
            'status' => 'assigned',
        ]);

        $response = $this->actingAs($technician)
            ->patchJson("/technician/checklists/{$checklist->checklist_id}/items/batch-status", [
                'items' => [
                    [
                        'item_id' => $item1->id,
                        'status' => 'returned',
                    ],
                    [
                        'item_id' => $item2->id,
                        'status' => 'damaged',
                    ],
                ],
            ]);

        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
        ]);

        $this->assertEquals('returned', $item1->fresh()->status);
        $this->assertEquals('damaged', $item2->fresh()->status);

        // Clean up
        DB::table('tool_checklist_items')->where('checklist_id', $checklist->checklist_id)->delete();
        DB::table('inventory_items')->whereIn('item_id', [$tool1Id, $tool2Id])->delete();
        $bookingId = $checklist->booking_id;
        $checklist->delete();
        DB::table('bookings')->where('booking_id', $bookingId)->delete();
    }

    protected function getOrCreateRoleUser(int $roleId, string $email, string $given, string $last): User
    {
        $user = User::where('role_id', $roleId)->first();
        if (! $user) {
            $user = User::create([
                'given_name' => $given,
                'last_name' => $last,
                'email' => $email,
                'password' => 'password',
                'role_id' => $roleId,
                'is_head_technician' => false,
                'is_active' => true,
                'email_verified_at' => now(),
                'birthdate' => '1991-03-15',
                'sex' => 'Male',
                'contact_number' => '0917000010' . $roleId,
                'address' => 'Cooling Tower HQ',
            ]);
        }
        $user->email_verified_at = now();
        $user->is_active = true;
        $user->save();

        return $user;
    }

    public function test_tools_man_can_create_template_with_stacked_unit_types_and_rejects_unavailable_items(): void
    {
        $toolsMan = $this->getToolsMan();
        $serviceId = (int) (DB::table('services')->where('service_name', 'not like', '%ocular%')->value('service_id') ?: 1);
        $unitTypeIds = DB::table('unit_types')->orderBy('id')->limit(2)->pluck('id')->map(fn ($id) => (int) $id)->all();
        $this->assertGreaterThanOrEqual(2, count($unitTypeIds));

        $matId = DB::table('inventory_items')->insertGetId([
            'item_name' => 'TPL Copper Pipe 3/8',
            'item_type' => 'Material',
            'inventory_mode' => 'worker',
            'quantity_on_hand' => 15,
            'initial_stock' => 15,
            'reorder_level' => 2,
            'unit' => 'm',
            'status' => 'Available',
            'created_at' => now(),
            'last_updated' => now(),
        ]);
        $handToolId = DB::table('inventory_items')->insertGetId([
            'item_name' => 'TPL Torque Wrench',
            'item_type' => 'Tool',
            'inventory_mode' => 'worker',
            'tool_subtype' => 'hand',
            'quantity_on_hand' => 4,
            'initial_stock' => 4,
            'reorder_level' => 1,
            'unit' => 'pc',
            'status' => 'Available',
            'created_at' => now(),
            'last_updated' => now(),
        ]);
        $powerToolId = DB::table('inventory_items')->insertGetId([
            'item_name' => 'TPL Vacuum Pump',
            'item_type' => 'Tool',
            'inventory_mode' => 'worker',
            'tool_subtype' => 'power',
            'serial_number' => 'SN-TPL-' . uniqid(),
            'quantity_on_hand' => 1,
            'initial_stock' => 1,
            'reorder_level' => 0,
            'unit' => 'unit',
            'status' => 'Available',
            'created_at' => now(),
            'last_updated' => now(),
        ]);
        $outOfStockId = DB::table('inventory_items')->insertGetId([
            'item_name' => 'TPL Empty Tape',
            'item_type' => 'Material',
            'inventory_mode' => 'worker',
            'quantity_on_hand' => 0,
            'initial_stock' => 5,
            'reorder_level' => 1,
            'unit' => 'roll',
            'status' => 'Out of Stock',
            'created_at' => now(),
            'last_updated' => now(),
        ]);
        $borrowedToolId = DB::table('inventory_items')->insertGetId([
            'item_name' => 'TPL Borrowed Drill',
            'item_type' => 'Tool',
            'inventory_mode' => 'worker',
            'tool_subtype' => 'power',
            'serial_number' => 'SN-BRW-' . uniqid(),
            'quantity_on_hand' => 1,
            'initial_stock' => 1,
            'reorder_level' => 0,
            'unit' => 'unit',
            'status' => 'Borrowed',
            'created_at' => now(),
            'last_updated' => now(),
        ]);

        $templateId = null;

        try {
            // 1. Reject out-of-stock item server-side
            $this->actingAs($toolsMan)
                ->postJson('/tools-man/checklist-templates', [
                    'name' => 'Invalid OOS Template',
                    'service_id' => $serviceId,
                    'unit_type_ids' => $unitTypeIds,
                    'items' => [
                        ['inventory_item_id' => $outOfStockId, 'default_quantity' => 1],
                    ],
                ])
                ->assertStatus(422)
                ->assertJsonValidationErrors(['items']);

            // 2. Reject checked-out / borrowed worker item server-side
            $this->actingAs($toolsMan)
                ->postJson('/tools-man/checklist-templates', [
                    'name' => 'Invalid Borrowed Template',
                    'service_id' => $serviceId,
                    'unit_type_ids' => $unitTypeIds,
                    'items' => [
                        ['inventory_item_id' => $borrowedToolId, 'default_quantity' => 1],
                    ],
                ])
                ->assertStatus(422)
                ->assertJsonValidationErrors(['items']);

            // 3. Create valid template with stacked AC unit types and all 3 categories
            $createRes = $this->actingAs($toolsMan)
                ->postJson('/tools-man/checklist-templates', [
                    'name' => 'Split & Window Maintenance Kit',
                    'service_id' => $serviceId,
                    'unit_type_ids' => $unitTypeIds,
                    'items' => [
                        ['inventory_item_id' => $matId, 'default_quantity' => 3],
                        ['inventory_item_id' => $handToolId, 'default_quantity' => 2],
                        ['inventory_item_id' => $powerToolId, 'default_quantity' => 5], // forced to 1 for power tool
                    ],
                ]);

            $createRes->assertStatus(201);
            $templateId = (int) $createRes->json('data.id');
            $this->assertGreaterThan(0, $templateId);
            $this->assertCount(2, $createRes->json('data.unit_types'));
            $this->assertSame(1, $createRes->json('data.materials_count'));
            $this->assertSame(1, $createRes->json('data.hand_tools_count'));
            $this->assertSame(1, $createRes->json('data.power_tools_count'));

            $powerEntry = collect($createRes->json('data.items'))->firstWhere('inventory_item_id', $powerToolId);
            $this->assertSame('power_tool', $powerEntry['category']);
            $this->assertSame(1, $powerEntry['default_quantity']);

            // 4. Archive and restore template cleanly
            $this->actingAs($toolsMan)
                ->patchJson("/tools-man/checklist-templates/{$templateId}/archive")
                ->assertStatus(200)
                ->assertJsonPath('data.is_active', false);

            $this->actingAs($toolsMan)
                ->patchJson("/tools-man/checklist-templates/{$templateId}/restore")
                ->assertStatus(200)
                ->assertJsonPath('data.is_active', true);
        } finally {
            if ($templateId) {
                DB::table('checklist_templates')->where('id', $templateId)->delete();
            }
            DB::table('inventory_items')->whereIn('item_id', [$matId, $handToolId, $powerToolId, $outOfStockId, $borrowedToolId])->delete();
        }
    }

    public function test_end_to_end_template_matching_and_two_stage_approval_with_quotation_gate(): void
    {
        $toolsMan = $this->getToolsMan();
        $manager = $this->getOrCreateRoleUser(2, 'mgr.workflow@coolingtower.com', 'Manny', 'Manager');
        $adminAssistant = $this->getOrCreateRoleUser(3, 'aa.workflow@coolingtower.com', 'Ana', 'Assistant');
        $technician = $this->getOrCreateRoleUser(5, 'tech.workflow@coolingtower.com', 'Leo', 'Tech');
        $customer = $this->getOrCreateRoleUser(6, 'cust.workflow@coolingtower.com', 'Clara', 'Client');

        $serviceId = (int) (DB::table('services')->where('service_name', 'not like', '%ocular%')->value('service_id') ?: 1);
        $splitUnitType = DB::table('unit_types')->where('code', 'like', '%Split%')->first()
            ?: DB::table('unit_types')->orderBy('id')->first();
        $windowUnitType = DB::table('unit_types')->where('code', 'like', '%Window%')->first()
            ?: DB::table('unit_types')->orderByDesc('id')->first();

        $matId = DB::table('inventory_items')->insertGetId([
            'item_name' => 'E2E Insulation Tape',
            'item_type' => 'Material',
            'inventory_mode' => 'worker',
            'quantity_on_hand' => 12,
            'initial_stock' => 12,
            'reorder_level' => 2,
            'unit' => 'roll',
            'selling_price' => 120.00,
            'status' => 'Available',
            'created_at' => now(),
            'last_updated' => now(),
        ]);
        $toolId = DB::table('inventory_items')->insertGetId([
            'item_name' => 'E2E Manifold Gauge',
            'item_type' => 'Tool',
            'inventory_mode' => 'worker',
            'tool_subtype' => 'hand',
            'quantity_on_hand' => 3,
            'initial_stock' => 3,
            'reorder_level' => 1,
            'unit' => 'set',
            'status' => 'Available',
            'created_at' => now(),
            'last_updated' => now(),
        ]);

        $templateId = null;
        $booking1Id = null;
        $booking2Id = null;
        $checklist1Id = null;
        $checklist2Id = null;
        $doc1Id = null;
        $doc2Id = null;

        try {
            // 1. Tools Man creates a template stacked with Split + Window
            $tplRes = $this->actingAs($toolsMan)->postJson('/tools-man/checklist-templates', [
                'name' => 'Standard Split & Window Kit',
                'service_id' => $serviceId,
                'unit_type_ids' => array_values(array_unique([(int) $splitUnitType->id, (int) $windowUnitType->id])),
                'items' => [
                    ['inventory_item_id' => $matId, 'default_quantity' => 2],
                    ['inventory_item_id' => $toolId, 'default_quantity' => 1],
                ],
            ])->assertStatus(201);
            $templateId = (int) $tplRes->json('data.id');

            // 2. Create two Approved bookings assigned to technician
            $booking1Id = DB::table('bookings')->insertGetId([
                'client_id' => $customer->user_id,
                'service_id' => $serviceId,
                'lead_technician_id' => $technician->user_id,
                'scheduled_date' => now()->addDays(2),
                'booking_status' => 'Approved',
                'quotation_status' => 'Pending Assessment',
                'units_data' => json_encode([
                    ['unit_type' => 'Wall-Mounted Split Type', 'brand' => 'Carrier', 'hp' => '1.5 HP'],
                ]),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $booking2Id = DB::table('bookings')->insertGetId([
                'client_id' => $customer->user_id,
                'service_id' => $serviceId,
                'lead_technician_id' => $technician->user_id,
                'scheduled_date' => now()->addDays(3),
                'booking_status' => 'Approved',
                'quotation_status' => 'Pending Assessment',
                'units_data' => json_encode([
                    ['unit_type' => 'Window Type', 'brand' => 'LG', 'hp' => '1.0 HP'],
                ]),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            // 3. Technician fetches matching templates -> Recommended template matches booking1
            $matchRes = $this->actingAs($technician)
                ->getJson("/technician/bookings/{$booking1Id}/checklist-templates")
                ->assertStatus(200);
            $matchedIds = collect($matchRes->json('recommended'))->pluck('id')->all();
            $this->assertContains($templateId, $matchedIds);

            // 4a. Technician submits checklist #1 using the recommended template
            $cl1Res = $this->actingAs($technician)->postJson('/technician/checklists', [
                'booking_id' => $booking1Id,
                'checklist_template_id' => $templateId,
                'items' => [
                    ['item_id' => $matId, 'quantity' => 2],
                    ['item_id' => $toolId, 'quantity' => 1],
                ],
            ])->assertStatus(201);
            $checklist1Id = (int) $cl1Res->json('data.checklist_id');
            $this->assertSame($templateId, $cl1Res->json('data.checklist_template_id'));
            $this->assertSame('Pending', $cl1Res->json('data.status'));

            // 4b. Technician submits checklist #2 as a Custom Checklist (no template)
            $cl2Res = $this->actingAs($technician)->postJson('/technician/checklists', [
                'booking_id' => $booking2Id,
                'checklist_template_id' => null,
                'items' => [
                    ['item_id' => $matId, 'quantity' => 1],
                ],
            ])->assertStatus(201);
            $checklist2Id = (int) $cl2Res->json('data.checklist_id');
            $this->assertNull($cl2Res->json('data.checklist_template_id'));
            $this->assertTrue($cl2Res->json('data.is_custom'));

            // 5. Manager CANNOT final-approve while checklist is still Pending
            $this->actingAs($manager)
                ->patchJson("/manager/checklists/{$checklist1Id}/approve")
                ->assertStatus(422);

            // 6. Stage 1: Tools Man partially approves checklist #1
            $partialRes = $this->actingAs($toolsMan)
                ->patchJson("/tools-man/checklists/{$checklist1Id}/partial-approve")
                ->assertStatus(200);
            $this->assertSame('Partially Approved', $partialRes->json('data.status'));
            $this->assertSame('partially_approved', $partialRes->json('data.status_key'));
            $this->assertSame((int) $toolsMan->user_id, $partialRes->json('data.partially_approved_by'));
            $this->assertNotNull($partialRes->json('data.partially_approved_at'));

            // Booking MUST NOT transition to In-Progress yet, and stock MUST NOT be deducted yet
            $this->assertSame('Approved', DB::table('bookings')->where('booking_id', $booking1Id)->value('booking_status'));
            $this->assertSame(12, (int) DB::table('inventory_items')->where('item_id', $matId)->value('quantity_on_hand'));

            // Tools Man receives 403 if attempting Stage 2 final approval
            $this->actingAs($toolsMan)
                ->patchJson("/tools-man/checklists/{$checklist1Id}/approve")
                ->assertStatus(403);

            // 7. Stage 2: Manager CANNOT final approve before a Quotation exists for booking1
            $this->actingAs($manager)
                ->patchJson("/manager/checklists/{$checklist1Id}/approve")
                ->assertStatus(422)
                ->assertJsonValidationErrors(['quotation']);

            // 8. Manager creates Quotation linked to booking1 with billable items from checklist
            $doc1Res = $this->actingAs($manager)->postJson('/manager/documents', [
                'document_type' => 'quotation',
                'booking_id' => $booking1Id,
                'client_name' => $customer->name,
                'subject' => "Service — Booking #{$booking1Id}",
                'issue_date' => now()->toDateString(),
                'items' => [
                    ['description' => 'E2E Insulation Tape (roll)', 'quantity' => 2, 'unit_price' => 120],
                    ['description' => 'E2E Manifold Gauge (set)', 'quantity' => 1, 'unit_price' => 250],
                ],
            ])->assertStatus(201);
            $doc1Id = (int) $doc1Res->json('data.doc_id');

            // Manager sees checklist1 now has_quotation = true
            $mgrList = $this->actingAs($manager)->getJson('/manager/checklists')->assertStatus(200);
            $listedCl1 = collect($mgrList->json('data'))->firstWhere('checklist_id', $checklist1Id);
            $this->assertTrue((bool) $listedCl1['has_quotation']);
            $this->assertSame($doc1Id, (int) $listedCl1['quotation']['doc_id']);

            // 9. Manager final approves checklist #1 -> Approved, stock deducted, Booking -> In-Progress
            $finalRes = $this->actingAs($manager)
                ->patchJson("/manager/checklists/{$checklist1Id}/approve")
                ->assertStatus(200);
            $this->assertSame('Approved', $finalRes->json('data.status'));
            $this->assertNotNull($finalRes->json('data.approved_at'));
            $this->assertSame('In-Progress', DB::table('bookings')->where('booking_id', $booking1Id)->value('booking_status'));
            $this->assertSame('waiting for customer to sign', DB::table('bookings')->where('booking_id', $booking1Id)->value('quotation_status'));
            $this->assertSame(10, (int) DB::table('inventory_items')->where('item_id', $matId)->value('quantity_on_hand'));
            $this->assertSame(2, (int) DB::table('inventory_items')->where('item_id', $toolId)->value('quantity_on_hand'));

            // 10. Also verify Admin Assistant can perform Stage 2 quotation + final approval on checklist #2
            $this->actingAs($toolsMan)
                ->patchJson("/tools-man/checklists/{$checklist2Id}/partial-approve")
                ->assertStatus(200);

            $this->actingAs($adminAssistant)
                ->patchJson("/admin-assistant/checklists/{$checklist2Id}/approve")
                ->assertStatus(422)
                ->assertJsonValidationErrors(['quotation']);

            $doc2Res = $this->actingAs($adminAssistant)->postJson('/admin-assistant/documents', [
                'document_type' => 'quotation',
                'booking_id' => $booking2Id,
                'client_name' => $customer->name,
                'subject' => "Service — Booking #{$booking2Id}",
                'issue_date' => now()->toDateString(),
                'items' => [
                    ['description' => 'E2E Insulation Tape (roll)', 'quantity' => 1, 'unit_price' => 120],
                ],
            ])->assertStatus(201);
            $doc2Id = (int) $doc2Res->json('data.doc_id');

            $aaList = $this->actingAs($adminAssistant)->getJson('/admin-assistant/checklist-approvals')->assertStatus(200);
            $this->assertNotNull(collect($aaList->json('data'))->firstWhere('checklist_id', $checklist2Id));

            $this->actingAs($adminAssistant)
                ->patchJson("/admin-assistant/checklists/{$checklist2Id}/approve")
                ->assertStatus(200)
                ->assertJsonPath('data.status', 'Approved');
            $this->assertSame('In-Progress', DB::table('bookings')->where('booking_id', $booking2Id)->value('booking_status'));
            $this->assertSame(9, (int) DB::table('inventory_items')->where('item_id', $matId)->value('quantity_on_hand'));

            // 11. Two-stage completion: Tools Man partially completes -> Manager final completes -> Undo back
            // Manager cannot final complete before Tools Man partially completes
            $this->actingAs($manager)
                ->postJson("/manager/checklists/{$checklist2Id}/complete")
                ->assertStatus(422);

            // Tools Man cannot final complete directly (403)
            $this->actingAs($toolsMan)
                ->postJson("/tools-man/checklists/{$checklist2Id}/complete")
                ->assertStatus(403);

            // Stage 1 Completion: Tools Man partially completes
            $this->actingAs($toolsMan)
                ->postJson("/tools-man/checklists/{$checklist2Id}/partial-complete")
                ->assertStatus(200)
                ->assertJsonPath('data.status', 'Partially Completed')
                ->assertJsonPath('data.partially_completed_by', (int) $toolsMan->user_id);

            // Stage 2 Completion: Manager declares fully Completed
            $this->actingAs($manager)
                ->postJson("/manager/checklists/{$checklist2Id}/complete")
                ->assertStatus(200)
                ->assertJsonPath('data.status', 'Completed');

            // Manager can undo Completed -> Partially Completed, and Tools Man can undo Partially Completed -> Approved
            $this->actingAs($manager)
                ->postJson("/manager/checklists/{$checklist2Id}/undo-complete")
                ->assertStatus(200)
                ->assertJsonPath('data.status', 'Partially Completed');
            $this->assertNull(DB::table('tool_checklists')->where('checklist_id', $checklist2Id)->value('completed_at'));

            $this->actingAs($toolsMan)
                ->postJson("/tools-man/checklists/{$checklist2Id}/undo-complete")
                ->assertStatus(200)
                ->assertJsonPath('data.status', 'Approved');
            $this->assertNull(DB::table('tool_checklists')->where('checklist_id', $checklist2Id)->value('partially_completed_at'));
        } finally {
            foreach (array_filter([$doc1Id, $doc2Id]) as $dId) {
                DB::table('document_items')->where('document_id', $dId)->delete();
                DB::table('documents')->where('doc_id', $dId)->delete();
            }
            foreach (array_filter([$checklist1Id, $checklist2Id]) as $cId) {
                DB::table('tool_checklist_items')->where('checklist_id', $cId)->delete();
                DB::table('tool_checklists')->where('checklist_id', $cId)->delete();
            }
            foreach (array_filter([$booking1Id, $booking2Id]) as $bId) {
                DB::table('tool_checkouts')->where('booking_id', $bId)->delete();
                DB::table('booking_materials')->where('booking_id', $bId)->delete();
                DB::table('service_reports')->where('booking_id', $bId)->delete();
                DB::table('bookings')->where('booking_id', $bId)->delete();
            }
            if ($templateId) {
                DB::table('checklist_templates')->where('id', $templateId)->delete();
            }
            DB::table('inventory_items')->whereIn('item_id', [$matId, $toolId])->delete();
        }
    }
}
