<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\DisabledBookingDate;
use App\Models\ServiceForecast;
use App\Models\TechnicianCertification;
use App\Models\User;
use App\Services\ForecastingService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MyCustomersWarrantyAndCalendarSummaryTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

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
        ]);
    }

    private function makeUser(int $roleId, array $overrides = []): User
    {
        return User::factory()->create(array_merge([
            'role_id' => $roleId,
            'given_name' => 'Role' . $roleId,
            'last_name' => 'Tester',
            'address' => '123 Main St, Tetuan, Zamboanga City, Zamboanga del Sur',
            'contact_number' => '0917' . rand(1000000, 9999999),
            'is_active' => true,
            'email_verified_at' => now(),
        ], $overrides));
    }

    public function test_role_access_enforcement_for_my_customers_and_calendar_summary(): void
    {
        $superAdmin = $this->makeUser(1);
        $manager = $this->makeUser(2);
        $adminAssistant = $this->makeUser(3);
        $toolsMan = $this->makeUser(4);
        $technician = $this->makeUser(5);
        $customer = $this->makeUser(6);
        $headTech = $this->makeUser(7);

        $forecast = ServiceForecast::create([
            'user_id' => $customer->user_id,
            'source_service_name' => 'Cleaning / Preventive Maintenance',
            'recommended_service_id' => 3,
            'recommended_service_name' => 'Cleaning / Preventive Maintenance',
            'unit_summary' => 'Daikin Split 1.5 HP',
            'last_service_date' => now()->subMonths(2)->toDateString(),
            'predicted_due_date' => now()->addDays(20)->toDateString(),
            'base_interval_days' => 90,
            'adjusted_interval_days' => 90,
            'urgency_level' => 'Upcoming',
        ]);

        // Tools Man: ALLOWED on My Customers, FORBIDDEN (403) on Calendar Summary
        $this->actingAs($toolsMan)->getJson('/tools-man/my-customers')->assertOk();
        $this->actingAs($toolsMan)->getJson('/my-customers')->assertOk();
        $this->actingAs($toolsMan)->getJson('/calendar-summary')->assertStatus(403);
        $this->actingAs($toolsMan)->getJson('/manager/calendar-summary')->assertStatus(403);
        $this->actingAs($toolsMan)
            ->patchJson("/calendar-summary/forecasts/{$forecast->forecast_id}", [
                'next_service_date' => now()->addDays(25)->toDateString(),
            ])
            ->assertStatus(403);

        // Customer: FORBIDDEN (403) on BOTH
        $this->actingAs($customer)->getJson('/my-customers')->assertStatus(403);
        $this->actingAs($customer)->getJson('/calendar-summary')->assertStatus(403);
        $this->actingAs($customer)->getJson('/tools-man/my-customers')->assertStatus(403);

        // Permitted roles: Super Admin, Manager, Admin Assistant, Technician, Head Technician
        $rolePrefixes = [
            [$superAdmin, '/super-admin'],
            [$manager, '/manager'],
            [$adminAssistant, '/admin-assistant'],
            [$technician, '/technician'],
            [$headTech, '/head-technician'],
        ];

        foreach ($rolePrefixes as $idx => [$user, $prefix]) {
            $this->actingAs($user)->getJson("{$prefix}/my-customers")->assertOk();
            $this->actingAs($user)->getJson("{$prefix}/calendar-summary")->assertOk();

            $targetDate = now()->addDays(30 + $idx)->toDateString();
            $this->actingAs($user)
                ->patchJson("{$prefix}/calendar-summary/forecasts/{$forecast->forecast_id}", [
                    'next_service_date' => $targetDate,
                    'note' => "Adjusted by role {$user->role_id}",
                ])
                ->assertOk()
                ->assertJsonPath('data.predicted_due_date', $targetDate);
        }
    }

    public function test_dynamic_multi_tier_warranty_on_hand_order_based_and_snapshot_preservation(): void
    {
        $superAdmin = $this->makeUser(1);
        $adminAssistant = $this->makeUser(3);
        $customer = $this->makeUser(6, ['given_name' => 'Elena', 'last_name' => 'Santos']);

        // 1. Create On-Hand AC unit with ONLY applicable tiers (7-day replacement + 5-yr compressor)
        $onHandRes = $this->actingAs($superAdmin)->postJson('/super-admin/ac-units', [
            'brand' => 'Daikin',
            'model' => 'FTKQ-35TV',
            'serial_number' => 'SN-OH-' . uniqid(),
            'horsepower' => 1.5,
            'ac_type' => 'Split',
            'motor_type' => 'Inverter',
            'refrigerant_type' => 'R32',
            'purchase_price' => 28000,
            'selling_price' => 35000,
            'purchase_date' => now()->toDateString(),
            'status' => 'Available',
            'warranty_tiers' => [
                [
                    'type' => 'outright_replacement',
                    'label' => 'Outright Replacement',
                    'duration_value' => 7,
                    'duration_unit' => 'days',
                ],
                [
                    'type' => 'compressor_condenser',
                    'label' => 'Compressor / Condenser',
                    'duration_value' => 5,
                    'duration_unit' => 'years',
                    'notes' => 'Factory seal required',
                ],
            ],
        ]);

        $onHandRes->assertStatus(201);
        $onHandUnitId = (int) $onHandRes->json('data.ac_unit_id');
        $this->assertCount(2, $onHandRes->json('data.warranty_tiers'));
        $this->assertEquals(60, (int) $onHandRes->json('data.warranty_period'));

        // 2. Create Order-Based AC unit via Admin Assistant with Parts & Labor + Parts Only
        $orderBaseRes = $this->actingAs($adminAssistant)->postJson('/admin-assistant/ac-units', [
            'brand' => 'Carrier',
            'model' => 'XPower Gold 3',
            'serial_number' => 'SN-OB-' . uniqid(),
            'horsepower' => 2.0,
            'ac_type' => 'Split',
            'motor_type' => 'Inverter',
            'purchase_price' => 36000,
            'selling_price' => 44000,
            'purchase_date' => now()->toDateString(),
            'status' => 'Order Base',
            'warranty_tiers' => [
                [
                    'type' => 'parts_and_labor',
                    'label' => 'Parts & Labor',
                    'duration_value' => 1,
                    'duration_unit' => 'years',
                ],
                [
                    'type' => 'parts_only',
                    'label' => 'Parts Only',
                    'duration_value' => 2,
                    'duration_unit' => 'years',
                ],
            ],
        ]);

        $orderBaseRes->assertStatus(201);
        $orderBaseId = (int) $orderBaseRes->json('data.ac_unit_id');
        $this->assertCount(2, $orderBaseRes->json('data.warranty_tiers'));
        $this->assertEquals(24, (int) $orderBaseRes->json('data.warranty_period'));

        // Edit Order-Based unit to explicit No Warranty (empty tiers)
        $this->actingAs($adminAssistant)->patchJson("/admin-assistant/ac-units/{$orderBaseId}", [
            'warranty_tiers' => [],
        ])->assertOk();

        $indexRes = $this->actingAs($adminAssistant)->getJson('/admin-assistant/ac-units')->assertOk();
        $editedOb = collect($indexRes->json('data'))->firstWhere('ac_unit_id', $orderBaseId);
        $this->assertFalse($editedOb['has_warranty']);
        $this->assertSame('None', $editedOb['warranty_overall_status']);
        $this->assertSame([], $editedOb['warranty_tiers']);

        // 3. Sell the On-Hand unit to customer -> snapshots warranty_tiers_snapshot into inventory_sales
        $this->actingAs($superAdmin)->patchJson("/super-admin/ac-units/{$onHandUnitId}", [
            'status' => 'Sold',
            'client_id' => $customer->user_id,
            'customer_name' => $customer->name,
            'customer_contact' => $customer->contact_number,
            'payment_method' => 'Cash',
            'selling_price' => 35000,
            'warranty_start_date' => now()->subDays(10)->toDateString(),
        ])->assertOk();

        // Now modify the inventory unit's warranty_tiers to something completely different
        $this->actingAs($superAdmin)->patchJson("/super-admin/ac-units/{$onHandUnitId}", [
            'warranty_tiers' => [
                [
                    'type' => 'parts_only',
                    'label' => 'Altered Inventory Tier',
                    'duration_value' => 3,
                    'duration_unit' => 'months',
                ],
            ],
        ])->assertOk();

        // Customer's WarrantyTracking & My Customers detail MUST still reflect the historical snapshot!
        $history = app(ForecastingService::class)->getCustomerPurchaseHistory($customer);
        $purchased = collect($history)->firstWhere('ac_unit_id', $onHandUnitId);
        $this->assertNotNull($purchased);
        $this->assertTrue($purchased['has_warranty']);
        $this->assertCount(2, $purchased['warranty_tiers']);
        $tierLabels = array_column($purchased['warranty_tiers'], 'label');
        $this->assertEquals(['Outright Replacement', 'Compressor / Condenser'], $tierLabels);
        // 7-day replacement started 10 days ago => Expired; 5-yr compressor => Active; Overall => Active
        $this->assertSame('Expired', $purchased['warranty_tiers'][0]['status']);
        $this->assertSame('Active', $purchased['warranty_tiers'][1]['status']);
        $this->assertSame('Active', $purchased['warranty_overall_status']);

        // Same coverage in My Customers detail view
        $detailRes = $this->actingAs($superAdmin)
            ->getJson("/super-admin/my-customers/{$customer->user_id}")
            ->assertOk();
        $detailUnit = collect($detailRes->json('units'))->firstWhere('ac_unit_id', $onHandUnitId);
        $this->assertNotNull($detailUnit);
        $this->assertEquals(['Outright Replacement', 'Compressor / Condenser'], array_column($detailUnit['warranty_tiers'], 'label'));
    }

    public function test_customer_masterlist_filtering_and_technician_my_serviced_scope(): void
    {
        $manager = $this->makeUser(2);
        $tech = $this->makeUser(5, ['given_name' => 'Marco', 'last_name' => 'Tech']);

        $resCust = $this->makeUser(6, [
            'given_name' => 'AlphaRes',
            'last_name' => 'UniqueCust',
            'account_type' => 'individual',
            'address' => 'Purok 2, Ayala, Zamboanga City, Zamboanga del Sur',
        ]);

        $bizCust = $this->makeUser(6, [
            'given_name' => 'BetaRep',
            'last_name' => 'CorpUser',
            'account_type' => 'business',
            'company_name' => 'ColdWave Hotel Corp',
            'verification_status' => 'Verified',
            'address' => 'Mayor Jaldon, Canelar, Zamboanga City, Zamboanga del Sur',
        ]);

        // Residential customer: Daikin Split unit with Expiring Soon warranty + Overdue PMS + serviced by $tech
        $unit1Id = DB::table('ac_units_inventory')->insertGetId([
            'brand' => 'Daikin',
            'model' => 'FilterTest-1',
            'serial_number' => 'SN-FILT-1-' . uniqid(),
            'horsepower' => 1.5,
            'ac_type' => 'Split',
            'motor_type' => 'Inverter',
            'purchase_price' => 20000,
            'selling_price' => 25000,
            'purchase_date' => now()->subMonths(12)->toDateString(),
            'warranty_period' => 12,
            'warranty_tiers' => json_encode([
                ['type' => 'parts_and_labor', 'label' => 'Parts & Labor', 'duration_value' => 1, 'duration_unit' => 'years'],
            ]),
            'warranty_start_date' => now()->subYear()->addDays(10)->toDateString(),
            'status' => 'Sold',
            'customer_name' => $resCust->name,
            'created_at' => now(),
            'updated_at' => now(),
        ], 'ac_unit_id');

        DB::table('inventory_sales')->insert([
            'sale_type' => 'ac_unit',
            'ac_unit_id' => $unit1Id,
            'client_id' => $resCust->user_id,
            'item_name' => 'Daikin FilterTest-1',
            'brand' => 'Daikin',
            'model' => 'FilterTest-1',
            'serial_number' => 'SN-FILT-1',
            'sub_category' => 'Split',
            'item_type' => 'AC Unit',
            'quantity' => 1,
            'unit' => 'unit',
            'cost_price' => 20000,
            'unit_price' => 25000,
            'total_amount' => 25000,
            'profit' => 5000,
            'payment_method' => 'Cash',
            'payment_status' => 'Paid',
            'customer_name' => $resCust->name,
            'warranty_period' => 12,
            'warranty_tiers_snapshot' => json_encode([
                ['type' => 'parts_and_labor', 'label' => 'Parts & Labor', 'duration_value' => 1, 'duration_unit' => 'years'],
            ]),
            'warranty_start_date' => now()->subYear()->addDays(10)->toDateString(),
            'sold_at' => now()->subYear()->addDays(10),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Booking::create([
            'client_id' => $resCust->user_id,
            'service_id' => 3,
            'assigned_tech_id' => $tech->user_id,
            'scheduled_date' => now()->subMonths(4),
            'booking_status' => 'Completed',
            'notes' => 'Completed cleaning',
        ]);

        ServiceForecast::create([
            'user_id' => $resCust->user_id,
            'source_service_name' => 'Cleaning / Preventive Maintenance',
            'recommended_service_id' => 3,
            'recommended_service_name' => 'Cleaning / Preventive Maintenance',
            'unit_summary' => 'Daikin Split',
            'last_service_date' => now()->subMonths(4)->toDateString(),
            'predicted_due_date' => now()->subDays(5)->toDateString(),
            'base_interval_days' => 90,
            'adjusted_interval_days' => 90,
            'urgency_level' => 'Overdue',
        ]);

        // Business customer: Koppel Window unit with Expired warranty + Upcoming PMS (not serviced by $tech)
        $unit2Id = DB::table('ac_units_inventory')->insertGetId([
            'brand' => 'Koppel',
            'model' => 'KW-200',
            'serial_number' => 'SN-FILT-2-' . uniqid(),
            'horsepower' => 2.0,
            'ac_type' => 'Window',
            'motor_type' => 'Non-Inverter',
            'purchase_price' => 15000,
            'selling_price' => 19000,
            'purchase_date' => now()->subYears(3)->toDateString(),
            'warranty_period' => 12,
            'warranty_tiers' => json_encode([
                ['type' => 'parts_and_labor', 'label' => 'Parts & Labor', 'duration_value' => 1, 'duration_unit' => 'years'],
            ]),
            'warranty_start_date' => now()->subYears(2)->toDateString(),
            'status' => 'Sold',
            'customer_name' => $bizCust->name,
            'created_at' => now(),
            'updated_at' => now(),
        ], 'ac_unit_id');

        DB::table('inventory_sales')->insert([
            'sale_type' => 'ac_unit',
            'ac_unit_id' => $unit2Id,
            'client_id' => $bizCust->user_id,
            'item_name' => 'Koppel KW-200',
            'brand' => 'Koppel',
            'model' => 'KW-200',
            'serial_number' => 'SN-FILT-2',
            'sub_category' => 'Window',
            'item_type' => 'AC Unit',
            'quantity' => 1,
            'unit' => 'unit',
            'cost_price' => 15000,
            'unit_price' => 19000,
            'total_amount' => 19000,
            'profit' => 4000,
            'payment_method' => 'GCash',
            'payment_status' => 'Paid',
            'customer_name' => $bizCust->name,
            'warranty_period' => 12,
            'warranty_tiers_snapshot' => json_encode([
                ['type' => 'parts_and_labor', 'label' => 'Parts & Labor', 'duration_value' => 1, 'duration_unit' => 'years'],
            ]),
            'warranty_start_date' => now()->subYears(2)->toDateString(),
            'sold_at' => now()->subYears(2),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        ServiceForecast::create([
            'user_id' => $bizCust->user_id,
            'source_service_name' => 'Cleaning / Preventive Maintenance',
            'recommended_service_id' => 3,
            'recommended_service_name' => 'Cleaning / Preventive Maintenance',
            'unit_summary' => 'Koppel Window',
            'last_service_date' => now()->subMonth()->toDateString(),
            'predicted_due_date' => now()->addMonths(2)->toDateString(),
            'base_interval_days' => 90,
            'adjusted_interval_days' => 90,
            'urgency_level' => 'Upcoming',
        ]);

        // Filter: Business + Expired + Brand Koppel + Unit Type Window + PMS Upcoming
        $bizRes = $this->actingAs($manager)->getJson('/manager/my-customers?' . http_build_query([
            'search' => 'ColdWave',
            'customer_type' => 'business',
            'warranty_status' => 'expired',
            'brand' => 'Koppel',
            'unit_type' => 'Window',
            'pms_status' => 'upcoming',
        ]))->assertOk();

        $bizIds = array_column($bizRes->json('data'), 'user_id');
        $this->assertContains($bizCust->user_id, $bizIds);
        $this->assertNotContains($resCust->user_id, $bizIds);

        // Filter: Residential + Expiring Soon + Daikin + Split + Overdue PMS
        $resRes = $this->actingAs($manager)->getJson('/manager/my-customers?' . http_build_query([
            'search' => 'AlphaRes',
            'customer_type' => 'residential',
            'warranty_status' => 'expiring_soon',
            'brand' => 'Daikin',
            'unit_type' => 'Split',
            'pms_status' => 'overdue',
        ]))->assertOk();

        $resIds = array_column($resRes->json('data'), 'user_id');
        $this->assertContains($resCust->user_id, $resIds);
        $this->assertNotContains($bizCust->user_id, $resIds);

        // Technician convenience filter: My Serviced
        $myServicedRes = $this->actingAs($tech)->getJson('/technician/my-customers?scope=my_serviced')->assertOk();
        $servicedIds = array_column($myServicedRes->json('data'), 'user_id');
        $this->assertContains($resCust->user_id, $servicedIds);
        $this->assertNotContains($bizCust->user_id, $servicedIds);
    }

    public function test_calendar_summary_layers_and_pms_date_edit_syncs_with_forecasting_service(): void
    {
        $manager = $this->makeUser(2);
        $tech = $this->makeUser(5, ['given_name' => 'Rico', 'last_name' => 'FieldTech']);
        $customer = $this->makeUser(6, ['given_name' => 'Nora', 'last_name' => 'CalCustomer']);

        $tz = config('app.timezone', 'Asia/Manila');
        $targetDay = Carbon::now($tz)->addDays(5)->startOfDay();
        if ($targetDay->isSunday()) {
            $targetDay->addDay();
        }
        $monthKey = $targetDay->format('Y-m');
        $dateStr = $targetDay->toDateString();

        // Active booking for $tech on $targetDay
        Booking::create([
            'client_id' => $customer->user_id,
            'service_id' => 3,
            'assigned_tech_id' => $tech->user_id,
            'scheduled_date' => $targetDay->copy()->setTime(10, 0),
            'booking_status' => 'Approved',
            'notes' => 'Scheduled maintenance',
        ]);

        // Technician certification expiring on $targetDay
        TechnicianCertification::create([
            'user_id' => $tech->user_id,
            'certification_name' => 'TESDA RAC NC II',
            'issuing_body' => 'TESDA',
            'certificate_number' => 'NCII-' . uniqid(),
            'issued_date' => now()->subYears(2)->toDateString(),
            'expiry_date' => $dateStr,
            'renewal_lead_days' => 30,
            'status' => 'Expiring Soon',
        ]);

        // Disabled date in same month (pick a different day in same month)
        $disabledDay = $targetDay->day < 25
            ? $targetDay->copy()->addDays(2)
            : $targetDay->copy()->subDays(2);
        DisabledBookingDate::updateOrCreate(
            ['disabled_date' => $disabledDay->toDateString()],
            ['reason' => 'Company Holiday', 'disabled_by_user_id' => $manager->user_id]
        );

        // PMS Forecast on $targetDay with previous reminder timestamps set
        $forecast = ServiceForecast::create([
            'user_id' => $customer->user_id,
            'source_service_name' => 'Cleaning / Preventive Maintenance',
            'recommended_service_id' => 3,
            'recommended_service_name' => 'Cleaning / Preventive Maintenance',
            'unit_summary' => 'Panasonic 1.5 HP Split',
            'last_service_date' => now()->subMonths(3)->toDateString(),
            'predicted_due_date' => $dateStr,
            'base_interval_days' => 90,
            'adjusted_interval_days' => 90,
            'urgency_level' => 'Due Soon',
            'reminder_sent_at' => now()->subDay(),
            'last_reminded_due_date' => $dateStr,
            'alert_acknowledged_at' => now()->subHours(2),
        ]);

        // Verify Calendar Summary returns all 3 layers cleanly
        $calRes = $this->actingAs($manager)
            ->getJson("/manager/calendar-summary?month={$monthKey}")
            ->assertOk();

        $dayPayload = $calRes->json("days.{$dateStr}");
        $this->assertNotNull($dayPayload);
        $this->assertTrue(collect($dayPayload['pms'])->contains('forecast_id', $forecast->forecast_id));
        $this->assertTrue(collect($dayPayload['availability']['assigned'])->contains('user_id', $tech->user_id));
        $this->assertTrue(collect($dayPayload['certificates'])->contains('certification_name', 'TESDA RAC NC II'));

        $disabledPayload = $calRes->json('days.' . $disabledDay->toDateString());
        $this->assertTrue($disabledPayload['is_disabled']);
        $this->assertSame('Company Holiday', $disabledPayload['disabled_reason']);

        // Reject invalid date
        $this->actingAs($manager)
            ->patchJson("/manager/calendar-summary/forecasts/{$forecast->forecast_id}", [
                'next_service_date' => 'not-a-date',
            ])
            ->assertStatus(422);

        // Update PMS next service date and verify DB + ForecastingService sync
        $newDate = $targetDay->copy()->addDays(14)->toDateString();
        $this->actingAs($manager)
            ->patchJson("/manager/calendar-summary/forecasts/{$forecast->forecast_id}", [
                'next_service_date' => $newDate,
                'note' => 'Customer requested later PMS window',
            ])
            ->assertOk()
            ->assertJsonPath('data.predicted_due_date', $newDate)
            ->assertJsonPath('data.adjustment_note', 'Customer requested later PMS window');

        $forecast->refresh();
        $this->assertSame($newDate, $forecast->predicted_due_date->toDateString());
        $this->assertSame($manager->user_id, $forecast->manually_adjusted_by);
        $this->assertNotNull($forecast->manually_adjusted_at);
        $this->assertSame('Customer requested later PMS window', $forecast->adjustment_note);
        // Reminder flags reset for ForecastingService / EvaluateForecastsCommand sync
        $this->assertNull($forecast->reminder_sent_at);
        $this->assertNull($forecast->last_reminded_due_date);
        $this->assertNull($forecast->alert_acknowledged_at);

        // Running ForecastingService::syncAndRolloverForecast keeps the manually adjusted future date intact
        app(ForecastingService::class)->syncAndRolloverForecast($forecast);
        $forecast->refresh();
        $this->assertSame($newDate, $forecast->predicted_due_date->toDateString());
    }
}
