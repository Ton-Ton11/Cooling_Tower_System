<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ManageBookingAssignmentTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        DB::table('roles')->insertOrIgnore([
            ['role_id' => 1, 'role_name' => 'Super Admin', 'is_system' => true],
            ['role_id' => 2, 'role_name' => 'Manager', 'is_system' => true],
            ['role_id' => 5, 'role_name' => 'Technician', 'is_system' => true],
            ['role_id' => 6, 'role_name' => 'Customer', 'is_system' => true],
        ]);
    }

    private function makeUser(int $roleId, string $givenName, string $lastName): User
    {
        return User::factory()->create([
            'role_id' => $roleId,
            'given_name' => $givenName,
            'last_name' => $lastName,
            'address' => 'Canelar, Zamboanga City',
            'contact_number' => '09171234567',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
    }

    private function ensureStandardServiceId(): int
    {
        $existing = DB::table('services')->where('service_id', 1)->first(['service_id']);
        if ($existing) {
            return (int) $existing->service_id;
        }

        return (int) DB::table('services')->insertGetId([
            'service_name' => 'Cleaning / Preventive Maintenance',
            'description' => 'Standard AC cleaning service',
            'base_price' => 1200.00,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function createBooking(int $customerId, int $serviceId, string $scheduledDateTime, string $status = 'Pending', array $extraPayment = []): int
    {
        $bookingId = (int) DB::table('bookings')->insertGetId([
            'client_id' => $customerId,
            'service_id' => $serviceId,
            'scheduled_date' => $scheduledDateTime,
            'booking_status' => $status,
            'service_details' => json_encode([]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('payment')->insert([
            'booking_id' => $bookingId,
            'payment_type' => $extraPayment['payment_type'] ?? 'Reservation Fee',
            'payment_method' => 'GCash',
            'payment_status' => 'Paid',
            'amount_paid' => $extraPayment['amount_paid'] ?? 50.00,
            'reference_number' => $extraPayment['reference_number'] ?? ('GC' . random_int(1000000000, 9999999999)),
            'sender_name' => $extraPayment['sender_name'] ?? 'Juan Dela Cruz',
            'sender_number' => $extraPayment['sender_number'] ?? '09171234567',
            'receipt_image' => $extraPayment['receipt_image'] ?? null,
            'payment_date' => now(),
            'created_at' => now(),
        ]);

        return $bookingId;
    }

    /**
     * Create 5 active 2-person teams (10 technicians total).
     *
     * @return array{techs: array<int, User>, teams: array<int, int>}
     */
    private function createFiveTeams(int $creatorId): array
    {
        $techs = [];
        $teams = [];

        for ($i = 1; $i <= 10; $i++) {
            $techs[$i] = $this->makeUser(5, "Tech{$i}", 'Worker');
        }

        for ($t = 1; $t <= 5; $t++) {
            $lead = $techs[($t * 2) - 1];
            $asst = $techs[$t * 2];

            $teamId = (int) DB::table('technician_teams')->insertGetId([
                'team_name' => "Team Alpha {$t}",
                'leader_id' => $lead->user_id,
                'created_by' => $creatorId,
                'status' => 'Active',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('technician_team_members')->insert([
                [
                    'team_id' => $teamId,
                    'technician_id' => $lead->user_id,
                    'role_in_team' => 'Leader',
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
                [
                    'team_id' => $teamId,
                    'technician_id' => $asst->user_id,
                    'role_in_team' => 'Member',
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
            ]);

            $teams[$t] = $teamId;
        }

        return ['techs' => $techs, 'teams' => $teams];
    }

    public function test_manager_bookings_exposes_customer_uploaded_payment_proof_and_receipt(): void
    {
        $manager = $this->makeUser(2, 'Maya', 'Manager');
        $customer = $this->makeUser(6, 'Carlo', 'Customer');
        $serviceId = $this->ensureStandardServiceId();

        $bookingId = $this->createBooking($customer->user_id, $serviceId, '2027-02-01 09:00:00', 'Pending', [
            'reference_number' => '1456456164565',
            'sender_name' => 'Carlo Customer',
            'sender_number' => '09178889999',
            'receipt_image' => 'receipts/customer-gcash-proof.jpg',
        ]);

        $res = $this->actingAs($manager)->getJson('/manager/bookings');
        $res->assertOk();

        $row = collect($res->json('data'))->firstWhere('booking_id', $bookingId);
        $this->assertNotNull($row);
        $this->assertSame('/storage/receipts/customer-gcash-proof.jpg', $row['payment_receipt_url']);
        $this->assertSame('Carlo Customer', $row['payment_sender_name']);
        $this->assertSame('09178889999', $row['payment_sender_number']);
        $this->assertCount(1, $row['payment_proofs']);
        $this->assertSame('/storage/receipts/customer-gcash-proof.jpg', $row['payment_proofs'][0]['receipt_url']);
        $this->assertSame('1456456164565', $row['payment_proofs'][0]['reference_number']);
    }

    public function test_additional_team_consumes_extra_slot_and_assigns_all_members_to_job(): void
    {
        $manager = $this->makeUser(2, 'Maya', 'Manager');
        $customer = $this->makeUser(6, 'Carlo', 'Customer');
        $serviceId = $this->ensureStandardServiceId();
        $setup = $this->createFiveTeams($manager->user_id);
        $teams = $setup['teams'];
        $techs = $setup['techs'];

        $date = '2027-02-01'; // Monday
        $b1 = $this->createBooking($customer->user_id, $serviceId, "{$date} 08:00:00");
        $b2 = $this->createBooking($customer->user_id, $serviceId, "{$date} 09:00:00");
        $b3 = $this->createBooking($customer->user_id, $serviceId, "{$date} 10:00:00");
        $b4 = $this->createBooking($customer->user_id, $serviceId, "{$date} 11:00:00");
        $b5 = $this->createBooking($customer->user_id, $serviceId, "{$date} 13:00:00");

        // Assign Primary Team 1 + Additional Team 2 (4 techs => 2 slots consumed)
        $res1 = $this->actingAs($manager)->patchJson("/manager/bookings/{$b1}/approve", [
            'booking_status' => 'Approved',
            'assigned_team_id' => $teams[1],
            'additional_team_ids' => [$teams[2]],
        ]);
        $res1->assertOk();

        $booking1Row = DB::table('bookings')->where('booking_id', $b1)->first();
        $details1 = json_decode($booking1Row->service_details, true);
        $this->assertSame(2, $details1['slots_consumed']);
        $this->assertFalse($details1['temp_team_disband']);
        $this->assertCount(4, $details1['assigned_technicians']);
        $this->assertCount(1, $details1['additional_teams']);
        $this->assertSame($teams[2], $details1['additional_teams'][0]['team_id']);

        // Customer schedule config must reflect 2 slots used on 2027-02-01 (+1 from additional team)
        // Note: 4 other Pending bookings also exist on that date, so total customer-visible count = 2 + 4 = 6.
        // Let's verify specifically via SuperAdminBaseController::getDateScheduleSummary (approved only = 2).
        $summary = \App\Http\Controllers\SuperAdmin\SuperAdminBaseController::getDateScheduleSummary($date, null, false);
        $this->assertSame(2, $summary['slots_used']);
        $this->assertFalse($summary['teams_disbanded']);

        // Also check GET /customer/catalog daily_slot_counts and bookings_by_date include the extra team slot
        // (b1 uses 2 slots because of Team 1 + Additional Team 2, plus 4 pending bookings b2..b5 = 6 total)
        $custRes = $this->actingAs($customer)->getJson('/customer/catalog');
        $custRes->assertOk();
        $this->assertSame(6, (int) ($custRes->json("schedule_config.daily_slot_counts.{$date}") ?? 0));
        $b1CalendarEntry = collect($custRes->json("schedule_config.bookings_by_date.{$date}") ?? [])->firstWhere('booking_id', $b1);
        $this->assertNotNull($b1CalendarEntry);
        $this->assertSame(2, (int) $b1CalendarEntry['slots_consumed']);
        $this->assertSame(4, (int) $b1CalendarEntry['assigned_tech_count']);
        $this->assertFalse((bool) $b1CalendarEntry['is_fixed_slot']);

        // Customer's My Bookings must also expose additional technicians for Assigned Service Team & View Details
        $custBookingsRes = $this->actingAs($customer)->getJson('/customer/bookings');
        $custBookingsRes->assertOk();
        $custB1 = collect($custBookingsRes->json('data'))->firstWhere('booking_id', $b1);
        $this->assertNotNull($custB1);
        $this->assertCount(2, $custB1['additional_technicians']);
        $extraTechIds = collect($custB1['additional_technicians'])->pluck('user_id')->all();
        $this->assertContains($techs[3]->user_id, $extraTechIds);
        $this->assertContains($techs[4]->user_id, $extraTechIds);
        $this->assertNotEmpty($custB1['additional_technicians'][0]['full_name']);
        $this->assertNotEmpty($custB1['additional_technicians'][1]['full_name']);

        // Additional team member (Tech 3 from Team 2) must see the job in /technician/bookings
        // and see the additional technicians list in the payload
        $techRes = $this->actingAs($techs[3])->getJson('/technician/bookings');
        $techRes->assertOk();
        $techJobIds = collect($techRes->json('data'))->pluck('booking_id')->all();
        $this->assertContains($b1, $techJobIds);
        $techB1 = collect($techRes->json('data'))->firstWhere('booking_id', $b1);
        $this->assertCount(2, $techB1['additional_technicians']);
        $techExtraIds = collect($techB1['additional_technicians'])->pluck('user_id')->all();
        $this->assertContains($techs[3]->user_id, $techExtraIds);
        $this->assertContains($techs[4]->user_id, $techExtraIds);

        // Fill remaining 3 slots with Teams 3, 4, 5 (total 5/5 slots on 2027-02-01)
        $this->actingAs($manager)->patchJson("/manager/bookings/{$b2}/approve", [
            'booking_status' => 'Approved',
            'assigned_team_id' => $teams[3],
        ])->assertOk();

        $this->actingAs($manager)->patchJson("/manager/bookings/{$b3}/approve", [
            'booking_status' => 'Approved',
            'assigned_team_id' => $teams[4],
        ])->assertOk();

        $this->actingAs($manager)->patchJson("/manager/bookings/{$b4}/approve", [
            'booking_status' => 'Approved',
            'assigned_team_id' => $teams[5],
        ])->assertOk();

        // Now all 5 slots are used — a 5th booking cannot be approved on that date even with extra technicians
        $extraTechA = $this->makeUser(5, 'OverflowA', 'Worker');
        $extraTechB = $this->makeUser(5, 'OverflowB', 'Worker');
        $this->actingAs($manager)->patchJson("/manager/bookings/{$b5}/approve", [
            'booking_status' => 'Approved',
            'lead_technician_id' => $extraTechA->user_id,
            'assistant_technician_id' => $extraTechB->user_id,
        ])->assertStatus(422);
    }

    public function test_odd_technician_addition_triggers_temporary_same_day_team_disband_only(): void
    {
        $manager = $this->makeUser(2, 'Maya', 'Manager');
        $customer = $this->makeUser(6, 'Carlo', 'Customer');
        $serviceId = $this->ensureStandardServiceId();
        $setup = $this->createFiveTeams($manager->user_id);
        $teams = $setup['teams'];
        $techs = $setup['techs'];

        $disbandDate = '2027-02-08'; // Monday
        $otherDate = '2027-02-09';   // Tuesday
        $oddThreeDate = '2027-02-10'; // Wednesday

        $bookingA = $this->createBooking($customer->user_id, $serviceId, "{$disbandDate} 08:00:00");
        $bookingB = $this->createBooking($customer->user_id, $serviceId, "{$disbandDate} 10:00:00");
        $bookingC = $this->createBooking($customer->user_id, $serviceId, "{$disbandDate} 13:00:00");
        $bookingOtherDay = $this->createBooking($customer->user_id, $serviceId, "{$otherDate} 09:00:00");
        $bookingOdd3 = $this->createBooking($customer->user_id, $serviceId, "{$oddThreeDate} 09:00:00");

        // 1. Approve Booking A normally with Team 1
        $this->actingAs($manager)->patchJson("/manager/bookings/{$bookingA}/approve", [
            'booking_status' => 'Approved',
            'assigned_team_id' => $teams[1],
        ])->assertOk();
        $this->assertSame($teams[1], (int) DB::table('bookings')->where('booking_id', $bookingA)->value('assigned_team_id'));

        // 2. Approve Booking B with Team 2 + 1 additional technician (odd quantity = +1)
        $this->actingAs($manager)->patchJson("/manager/bookings/{$bookingB}/approve", [
            'booking_status' => 'Approved',
            'assigned_team_id' => $teams[2],
            'additional_technician_ids' => [$techs[5]->user_id],
        ])->assertOk();

        $rowB = DB::table('bookings')->where('booking_id', $bookingB)->first();
        $detailsB = json_decode($rowB->service_details, true);
        $this->assertNull($rowB->assigned_team_id);
        $this->assertTrue($detailsB['temp_team_disband']);
        $this->assertCount(3, $detailsB['assigned_technicians']);

        // Booking A on the SAME day also had its formed team link temporarily cleared, keeping its technicians
        $rowA = DB::table('bookings')->where('booking_id', $bookingA)->first();
        $this->assertNull($rowA->assigned_team_id);
        $this->assertSame($techs[1]->user_id, (int) $rowA->lead_technician_id);
        $this->assertSame($techs[2]->user_id, (int) $rowA->assistant_technician_id);

        // Teams in technician_teams table remain permanently Active (disband is temporary for that date only)
        $this->assertSame(5, DB::table('technician_teams')->whereIn('team_id', array_values($teams))->where('status', 'Active')->count());

        // 3. On the SAME date, manager CANNOT select a formed team for Booking C
        $this->actingAs($manager)->patchJson("/manager/bookings/{$bookingC}/approve", [
            'booking_status' => 'Approved',
            'assigned_team_id' => $teams[4],
        ])->assertStatus(422);

        // 4. On the SAME date, manager CAN still pick available individual technicians (e.g. Tech 6 + Tech 7) to form a pair
        $this->actingAs($manager)->patchJson("/manager/bookings/{$bookingC}/approve", [
            'booking_status' => 'Approved',
            'lead_technician_id' => $techs[6]->user_id,
            'assistant_technician_id' => $techs[7]->user_id,
        ])->assertOk();

        // 5. On a DIFFERENT date (2027-02-09), formed teams are NOT disbanded and CAN be selected normally
        $this->actingAs($manager)->patchJson("/manager/bookings/{$bookingOtherDay}/approve", [
            'booking_status' => 'Approved',
            'assigned_team_id' => $teams[1],
        ])->assertOk();
        $this->assertSame($teams[1], (int) DB::table('bookings')->where('booking_id', $bookingOtherDay)->value('assigned_team_id'));

        // 6. Verify +3 odd technician addition also triggers temporary disband on 2027-02-10
        $this->actingAs($manager)->patchJson("/manager/bookings/{$bookingOdd3}/approve", [
            'booking_status' => 'Approved',
            'lead_technician_id' => $techs[1]->user_id,
            'assistant_technician_id' => $techs[2]->user_id,
            'additional_technician_ids' => [$techs[3]->user_id, $techs[4]->user_id, $techs[5]->user_id],
        ])->assertOk();

        $summaryOdd3 = \App\Http\Controllers\SuperAdmin\SuperAdminBaseController::getDateScheduleSummary($oddThreeDate, null, false);
        $this->assertTrue($summaryOdd3['teams_disbanded']);
        $this->assertSame(3, $summaryOdd3['slots_used']); // 5 techs => ceil(5/2) = 3 slots
    }

    public function test_additional_technicians_cannot_be_double_booked_on_same_day(): void
    {
        $manager = $this->makeUser(2, 'Maya', 'Manager');
        $customer = $this->makeUser(6, 'Carlo', 'Customer');
        $serviceId = $this->ensureStandardServiceId();
        $setup = $this->createFiveTeams($manager->user_id);
        $techs = $setup['techs'];

        $date = '2027-02-15'; // Monday
        $b1 = $this->createBooking($customer->user_id, $serviceId, "{$date} 08:00:00");
        $b2 = $this->createBooking($customer->user_id, $serviceId, "{$date} 10:00:00");

        // Assign 4 individual technicians (even +2 => no disband, 2 slots)
        $this->actingAs($manager)->patchJson("/manager/bookings/{$b1}/approve", [
            'booking_status' => 'Approved',
            'lead_technician_id' => $techs[1]->user_id,
            'assistant_technician_id' => $techs[2]->user_id,
            'additional_technician_ids' => [$techs[3]->user_id, $techs[4]->user_id],
        ])->assertOk();

        // Attempting to assign Tech 3 (already an additional technician on b1) to b2 on same day fails with 422
        $this->actingAs($manager)->patchJson("/manager/bookings/{$b2}/approve", [
            'booking_status' => 'Approved',
            'lead_technician_id' => $techs[3]->user_id,
            'assistant_technician_id' => $techs[5]->user_id,
        ])->assertStatus(422);
    }

    public function test_cancelled_ocular_inspection_shows_free_booking_fee_and_cancelled_payment_in_manager_views(): void
    {
        $manager = $this->makeUser(2, 'Maya', 'Manager');
        $customer = $this->makeUser(6, 'Carlo', 'Customer');

        \App\Http\Controllers\Customer\CustomerBookingController::ensurePrimaryServicesExist();
        $ocularServiceId = (int) (DB::table('services')->where('service_id', 4)->value('service_id') ?: 4);

        $ocularBookingId = (int) DB::table('bookings')->insertGetId([
            'client_id' => $customer->user_id,
            'service_id' => $ocularServiceId,
            'scheduled_date' => '2027-02-18 09:00:00',
            'booking_status' => 'Cancelled',
            'cancellation_reason' => 'Emergency / Out of town',
            'service_details' => json_encode(['is_ocular_inspection' => true]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Manager Bookings tab payload
        $bookingsRes = $this->actingAs($manager)->getJson('/manager/bookings');
        $bookingsRes->assertOk();
        $bookingRow = collect($bookingsRes->json('data'))->firstWhere('booking_id', $ocularBookingId);
        $this->assertNotNull($bookingRow);
        $this->assertTrue((bool) $bookingRow['is_ocular_inspection']);
        $this->assertTrue((bool) $bookingRow['is_free_booking']);
        $this->assertSame('Cancelled', $bookingRow['payment_status']);
        $this->assertSame('Cancelled', $bookingRow['payment_method']);
        $this->assertSame(0.0, (float) $bookingRow['amount_paid']);
        $this->assertNull($bookingRow['lead_technician_id']);

        // Manager Sales & Records tab payload
        $salesRes = $this->actingAs($manager)->getJson('/manager/sales-records');
        $salesRes->assertOk();
        $saleRow = collect($salesRes->json('data'))->firstWhere('booking_id', $ocularBookingId);
        $this->assertNotNull($saleRow);
        $this->assertTrue((bool) $saleRow['is_ocular_inspection']);
        $this->assertTrue((bool) $saleRow['is_free_booking_fee']);
        $this->assertFalse((bool) $saleRow['is_forfeited_booking_fee']);
        $this->assertSame(0.0, (float) $saleRow['booking_fee']);
        $this->assertSame(0.0, (float) $saleRow['total_cost']);
        $this->assertSame(0.0, (float) $saleRow['amount_paid']);
        $this->assertSame('Cancelled', $saleRow['payment_method']);
        $this->assertSame('Cancelled', $saleRow['payment_status']);
    }
}
