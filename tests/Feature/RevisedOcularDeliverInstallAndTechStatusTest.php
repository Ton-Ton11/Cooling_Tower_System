<?php

namespace Tests\Feature;

use App\Models\AcUnitOrder;
use App\Models\ServiceForecast;
use App\Models\TechnicianStatusSchedule;
use App\Models\User;
use App\Services\ForecastingService;
use App\Services\WarrantyTierService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class RevisedOcularDeliverInstallAndTechStatusTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');

        DB::table('roles')->insertOrIgnore([
            ['role_id' => 1, 'role_name' => 'Super Admin', 'is_system' => true],
            ['role_id' => 2, 'role_name' => 'Manager', 'is_system' => true],
            ['role_id' => 3, 'role_name' => 'Admin Assistant', 'is_system' => true],
            ['role_id' => 4, 'role_name' => 'Tools Man', 'is_system' => true],
            ['role_id' => 5, 'role_name' => 'Technician', 'is_system' => true],
            ['role_id' => 6, 'role_name' => 'Customer', 'is_system' => true],
            ['role_id' => 7, 'role_name' => 'Head Technician', 'is_system' => true],
        ]);

        DB::table('services')->insertOrIgnore([
            ['service_id' => 1, 'service_name' => 'Installation', 'category' => 'Installation', 'description' => 'AC Installation', 'base_price' => 2500.00, 'booking_fee' => 50.00, 'is_active' => 1],
            ['service_id' => 2, 'service_name' => 'Repair / Check-up', 'category' => 'Repair', 'description' => 'AC Repair', 'base_price' => 1200.00, 'booking_fee' => 50.00, 'is_active' => 1],
            ['service_id' => 3, 'service_name' => 'Cleaning / Preventive Maintenance', 'category' => 'Cleaning', 'description' => 'AC Cleaning', 'base_price' => 800.00, 'booking_fee' => 50.00, 'is_active' => 1],
            ['service_id' => 4, 'service_name' => 'Ocular Inspection', 'category' => 'Ocular', 'description' => 'Free Ocular Inspection', 'base_price' => 0.00, 'booking_fee' => 0.00, 'is_active' => 1],
        ]);
    }

    private function makeUser(int $roleId, array $overrides = []): User
    {
        return User::factory()->create(array_merge([
            'role_id' => $roleId,
            'given_name' => 'Role' . $roleId,
            'last_name' => 'User' . rand(100, 999),
            'address' => '123 Main St, Tetuan, Zamboanga City, Zamboanga del Sur',
            'contact_number' => '0917' . rand(1000000, 9999999),
            'is_active' => true,
            'email_verified_at' => now(),
        ], $overrides));
    }

    private function nextOpenWeekdayYmd(int $daysAhead = 3): string
    {
        $tz = config('app.timezone', 'Asia/Manila');
        $date = Carbon::now($tz)->addDays($daysAhead)->startOfDay();
        while ($date->isSunday()) {
            $date->addDay();
        }
        // Ensure date is not disabled
        DB::table('disabled_booking_dates')->whereDate('disabled_date', $date->toDateString())->delete();

        return $date->toDateString();
    }

    private function createAcUnit(array $overrides = []): int
    {
        $defaults = [
            'brand' => 'Daikin',
            'model' => 'FTKQ35TV-' . rand(100, 999),
            'serial_number' => 'SN-TEST-' . uniqid(),
            'horsepower' => 1.5,
            'ac_type' => 'Wall-Mounted Split',
            'motor_type' => 'Inverter',
            'refrigerant_type' => 'R32',
            'purchase_price' => 24000.00,
            'selling_price' => 35000.00,
            'purchase_date' => now()->toDateString(),
            'warranty_period' => 24,
            'warranty_tiers' => json_encode([
                [
                    'type' => 'parts_labor',
                    'label' => 'Parts & Labor',
                    'duration_value' => 2,
                    'duration_unit' => 'years',
                ],
            ]),
            'warranty_status' => 'Pending Activation',
            'status' => 'Available',
            'created_at' => now(),
            'updated_at' => now(),
        ];

        return (int) DB::table('ac_units_inventory')->insertGetId(array_merge($defaults, $overrides), 'ac_unit_id');
    }

    private function createOcularContext(User $customer, User $ocularTech, int $acUnitId): array
    {
        $ocularBookingId = (int) DB::table('bookings')->insertGetId([
            'client_id' => $customer->user_id,
            'service_id' => 4,
            'assigned_tech_id' => $ocularTech->user_id,
            'lead_technician_id' => $ocularTech->user_id,
            'scheduled_date' => now()->subDay()->setTime(9, 0)->toDateTimeString(),
            'booking_status' => 'Completed',
            'service_details' => json_encode([
                'inspection_status' => 'Submitted',
                'ocular_personnel' => [
                    [
                        'user_id' => $ocularTech->user_id,
                        'full_name' => $ocularTech->name,
                        'role_id' => 5,
                        'personnel_role' => 'technician',
                    ],
                ],
            ]),
            'created_at' => now()->subDays(2),
            'updated_at' => now()->subDay(),
        ], 'booking_id');

        $recId = (int) DB::table('ocular_inspection_recommendations')->insertGetId([
            'booking_id' => $ocularBookingId,
            'ac_unit_id' => $acUnitId,
            'recommended_capacity' => 1.5,
            'recommended_ac_type' => 'Wall-Mounted Split',
            'motor_type_recommendation' => 'Inverter',
            'brand_recommendation' => 'Daikin',
            'model' => 'FTKQ35TV',
            'inventory_status' => 'On-Hand',
            'unit_price' => 35000.00,
            'created_at' => now(),
            'updated_at' => now(),
        ], 'recommendation_id');

        return [$ocularBookingId, $recId];
    }

    public function test_post_ocular_down_payment_review_reject_resubmit_and_approve_unlocks_fulfillment(): void
    {
        $customer = $this->makeUser(6, ['given_name' => 'Maria', 'last_name' => 'Cruz']);
        $adminAsst = $this->makeUser(3, ['given_name' => 'Ana', 'last_name' => 'Admin']);
        $ocularTech = $this->makeUser(5, ['given_name' => 'Rico', 'last_name' => 'Tech']);

        $acUnitId = $this->createAcUnit();
        [$ocularBookingId, $recId] = $this->createOcularContext($customer, $ocularTech, $acUnitId);

        // Step 2: Customer submits unit selection + down payment ONLY (no fulfillment_type)
        $res = $this->actingAs($customer)->post("/customer/bookings/{$ocularBookingId}/ac-unit-order", [
            'recommendation_id' => $recId,
            'payment_method' => 'GCash',
            'down_payment_amount' => 17500,
            'reference_number' => '987654321012',
            'sender_name' => 'Maria Cruz',
            'receipt_image' => UploadedFile::fake()->image('dp_proof.jpg'),
        ], ['Accept' => 'application/json']);

        $res->assertStatus(201);
        $orderId = (int) $res->json('data.order_id');
        $this->assertGreaterThan(0, $orderId);
        $this->assertSame('Pending Down Payment Review', $res->json('data.order_status'));
        $this->assertSame('Pending Review', $res->json('data.down_payment_status'));
        $this->assertNull($res->json('data.fulfillment_type'));

        // Unit is reserved, and NO premature AR receipt has been issued yet
        $this->assertSame('Reserved', DB::table('ac_units_inventory')->where('ac_unit_id', $acUnitId)->value('status'));
        $this->assertEquals(
            0,
            DB::table('receipts')
                ->where('source_type', 'ac_unit_order')
                ->where('source_id', $orderId)
                ->count()
        );

        // Customer cannot select fulfillment before DP approval
        $this->actingAs($customer)
            ->postJson("/customer/unit-orders/{$orderId}/fulfillment", [
                'fulfillment_type' => 'delivery_installation',
            ])
            ->assertStatus(422);

        // Step 3a: Admin Assistant rejects down payment with brief reason
        $rejectRes = $this->actingAs($adminAsst)
            ->postJson("/admin-assistant/unit-orders/{$orderId}/review-down-payment", [
                'decision' => 'reject',
                'reason' => 'Reference number does not match receipt.',
            ]);
        $rejectRes->assertOk();
        $this->assertSame('Down Payment Rejected', $rejectRes->json('data.order_status'));
        $this->assertSame('Rejected', $rejectRes->json('data.down_payment_status'));
        $this->assertSame('Reference number does not match receipt.', $rejectRes->json('data.down_payment_review_notes'));

        // Customer resubmits corrected down payment details
        $resubmitRes = $this->actingAs($customer)->post("/customer/unit-orders/{$orderId}/resubmit-down-payment", [
            'payment_method' => 'GCash',
            'down_payment_amount' => 17500,
            'reference_number' => '123456789012',
            'sender_name' => 'Maria Cruz',
            'receipt_image' => UploadedFile::fake()->image('dp_corrected.jpg'),
        ], ['Accept' => 'application/json']);

        $resubmitRes->assertOk();
        $this->assertSame('Pending Down Payment Review', $resubmitRes->json('data.order_status'));
        $this->assertSame('Pending Review', $resubmitRes->json('data.down_payment_status'));

        // Step 3b: Admin Assistant approves down payment -> unlocks fulfillment + issues AR receipt
        $approveRes = $this->actingAs($adminAsst)
            ->postJson("/admin-assistant/unit-orders/{$orderId}/review-down-payment", [
                'decision' => 'approve',
            ]);
        $approveRes->assertOk();
        $this->assertSame('Pending Fulfillment Selection', $approveRes->json('data.order_status'));
        $this->assertSame('Approved', $approveRes->json('data.down_payment_status'));
        $this->assertNotNull($approveRes->json('receipt'));
        $this->assertGreaterThan(
            0,
            DB::table('receipts')
                ->where('source_type', 'ac_unit_order')
                ->where('source_id', $orderId)
                ->count()
        );
    }

    public function test_pickup_and_delivery_require_warranty_waiver_acknowledgment(): void
    {
        $customer = $this->makeUser(6);
        $adminAsst = $this->makeUser(3);
        $ocularTech = $this->makeUser(5);

        // Pick Up case
        $unitPickup = $this->createAcUnit();
        [$ocularId1, $recId1] = $this->createOcularContext($customer, $ocularTech, $unitPickup);
        $orderPickup = AcUnitOrder::create([
            'ocular_booking_id' => $ocularId1,
            'recommendation_id' => $recId1,
            'client_id' => $customer->user_id,
            'ac_unit_id' => $unitPickup,
            'quantity' => 1,
            'unit_price' => 35000,
            'down_payment_amount' => 10000,
            'remaining_unit_balance' => 25000,
            'delivery_fee' => 0,
            'payment_method' => 'GCash',
            'fulfillment_type' => null,
            'down_payment_status' => 'Approved',
            'down_payment_reviewed_by' => $adminAsst->user_id,
            'down_payment_reviewed_at' => now(),
            'order_status' => 'Pending Fulfillment Selection',
        ]);

        // Blocked without waiver acknowledgment
        $this->actingAs($customer)
            ->postJson("/customer/unit-orders/{$orderPickup->order_id}/fulfillment", [
                'fulfillment_type' => 'pickup',
                'warranty_waiver_acknowledged' => false,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['warranty_waiver_acknowledged']);

        // Succeeds with waiver acknowledgment
        $pickupOk = $this->actingAs($customer)
            ->postJson("/customer/unit-orders/{$orderPickup->order_id}/fulfillment", [
                'fulfillment_type' => 'pickup',
                'warranty_waiver_acknowledged' => true,
            ]);
        $pickupOk->assertOk();
        $this->assertSame('pickup', $pickupOk->json('data.fulfillment_type'));
        $this->assertSame('Awaiting Pickup', $pickupOk->json('data.order_status'));
        $this->assertTrue((bool) $pickupOk->json('data.warranty_waiver_acknowledged'));
        $this->assertNotNull($pickupOk->json('data.warranty_waiver_acknowledged_at'));

        // Delivery case
        $unitDelivery = $this->createAcUnit();
        [$ocularId2, $recId2] = $this->createOcularContext($customer, $ocularTech, $unitDelivery);
        $orderDelivery = AcUnitOrder::create([
            'ocular_booking_id' => $ocularId2,
            'recommendation_id' => $recId2,
            'client_id' => $customer->user_id,
            'ac_unit_id' => $unitDelivery,
            'quantity' => 1,
            'unit_price' => 35000,
            'down_payment_amount' => 10000,
            'remaining_unit_balance' => 25000,
            'delivery_fee' => 0,
            'payment_method' => 'GCash',
            'fulfillment_type' => null,
            'down_payment_status' => 'Approved',
            'down_payment_reviewed_by' => $adminAsst->user_id,
            'down_payment_reviewed_at' => now(),
            'order_status' => 'Pending Fulfillment Selection',
        ]);

        $this->actingAs($customer)
            ->postJson("/customer/unit-orders/{$orderDelivery->order_id}/fulfillment", [
                'fulfillment_type' => 'delivery',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['warranty_waiver_acknowledged']);

        $deliveryOk = $this->actingAs($customer)
            ->postJson("/customer/unit-orders/{$orderDelivery->order_id}/fulfillment", [
                'fulfillment_type' => 'delivery',
                'warranty_waiver_acknowledged' => true,
            ]);
        $deliveryOk->assertOk();
        $this->assertSame('delivery', $deliveryOk->json('data.fulfillment_type'));
        $this->assertSame('Awaiting Delivery', $deliveryOk->json('data.order_status'));
        $this->assertTrue((bool) $deliveryOk->json('data.warranty_waiver_acknowledged'));
        $this->assertGreaterThan(0, (float) $deliveryOk->json('data.delivery_fee'));
    }

    public function test_deliver_and_install_full_lifecycle_scheduling_reschedule_checklist_turnover_and_sales_zero_double_counting(): void
    {
        $manager = $this->makeUser(2, ['given_name' => 'Marco', 'last_name' => 'Manager']);
        $adminAsst = $this->makeUser(3, ['given_name' => 'Liza', 'last_name' => 'Admin']);
        $toolsMan = $this->makeUser(4, ['given_name' => 'Tomy', 'last_name' => 'Tools']);
        $ocularTech = $this->makeUser(5, ['given_name' => 'Leo', 'last_name' => 'OcularTech']);
        $asstTech = $this->makeUser(5, ['given_name' => 'Ben', 'last_name' => 'AssistantTech']);
        $extraTech1 = $this->makeUser(5, ['given_name' => 'Carl', 'last_name' => 'ExtraTechOne']);
        $extraTech2 = $this->makeUser(5, ['given_name' => 'Dino', 'last_name' => 'ExtraTechTwo']);
        $customer = $this->makeUser(6, ['given_name' => 'Paolo', 'last_name' => 'Client']);

        $acUnitId = $this->createAcUnit([
            'purchase_price' => 24000.00,
            'selling_price' => 35000.00,
        ]);
        [$ocularBookingId, $recId] = $this->createOcularContext($customer, $ocularTech, $acUnitId);

        // Customer submits down payment (50% = 17,500) & Admin Assistant approves
        $createRes = $this->actingAs($customer)->post("/customer/bookings/{$ocularBookingId}/ac-unit-order", [
            'recommendation_id' => $recId,
            'payment_method' => 'GCash',
            'down_payment_amount' => 17500,
            'reference_number' => '555666777888',
            'sender_name' => 'Paolo Client',
            'receipt_image' => UploadedFile::fake()->image('dp.jpg'),
        ], ['Accept' => 'application/json']);
        $createRes->assertStatus(201);
        $orderId = (int) $createRes->json('data.order_id');

        $this->actingAs($adminAsst)
            ->postJson("/admin-assistant/unit-orders/{$orderId}/review-down-payment", ['decision' => 'approve'])
            ->assertOk();

        // Step 4: Customer selects Deliver & Install -> Awaiting Installation Schedule
        $fulfillRes = $this->actingAs($customer)
            ->postJson("/customer/unit-orders/{$orderId}/fulfillment", [
                'fulfillment_type' => 'delivery_installation',
            ]);
        $fulfillRes->assertOk();
        $this->assertSame('Awaiting Installation Schedule', $fulfillRes->json('data.order_status'));

        $installDate1 = $this->nextOpenWeekdayYmd(4);
        $installDate2 = $this->nextOpenWeekdayYmd(7);
        if ($installDate2 === $installDate1) {
            $installDate2 = $this->nextOpenWeekdayYmd(9);
        }

        // Admin Assistant schedules Deliver & Install with ocular tech + assistant + multiple additional technicians
        $schedRes = $this->actingAs($adminAsst)
            ->postJson("/admin-assistant/unit-orders/{$orderId}/schedule-installation", [
                'scheduled_date' => $installDate1,
                'preferred_time' => '09:00',
                'lead_technician_id' => $ocularTech->user_id,
                'assistant_technician_id' => $asstTech->user_id,
                'additional_technician_ids' => [$extraTech1->user_id, $extraTech2->user_id],
                'delivery_fee' => 500,
            ]);
        $schedRes->assertOk();
        $installBookingId = (int) $schedRes->json('booking.booking_id');
        $this->assertGreaterThan(0, $installBookingId);
        $this->assertSame('Approved', $schedRes->json('booking.booking_status'));
        $this->assertEquals($ocularTech->user_id, (int) $schedRes->json('booking.lead_technician_id'));
        $this->assertEquals($asstTech->user_id, (int) $schedRes->json('booking.assistant_technician_id'));
        $this->assertCount(2, $schedRes->json('booking.additional_technicians'));
        $this->assertSame('Installation Scheduled', DB::table('ac_unit_orders')->where('order_id', $orderId)->value('order_status'));
        $this->assertEquals(4, DB::table('schedule')->where('scheduled_booking_id', $installBookingId)->count());

        // Manager reschedules Deliver & Install booking
        $reschedRes = $this->actingAs($manager)
            ->patchJson("/manager/bookings/{$installBookingId}/reschedule", [
                'scheduled_date' => $installDate2,
                'preferred_time' => '10:00',
                'reason' => 'Customer requested later morning slot',
            ]);
        $reschedRes->assertOk();
        $this->assertStringStartsWith($installDate2, (string) DB::table('bookings')->where('booking_id', $installBookingId)->value('scheduled_date'));
        $this->assertEquals(1, DB::table('reschedule_bookings')->where('booking_id', $installBookingId)->count());
        $this->assertEquals(
            4,
            DB::table('schedule')
                ->where('scheduled_booking_id', $installBookingId)
                ->whereDate('start_time', $installDate2)
                ->count()
        );

        // Operational Loop: 1) Lead Tech creates tool checklist
        $toolId = (int) DB::table('inventory_items')->insertGetId([
            'item_name' => 'Install Torque Wrench ' . rand(10, 99),
            'item_type' => 'Tool',
            'inventory_mode' => 'worker',
            'tool_subtype' => 'hand',
            'quantity_on_hand' => 10,
            'initial_stock' => 10,
            'reorder_level' => 2,
            'unit' => 'pc',
            'status' => 'Available',
            'created_at' => now(),
            'last_updated' => now(),
        ], 'item_id');

        $clRes = $this->actingAs($ocularTech)->postJson('/technician/checklists', [
            'booking_id' => $installBookingId,
            'notes' => 'Deliver & Install tools',
            'items' => [
                ['item_id' => $toolId, 'quantity' => 1],
            ],
        ]);
        $clRes->assertStatus(201);
        $checklistId = (int) $clRes->json('data.checklist_id');
        $checklistItemId = (int) DB::table('tool_checklist_items')->where('checklist_id', $checklistId)->value('id');

        // 2) Tools Man partialApprove -> Manager approve -> Auto-transitions booking to In-Progress!
        $this->actingAs($toolsMan)
            ->patchJson("/tools-man/checklists/{$checklistId}/partial-approve")
            ->assertOk();

        $this->actingAs($manager)
            ->patchJson("/manager/checklists/{$checklistId}/approve")
            ->assertOk();

        $this->assertSame('In-Progress', DB::table('bookings')->where('booking_id', $installBookingId)->value('booking_status'));

        // Cannot submit turnover before checklist is Completed
        $this->actingAs($ocularTech)->post("/technician/bookings/{$installBookingId}/complete", [
            'diagnosis' => 'Unit installed',
            'work_done' => 'Installation',
            'payment_method' => 'Cash',
            'total_service_price' => 2500,
            'delivery_fee' => 500,
            'proof_image' => UploadedFile::fake()->image('proof.jpg'),
        ], ['Accept' => 'application/json'])->assertStatus(422);

        // 3) Return tools -> Tools Man partialComplete -> Manager complete
        $this->actingAs($ocularTech)
            ->patchJson("/technician/checklists/{$checklistId}/items/{$checklistItemId}/status", [
                'status' => 'returned',
            ])
            ->assertOk();

        $this->actingAs($toolsMan)
            ->postJson("/tools-man/checklists/{$checklistId}/partial-complete")
            ->assertOk();

        $this->actingAs($manager)
            ->postJson("/manager/checklists/{$checklistId}/complete")
            ->assertOk();

        // 4) Lead Tech submits payment turnover (2500 install + 500 delivery + 17500 remaining unit = 20500)
        $turnoverRes = $this->actingAs($ocularTech)->post("/technician/bookings/{$installBookingId}/complete", [
            'diagnosis' => 'Clean wall mount install & vacuum test OK',
            'work_done' => 'Installation',
            'payment_method' => 'Cash',
            'total_service_price' => 2500,
            'delivery_fee' => 500,
            'proof_image' => UploadedFile::fake()->image('install_done.jpg'),
        ], ['Accept' => 'application/json']);
        $turnoverRes->assertOk();

        // 5) Manager confirms payment turnover
        $completeRes = $this->actingAs($manager)
            ->post("/manager/bookings/{$installBookingId}/complete", [
                'payment_verified' => true,
                'amount_turned_over' => 20500,
                'requested_by_name' => $ocularTech->name,
                'verification_notes' => 'Full balance verified',
                'purchase_receipt_image' => UploadedFile::fake()->image('official_receipt.jpg'),
            ], ['Accept' => 'application/json']);
        $completeRes->assertOk();

        $this->assertSame('Completed', DB::table('bookings')->where('booking_id', $installBookingId)->value('booking_status'));
        $this->assertSame('Completed', DB::table('ac_unit_orders')->where('order_id', $orderId)->value('order_status'));
        $this->assertSame('Sold', DB::table('ac_units_inventory')->where('ac_unit_id', $acUnitId)->value('status'));

        // 6) Verify SalesRecords breakdown & ZERO double-counting
        $salesRes = $this->actingAs($manager)->getJson('/manager/sales-records');
        $salesRes->assertOk();
        $rows = collect($salesRes->json('data'));

        $dpRow = $rows->firstWhere('booking_id', $ocularBookingId);
        $finalRow = $rows->firstWhere('booking_id', $installBookingId);

        $this->assertNotNull($dpRow);
        $this->assertNotNull($finalRow);

        // Ocular row books DP only (17,500) with profit 0
        $this->assertTrue((bool) $dpRow['is_ac_down_payment_row']);
        $this->assertEquals(17500.0, (float) $dpRow['amount_paid']);
        $this->assertEquals(0.0, (float) $dpRow['profit']);

        // Final installation row books settlement only (20,500) and displays full transparent breakdown
        $this->assertTrue((bool) $finalRow['is_deliver_and_install']);
        $this->assertEquals(17500.0, (float) $finalRow['down_payment_amount']);
        $this->assertEquals(500.0, (float) $finalRow['delivery_fee']);
        $this->assertEquals(2500.0, (float) $finalRow['installation_fee']);
        $this->assertEquals(20500.0, (float) $finalRow['final_payment_amount']);
        $this->assertEquals(38000.0, (float) $finalRow['grand_total']);
        $this->assertEquals(20500.0, (float) $finalRow['amount_paid']);

        // Sum across both rows == exact Grand Total (38,000), ZERO double-counting!
        $this->assertEquals(
            38000.0,
            (float) $dpRow['amount_paid'] + (float) $finalRow['amount_paid']
        );
    }

    public function test_warranty_activation_ymd_format_na_guard_and_pms_forecast_on_completion(): void
    {
        $tz = config('app.timezone', 'Asia/Manila');
        $ref = Carbon::create(2026, 12, 1, 0, 0, 0, $tz);

        // 1. Unit-test exact Years, Months, Days formatting rules (omitting zero units)
        $warrantySvc = app(WarrantyTierService::class);
        $this->assertSame(
            '1 yr, 11 mos, 24 days left',
            $warrantySvc->formatRemainingLabel($ref, Carbon::create(2028, 11, 25, 0, 0, 0, $tz))
        );
        $this->assertSame(
            '5 mos, 12 days left',
            $warrantySvc->formatRemainingLabel($ref, Carbon::create(2027, 5, 13, 0, 0, 0, $tz))
        );
        $this->assertSame(
            '18 days left',
            $warrantySvc->formatRemainingLabel($ref, Carbon::create(2026, 12, 19, 0, 0, 0, $tz))
        );
        $this->assertSame(
            'Expires today',
            $warrantySvc->formatRemainingLabel($ref, $ref)
        );
        $this->assertSame(
            'Expired',
            $warrantySvc->formatRemainingLabel($ref, $ref->copy()->subDays(3))
        );

        // 2. Test APPLICABLE warranty activation + PMS forecast generation on completion
        $customerA = $this->makeUser(6, ['given_name' => 'HasWarranty', 'last_name' => 'Buyer']);
        $tech = $this->makeUser(5);
        $unitWithWarranty = $this->createAcUnit([
            'warranty_period' => 24,
            'warranty_tiers' => json_encode([
                [
                    'type' => 'parts_labor',
                    'label' => 'Parts & Labor',
                    'duration_value' => 2,
                    'duration_unit' => 'years',
                ],
            ]),
        ]);
        $bookingWithWarranty = (int) DB::table('bookings')->insertGetId([
            'client_id' => $customerA->user_id,
            'service_id' => 1,
            'assigned_tech_id' => $tech->user_id,
            'lead_technician_id' => $tech->user_id,
            'scheduled_date' => now()->toDateTimeString(),
            'booking_status' => 'Completed',
            'units_data' => json_encode([
                ['brand' => 'Daikin', 'unit_type' => 'Wall-Mounted Split', 'capacity' => '1.5 HP', 'quantity' => 1],
            ]),
            'service_details' => json_encode(['company_supplied_unit' => true]),
            'created_at' => now(),
            'updated_at' => now(),
        ], 'booking_id');

        AcUnitOrder::create([
            'client_id' => $customerA->user_id,
            'ac_unit_id' => $unitWithWarranty,
            'installation_booking_id' => $bookingWithWarranty,
            'quantity' => 1,
            'unit_price' => 35000,
            'down_payment_amount' => 10000,
            'remaining_unit_balance' => 25000,
            'fulfillment_type' => 'delivery_installation',
            'order_status' => 'Completed',
        ]);

        $forecasting = app(ForecastingService::class);
        $forecasting->generateCustomerForecastForBooking($bookingWithWarranty);

        $unitRowA = DB::table('ac_units_inventory')->where('ac_unit_id', $unitWithWarranty)->first();
        $this->assertSame('Active', $unitRowA->warranty_status);
        $this->assertNotNull($unitRowA->warranty_start_date);
        $this->assertNotNull($unitRowA->warranty_expiry_date);

        $historyA = $forecasting->getCustomerPurchaseHistory($customerA);
        $this->assertCount(1, $historyA);
        $this->assertTrue((bool) $historyA[0]['has_warranty']);
        $this->assertNotEmpty($historyA[0]['remaining_ymd_label']);
        $this->assertStringContainsString('yr', $historyA[0]['remaining_ymd_label']);

        // PMS forecast created
        $this->assertTrue(
            ServiceForecast::where('user_id', $customerA->user_id)->exists(),
            'PMS service forecast should be generated upon completion.'
        );

        // 3. Test NO WARRANTY / N/A guard: unit with no warranty tiers & warranty_period = 0
        $customerB = $this->makeUser(6, ['given_name' => 'NoWarranty', 'last_name' => 'Buyer']);
        $unitNoWarranty = $this->createAcUnit([
            'warranty_period' => 0,
            'warranty_tiers' => json_encode([]),
            'warranty_status' => 'Not Applicable',
        ]);
        $bookingNoWarranty = (int) DB::table('bookings')->insertGetId([
            'client_id' => $customerB->user_id,
            'service_id' => 1,
            'assigned_tech_id' => $tech->user_id,
            'lead_technician_id' => $tech->user_id,
            'scheduled_date' => now()->toDateTimeString(),
            'booking_status' => 'Completed',
            'service_details' => json_encode(['company_supplied_unit' => true]),
            'created_at' => now(),
            'updated_at' => now(),
        ], 'booking_id');

        AcUnitOrder::create([
            'client_id' => $customerB->user_id,
            'ac_unit_id' => $unitNoWarranty,
            'installation_booking_id' => $bookingNoWarranty,
            'quantity' => 1,
            'unit_price' => 28000,
            'down_payment_amount' => 8000,
            'remaining_unit_balance' => 20000,
            'fulfillment_type' => 'delivery_installation',
            'order_status' => 'Completed',
        ]);

        $forecasting->generateCustomerForecastForBooking($bookingNoWarranty);

        $unitRowB = DB::table('ac_units_inventory')->where('ac_unit_id', $unitNoWarranty)->first();
        $this->assertSame('Not Applicable', $unitRowB->warranty_status);
        $this->assertNull($unitRowB->warranty_start_date);
        $this->assertNull($unitRowB->warranty_expiry_date);
        $this->assertEquals(
            0,
            DB::table('inventory_items')
                ->where('reserved_for_ac_unit_id', $unitNoWarranty)
                ->where('is_warranty_reserved', true)
                ->count()
        );

        $historyB = $forecasting->getCustomerPurchaseHistory($customerB);
        $this->assertCount(1, $historyB);
        $this->assertFalse((bool) $historyB[0]['has_warranty']);
        $this->assertSame('Not Applicable', $historyB[0]['warranty_status']);
        $this->assertSame('Not Applicable', $historyB[0]['warranty_overall_status']);
        $this->assertNull($historyB[0]['warranty_start_date']);
        $this->assertNull($historyB[0]['warranty_expiry_date']);
        $this->assertNull($historyB[0]['remaining_ymd_label']);
    }

    public function test_summary_calendar_technician_status_rbac_display_and_booking_assignment_guard(): void
    {
        $superAdmin = $this->makeUser(1, ['given_name' => 'Super', 'last_name' => 'Admin']);
        $manager = $this->makeUser(2, ['given_name' => 'Mina', 'last_name' => 'Manager']);
        $adminAsst = $this->makeUser(3, ['given_name' => 'Aris', 'last_name' => 'AdminAsst']);
        $tech1 = $this->makeUser(5, ['given_name' => 'Jun', 'last_name' => 'TechOne']);
        $tech2 = $this->makeUser(5, ['given_name' => 'Rey', 'last_name' => 'TechTwo']);
        $headTech = $this->makeUser(7, ['given_name' => 'Gil', 'last_name' => 'HeadTech']);
        $customer = $this->makeUser(6);

        $startYmd = $this->nextOpenWeekdayYmd(3);
        $endYmd = Carbon::parse($startYmd)->addDays(2)->toDateString();
        $monthKey = substr($startYmd, 0, 7);

        // 1. RBAC: Admin Assistant, Technician, Head Technician CANNOT create/delete statuses (403)
        foreach ([$adminAsst, $tech1, $headTech] as $nonMgr) {
            $this->actingAs($nonMgr)
                ->postJson('/calendar-summary/technician-status', [
                    'technician_id' => $tech1->user_id,
                    'status' => 'Leave',
                    'start_date' => $startYmd,
                    'end_date' => $endYmd,
                ])
                ->assertStatus(403);

            $this->actingAs($nonMgr)
                ->getJson("/calendar-summary?month={$monthKey}")
                ->assertOk()
                ->assertJsonPath('can_manage_technician_status', false);
        }

        // 2. Validation: Leave requires end_date
        $this->actingAs($manager)
            ->postJson('/manager/calendar-summary/technician-status', [
                'technician_id' => $tech1->user_id,
                'status' => 'Leave',
                'start_date' => $startYmd,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['end_date']);

        // 3. Manager sets Leave (3 days) -> appears under availability.unavailable & off on covered days
        $leaveRes = $this->actingAs($manager)
            ->postJson('/manager/calendar-summary/technician-status', [
                'technician_id' => $tech1->user_id,
                'status' => 'Leave',
                'start_date' => $startYmd,
                'end_date' => $endYmd,
                'reason' => 'Family medical leave',
            ]);
        $leaveRes->assertOk();
        $leaveId = (int) $leaveRes->json('data.id');
        $this->assertEquals(3, (int) $leaveRes->json('data.duration_days'));

        // Super Admin sets indefinite Suspended (end_date = null) on headTech
        $suspRes = $this->actingAs($superAdmin)
            ->postJson('/super-admin/calendar-summary/technician-status', [
                'technician_id' => $headTech->user_id,
                'status' => 'Suspended',
                'start_date' => $startYmd,
                'end_date' => null,
                'reason' => 'Safety review',
            ]);
        $suspRes->assertOk();
        $this->assertNull($suspRes->json('data.end_date'));

        // Calendar Summary reflects unavailable technicians & can_manage_technician_status = true for Manager
        $calRes = $this->actingAs($manager)->getJson("/manager/calendar-summary?month={$monthKey}");
        $calRes->assertOk()->assertJsonPath('can_manage_technician_status', true);
        $dayAvail = $calRes->json("days.{$startYmd}.availability");
        $unavailIds = collect($dayAvail['unavailable'] ?? [])->pluck('user_id')->all();
        $availIds = collect($dayAvail['available'] ?? [])->pluck('user_id')->all();
        $this->assertContains($tech1->user_id, $unavailIds);
        $this->assertContains($headTech->user_id, $unavailIds);
        $this->assertNotContains($tech1->user_id, $availIds);

        // Non-manager cannot delete status
        $this->actingAs($adminAsst)
            ->deleteJson("/calendar-summary/technician-status/{$leaveId}")
            ->assertStatus(403);

        // 4. Booking Assignment Guard: silently assigning tech1 on a blocked Leave date fails 422
        $bookingId = (int) DB::table('bookings')->insertGetId([
            'client_id' => $customer->user_id,
            'service_id' => 3,
            'scheduled_date' => "{$startYmd} 09:00:00",
            'booking_status' => 'Pending',
            'created_at' => now(),
            'updated_at' => now(),
        ], 'booking_id');

        $this->actingAs($manager)
            ->patchJson("/manager/bookings/{$bookingId}/approve", [
                'booking_status' => 'Approved',
                'lead_technician_id' => $tech1->user_id,
                'assistant_technician_id' => $tech2->user_id,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['lead_technician_id']);

        // 5. Manager clears Leave status -> technician becomes available and booking assignment succeeds!
        $this->actingAs($manager)
            ->deleteJson("/manager/calendar-summary/technician-status/{$leaveId}")
            ->assertOk();

        $this->assertFalse((bool) TechnicianStatusSchedule::find($leaveId)->is_active);

        $this->actingAs($manager)
            ->patchJson("/manager/bookings/{$bookingId}/approve", [
                'booking_status' => 'Approved',
                'lead_technician_id' => $tech1->user_id,
                'assistant_technician_id' => $tech2->user_id,
            ])
            ->assertOk();
    }

    public function test_ocular_checklist_final_completion_by_admin_assistant_completes_booking_and_tracks_approver_completer_names(): void
    {
        $manager = $this->makeUser(2, ['given_name' => 'Elena', 'last_name' => 'Manager']);
        $adminAsst = $this->makeUser(3, ['given_name' => 'Kira', 'last_name' => 'Assistant']);
        $toolsMan = $this->makeUser(4, ['given_name' => 'Nino', 'last_name' => 'Tools']);
        $ocularTech = $this->makeUser(5, ['given_name' => 'Danilo', 'last_name' => 'Ramos']);
        $customer = $this->makeUser(6, ['given_name' => 'Anton', 'last_name' => 'Client']);

        $ocularDateYmd = $this->nextOpenWeekdayYmd(2);
        $slotsBeforeOcular = \App\Http\Controllers\SuperAdmin\SuperAdminBaseController::getDateScheduleSummary($ocularDateYmd, null, true)['slots_used'];

        $ocularBookingId = (int) DB::table('bookings')->insertGetId([
            'client_id' => $customer->user_id,
            'service_id' => 4,
            'assigned_tech_id' => $ocularTech->user_id,
            'lead_technician_id' => $ocularTech->user_id,
            'scheduled_date' => $ocularDateYmd . ' 09:00:00',
            'booking_status' => 'Approved',
            'service_order_status' => 'Pending Inspection',
            'service_details' => json_encode([
                'is_ocular_inspection' => true,
                'inspection_status' => 'Pending Inspection',
                'ocular_personnel' => [
                    [
                        'user_id' => $ocularTech->user_id,
                        'full_name' => 'Danilo Ramos',
                        'role_id' => 5,
                        'personnel_role' => 'technician',
                    ],
                ],
            ]),
            'created_at' => now(),
            'updated_at' => now(),
        ], 'booking_id');

        DB::table('schedule')->insert([
            'technician_id' => $ocularTech->user_id,
            'scheduled_booking_id' => $ocularBookingId,
            'start_time' => $ocularDateYmd . ' 09:00:00',
            'end_time' => $ocularDateYmd . ' 11:00:00',
        ]);

        // While ocular inspection is active, it occupies 1 daily slot and marks the technician assigned
        $summaryWhileActive = \App\Http\Controllers\SuperAdmin\SuperAdminBaseController::getDateScheduleSummary($ocularDateYmd, null, true);
        $this->assertEquals($slotsBeforeOcular + 1, $summaryWhileActive['slots_used']);
        $this->assertContains($ocularTech->user_id, $summaryWhileActive['assigned_tech_ids']);
        $configWhileActive = \App\Http\Controllers\Customer\CustomerBookingController::buildScheduleConfig();
        $this->assertEquals($slotsBeforeOcular + 1, (int) ($configWhileActive['daily_slot_counts'][$ocularDateYmd] ?? 0));
        $this->assertTrue(
            collect($configWhileActive['bookings_by_date'][$ocularDateYmd] ?? [])->contains('booking_id', $ocularBookingId)
        );

        $toolId = (int) DB::table('inventory_items')->insertGetId([
            'item_name' => 'Laser Distance Meter ' . rand(10, 99),
            'item_type' => 'Tool',
            'inventory_mode' => 'worker',
            'tool_subtype' => 'hand',
            'quantity_on_hand' => 5,
            'initial_stock' => 5,
            'reorder_level' => 1,
            'unit' => 'pc',
            'status' => 'Available',
            'created_at' => now(),
            'last_updated' => now(),
        ], 'item_id');

        // 1. Tech creates tools checklist
        $clRes = $this->actingAs($ocularTech)->postJson('/technician/checklists', [
            'booking_id' => $ocularBookingId,
            'notes' => 'Ocular inspection tools',
            'items' => [
                ['item_id' => $toolId, 'quantity' => 1],
            ],
        ]);
        $clRes->assertStatus(201);
        $checklistId = (int) $clRes->json('data.checklist_id');
        $checklistItemId = (int) DB::table('tool_checklist_items')->where('checklist_id', $checklistId)->value('id');

        // 2. Tools Man partialApprove -> Manager approve
        $this->actingAs($toolsMan)
            ->patchJson("/tools-man/checklists/{$checklistId}/partial-approve")
            ->assertOk();

        $this->actingAs($manager)
            ->patchJson("/manager/checklists/{$checklistId}/approve")
            ->assertOk();

        $this->assertSame('In-Progress', DB::table('bookings')->where('booking_id', $ocularBookingId)->value('booking_status'));

        // 3. Tech returns tools -> Tools Man partialComplete -> Admin Assistant final complete
        $this->actingAs($ocularTech)
            ->patchJson("/technician/checklists/{$checklistId}/items/{$checklistItemId}/status", [
                'status' => 'returned',
            ])
            ->assertOk();

        $this->actingAs($toolsMan)
            ->postJson("/tools-man/checklists/{$checklistId}/partial-complete")
            ->assertOk();

        $this->actingAs($adminAsst)
            ->postJson("/admin-assistant/checklists/{$checklistId}/complete")
            ->assertOk();

        // Ocular booking MUST automatically transition to Completed (not stuck on In-Progress / Pending Inspection)
        $bookingRow = DB::table('bookings')->where('booking_id', $ocularBookingId)->first();
        $this->assertSame('Completed', $bookingRow->booking_status);
        $this->assertSame('Completed', $bookingRow->service_order_status);

        // Daily slot and technician schedule MUST be released and available again!
        $this->assertEquals(0, DB::table('schedule')->where('scheduled_booking_id', $ocularBookingId)->count());
        $summaryAfterComplete = \App\Http\Controllers\SuperAdmin\SuperAdminBaseController::getDateScheduleSummary($ocularDateYmd, null, true);
        $this->assertEquals($slotsBeforeOcular, $summaryAfterComplete['slots_used']);
        $this->assertNotContains($ocularTech->user_id, $summaryAfterComplete['assigned_tech_ids']);

        $configAfterComplete = \App\Http\Controllers\Customer\CustomerBookingController::buildScheduleConfig();
        $this->assertEquals($slotsBeforeOcular, (int) ($configAfterComplete['daily_slot_counts'][$ocularDateYmd] ?? 0));
        $this->assertFalse(
            collect($configAfterComplete['bookings_by_date'][$ocularDateYmd] ?? [])->contains('booking_id', $ocularBookingId)
        );

        // Calendar Summary also reflects the ocular technician as available again on that date
        $calAfter = $this->actingAs($manager)->getJson('/manager/calendar-summary?month=' . substr($ocularDateYmd, 0, 7));
        $calAfter->assertOk();
        $this->assertTrue(
            collect($calAfter->json("days.{$ocularDateYmd}.availability.available") ?? [])->contains('user_id', $ocularTech->user_id)
        );

        // Verify approver & completer names exposed across Customer bookings, Admin Assistant ocular-inspections, and Checklists
        $custBookingsRes = $this->actingAs($customer)->getJson('/customer/bookings');
        $custBookingsRes->assertOk();
        $custBooking = collect($custBookingsRes->json('data'))->firstWhere('booking_id', $ocularBookingId);
        $this->assertNotNull($custBooking);
        $this->assertSame('Completed', $custBooking['booking_status']);
        $this->assertSame('Completed', $custBooking['service_order_status']);
        $this->assertStringContainsString('Elena', (string) ($custBooking['checklist_approved_by_name'] ?? ''));
        $this->assertStringContainsString('Kira', (string) ($custBooking['checklist_completed_by_name'] ?? ''));

        $ocularIdxRes = $this->actingAs($adminAsst)->getJson('/admin-assistant/ocular-inspections');
        $ocularIdxRes->assertOk();
        $ocularEntry = collect($ocularIdxRes->json('data'))->firstWhere('booking_id', $ocularBookingId);
        $this->assertNotNull($ocularEntry);
        $this->assertStringContainsString('Elena', (string) ($ocularEntry['checklist']['approved_by_name'] ?? ''));
        $this->assertStringContainsString('Kira', (string) ($ocularEntry['checklist']['completed_by_name'] ?? ''));

        $clIdxRes = $this->actingAs($adminAsst)->getJson('/admin-assistant/checklist-approvals');
        $clIdxRes->assertOk();
        $clEntry = collect($clIdxRes->json('data'))->firstWhere('checklist_id', $checklistId);
        $this->assertNotNull($clEntry);
        $this->assertStringContainsString('Elena', (string) ($clEntry['approved_by_name'] ?? ''));
        $this->assertStringContainsString('Kira', (string) ($clEntry['completed_by_name'] ?? ''));
    }

    public function test_customer_my_orders_staff_ac_unit_orders_full_details_and_down_payment_review_undo(): void
    {
        $customer = $this->makeUser(6, [
            'given_name' => 'Christshan',
            'last_name' => 'Cablinda',
            'email' => 'christshan.' . uniqid() . '@example.com',
            'contact_number' => '09171234567',
        ]);
        $adminAsst = $this->makeUser(3, ['given_name' => 'Liza', 'last_name' => 'Reviewer']);
        $ocularTech = $this->makeUser(5, ['given_name' => 'Danilo', 'last_name' => 'Ramos']);

        $acUnitId = $this->createAcUnit(['selling_price' => 34999.00]);
        [$ocularBookingId, $recId] = $this->createOcularContext($customer, $ocularTech, $acUnitId);

        $gcashRef = 'GCASHUNDO' . rand(100000, 999999);

        // Customer submits down payment
        $createRes = $this->actingAs($customer)->post("/customer/bookings/{$ocularBookingId}/ac-unit-order", [
            'recommendation_id' => $recId,
            'payment_method' => 'GCash',
            'down_payment_amount' => 34999,
            'reference_number' => $gcashRef,
            'sender_name' => 'Christshan Cablinda',
            'receipt_image' => UploadedFile::fake()->image('dp_undo_proof.jpg'),
        ], ['Accept' => 'application/json']);
        $createRes->assertStatus(201);
        $orderId = (int) $createRes->json('data.order_id');

        // 1. Customer "My Orders" endpoint returns this order cleanly
        $myOrdersRes = $this->actingAs($customer)->getJson('/customer/unit-orders');
        $myOrdersRes->assertOk();
        $custOrder = collect($myOrdersRes->json('data'))->firstWhere('order_id', $orderId);
        $this->assertNotNull($custOrder);
        $this->assertSame('Pending Down Payment Review', $custOrder['order_status']);
        $this->assertGreaterThanOrEqual(1, (int) $myOrdersRes->json('counts.pending_dp_review'));

        // 2. Staff "AC Unit Orders" endpoint returns full verifiable details
        $staffOrdersRes = $this->actingAs($adminAsst)->getJson('/admin-assistant/unit-orders');
        $staffOrdersRes->assertOk();
        $staffOrder = collect($staffOrdersRes->json('data'))->firstWhere('order_id', $orderId);
        $this->assertNotNull($staffOrder);
        $this->assertSame($customer->email, $staffOrder['client_email']);
        $this->assertNotEmpty($staffOrder['client_contact_number']);
        $this->assertNotEmpty($staffOrder['delivery_address']);
        $this->assertSame($gcashRef, $staffOrder['reference_number']);
        $this->assertSame('Christshan Cablinda', $staffOrder['sender_name']);
        $this->assertNotEmpty($staffOrder['down_payment_receipt_url']);
        $this->assertFalse((bool) $staffOrder['can_undo_down_payment_review']);

        // 3. Approve DP -> AR receipt issued, can_undo_down_payment_review = true
        $approveRes = $this->actingAs($adminAsst)
            ->postJson("/admin-assistant/unit-orders/{$orderId}/review-down-payment", [
                'decision' => 'approve',
            ]);
        $approveRes->assertOk();
        $this->assertSame('Pending Fulfillment Selection', $approveRes->json('data.order_status'));
        $this->assertTrue((bool) $approveRes->json('data.can_undo_down_payment_review'));
        $this->assertStringContainsString('Liza', (string) $approveRes->json('data.down_payment_reviewed_by_name'));

        $firstReceiptId = (int) DB::table('receipts')
            ->where('source_type', 'ac_unit_order')
            ->where('source_id', $orderId)
            ->value('receipt_id');
        $this->assertGreaterThan(0, $firstReceiptId);

        // 4. Undo accidental Approve DP -> reverts to Pending Down Payment Review & voids AR receipt cleanly
        $undoApproveRes = $this->actingAs($adminAsst)
            ->postJson("/admin-assistant/unit-orders/{$orderId}/undo-down-payment-review");
        $undoApproveRes->assertOk();
        $this->assertSame('Pending Down Payment Review', $undoApproveRes->json('data.order_status'));
        $this->assertSame('Pending Review', $undoApproveRes->json('data.down_payment_status'));
        $this->assertFalse((bool) $undoApproveRes->json('data.can_undo_down_payment_review'));

        $voidedReceipt = DB::table('receipts')->where('receipt_id', $firstReceiptId)->first();
        $this->assertSame('Voided', $voidedReceipt->status);
        $this->assertNull($voidedReceipt->active_gcash_reference);

        // 5. Reject DP -> Undo accidental Reject -> reverts to Pending Down Payment Review
        $rejectRes = $this->actingAs($adminAsst)
            ->postJson("/admin-assistant/unit-orders/{$orderId}/review-down-payment", [
                'decision' => 'reject',
                'reason' => 'Accidental click test',
            ]);
        $rejectRes->assertOk();
        $this->assertSame('Down Payment Rejected', $rejectRes->json('data.order_status'));
        $this->assertTrue((bool) $rejectRes->json('data.can_undo_down_payment_review'));

        $undoRejectRes = $this->actingAs($adminAsst)
            ->postJson("/admin-assistant/unit-orders/{$orderId}/undo-down-payment-review");
        $undoRejectRes->assertOk();
        $this->assertSame('Pending Down Payment Review', $undoRejectRes->json('data.order_status'));

        // 6. Re-approve DP cleanly with the SAME GCash ref (fresh AR issued without duplicate ref error)
        $reApproveRes = $this->actingAs($adminAsst)
            ->postJson("/admin-assistant/unit-orders/{$orderId}/review-down-payment", [
                'decision' => 'approve',
            ]);
        $reApproveRes->assertOk();
        $this->assertSame('Pending Fulfillment Selection', $reApproveRes->json('data.order_status'));
        $this->assertNotNull($reApproveRes->json('receipt'));

        // 7. Once customer selects fulfillment, Undo is locked (422)
        $this->actingAs($customer)
            ->postJson("/customer/unit-orders/{$orderId}/fulfillment", [
                'fulfillment_type' => 'delivery_installation',
            ])
            ->assertOk();

        $this->actingAs($adminAsst)
            ->postJson("/admin-assistant/unit-orders/{$orderId}/undo-down-payment-review")
            ->assertStatus(422);

        // 8. Staff can edit Lead Technician away from Ocular Tech & add multiple additional technicians
        $altLead = $this->makeUser(5, ['given_name' => 'Gino', 'last_name' => 'AltLead']);
        $extraA = $this->makeUser(5, ['given_name' => 'Miko', 'last_name' => 'ExtraA']);
        $extraB = $this->makeUser(5, ['given_name' => 'Rico', 'last_name' => 'ExtraB']);
        $schedDate = $this->nextOpenWeekdayYmd(5);

        $editLeadRes = $this->actingAs($adminAsst)
            ->postJson("/admin-assistant/unit-orders/{$orderId}/schedule-installation", [
                'scheduled_date' => $schedDate,
                'preferred_time' => '09:00',
                'lead_technician_id' => $altLead->user_id,
                'additional_technician_ids' => [$extraA->user_id, $extraB->user_id],
            ]);
        $editLeadRes->assertOk();
        $this->assertEquals($altLead->user_id, (int) $editLeadRes->json('booking.lead_technician_id'));
        $this->assertCount(2, $editLeadRes->json('booking.additional_technicians'));
        $this->assertEquals(3, DB::table('schedule')->where('scheduled_booking_id', (int) $editLeadRes->json('booking.booking_id'))->count());
    }
}
