<?php

namespace Database\Seeders;

use App\Models\AcUnitOrder;
use App\Models\Booking;
use App\Models\Document;
use App\Models\DocumentItem;
use App\Models\ItemOrder;
use App\Models\Payment;
use App\Models\ServiceForecast;
use App\Models\TechnicianTeam;
use App\Models\ToolChecklist;
use App\Models\ToolChecklistItem;
use App\Models\User;
use App\Services\ForecastingService;
use App\Services\OcularInspectionService;
use App\Services\ReceiptService;
use App\Services\WarrantyTierService;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class SampleBookingsAndWorkflowsSeeder extends Seeder
{
    private int $gcashSeq = 1001;

    private int $quoteSeq = 1;

    private int $soaSeq = 1;

    /**
     * Seed realistic end-to-end bookings across every operational situation:
     * Pending, Approved (with Pending / Partially Approved / no checklists),
     * In-Progress (active tools checked out, partially completed checklist,
     * payment turnover awaiting verification, invalidated turnover, pending failed booking),
     * Reschedule Notice, Payment Incomplete, Completed (with feedback, forecasts, invoices),
     * Cancelled (auto-expired payment incomplete, valid failed booking with forfeited fee, customer cancelled),
     * Ocular Inspections (Pending, Technician Submitted, Completed -> AC Unit Orders -> Installation),
     * Spare Part & Retail Item Orders, Quotations, SOAs, Receipts (AR + INV + Void Requested),
     * Complaints, Announcements, Staff Messages, and Activity Logs.
     */
    public function run(): void
    {
        // Idempotency guard: avoid duplicating bookings/receipts/orders if already seeded
        $alreadySeeded = DB::table('bookings')
            ->where('service_details->seed_key', 'seed_b01_completed_cleaning')
            ->orWhere('service_details', 'like', '%seed_b01_completed_cleaning%')
            ->exists();

        if ($alreadySeeded) {
            $this->command?->info('SampleBookingsAndWorkflowsSeeder: Sample bookings & workflows already seeded — skipping duplicates.');

            return;
        }

        // Remove orphaned legacy ExampleDataSeeder artifacts (only those with null booking_id & legacy Makati/EDSA markers)
        $this->cleanupLegacyOrphanedSeedRows();

        $tz = config('app.timezone', 'Asia/Manila');
        $now = Carbon::now($tz);
        $today = $now->copy()->startOfDay();
        $activeDay = $today->isSunday() ? $today->copy()->subDay() : $today->copy();

        $workDay = function (int $offsetWorkingDays, int $hour, int $minute = 0) use ($activeDay): Carbon {
            if ($offsetWorkingDays === 0) {
                return $activeDay->copy()->setTime($hour, $minute, 0);
            }

            return CatalogAndOperationsSeeder::addWorkingDays($activeDay, $offsetWorkingDays)->setTime($hour, $minute, 0);
        };

        // Resolve Staff Accounts (from RolesAndAccountsSeeder)
        $superAdmin = User::where('email', 'super.admin@coolingtower.com')->firstOrFail();
        $manager    = User::where('email', 'manager.maria@coolingtower.com')->firstOrFail();
        $adminAsst  = User::where('email', 'admin.juan@coolingtower.com')->firstOrFail();
        $toolsMan   = User::where('email', 'toolsman.pedro@coolingtower.com')->firstOrFail();
        $headTech   = User::where('email', 'technician.head@coolingtower.com')->firstOrFail();
        $techDanilo = User::where('email', 'technician.first@coolingtower.com')->firstOrFail();
        $techArnel  = User::where('email', 'technician.second@coolingtower.com')->firstOrFail();
        $techMark   = User::where('email', 'technician.third@coolingtower.com')->firstOrFail();
        $techRodel  = User::where('email', 'technician.fourth@coolingtower.com')->firstOrFail();
        $techCris   = User::where('email', 'technician.fifth@coolingtower.com')->firstOrFail();
        $techGil    = User::where('email', 'technician.sixth@coolingtower.com')->firstOrFail();
        $techEdu    = User::where('email', 'technician.seventh@coolingtower.com')->firstOrFail();
        $techJomar  = User::where('email', 'technician.eighth@coolingtower.com')->firstOrFail();
        $techNestor = User::where('email', 'technician.ninth@coolingtower.com')->firstOrFail();

        // Resolve Sample Customers (from SampleCustomersSeeder)
        $custEduardo   = User::where('email', 'customer@coolingtower.com')->firstOrFail();
        $custMaricel   = User::where('email', 'maricel.santos@example.com')->firstOrFail();
        $custRoberto   = User::where('email', 'roberto.alfaro@example.com')->firstOrFail();
        $custClarissa  = User::where('email', 'clarissa.lim@example.com')->firstOrFail();
        $custDennis    = User::where('email', 'dennis.villanueva@example.com')->firstOrFail();
        $custAngela    = User::where('email', 'angela.bautista@example.com')->firstOrFail();
        $custFarhana   = User::where('email', 'farhana.hassan@example.com')->firstOrFail();
        $custJericho   = User::where('email', 'jericho.enriquez@example.com')->firstOrFail();
        $custHotel     = User::where('email', 'facilities@zamboangagrandhotel.ph')->firstOrFail();
        $custColdChain = User::where('email', 'ops@mindanaocoldchain.ph')->firstOrFail();

        // Resolve Teams
        $team1 = TechnicianTeam::where('team_name', 'Team 1')->first();
        $team2 = TechnicianTeam::where('team_name', 'Team 2')->first();
        $team3 = TechnicianTeam::where('team_name', 'Team 3')->first();
        $team4 = TechnicianTeam::where('team_name', 'Team 4')->first();
        $team5 = TechnicianTeam::where('team_name', 'Team 5')->first();

        // Resolve Checklist Templates
        $tplSplitInstall  = DB::table('checklist_templates')->where('name', 'Split-Type New Installation Kit')->value('id');
        $tplRepairKit     = DB::table('checklist_templates')->where('name', 'Standard AC Troubleshooting & PCB Repair Kit')->value('id');
        $tplCleaningKit   = DB::table('checklist_templates')->where('name', 'Deep Disassembly & Chemical Washdown Kit')->value('id');
        $tplOcularKit     = DB::table('checklist_templates')->where('name', 'Ocular Site & Thermal Load Inspection Toolkit')->value('id');

        // Resolve Worker Inventory Items
        $wVacPump    = $this->findWorkerItem('Robinair 2-Stage Vacuum Pump', 'Tool');
        $wWasher     = $this->findWorkerItem('Makita Cordless Pressure Washer 18V', 'Tool');
        $wIndWasher  = $this->findWorkerItem('Industrial High-Pressure Washer 180 Bar', 'Tool');
        $wDrill      = $this->findWorkerItem('Bosch GSB 18V-50 Brushless Impact Drill', 'Tool');
        $wClampMeter = $this->findWorkerItem('Fluke 323 True-RMS AC Clamp Meter', 'Tool');
        $wIrThermo   = $this->findWorkerItem('Extech Dual Laser Infrared Thermometer', 'Tool');
        $wLeakDet    = $this->findWorkerItem('Inficon Tek-Mate Heated Diode', 'Tool');
        $wManifold   = $this->findWorkerItem('Mastercool Digital 4-Way Manifold', 'Tool');
        $wFlaring    = $this->findWorkerItem('Imperial 45-Degree Flaring', 'Tool');
        $wScrewdrv   = $this->findWorkerItem('Klein Tools 11-in-1 Magnetic Screwdriver', 'Tool');
        $wTapeMeas   = $this->findWorkerItem('Stanley FatMax 8-Meter Metric Tape Measure', 'Tool');
        $wSpiritLvl  = $this->findWorkerItem('Empire 9-Inch Magnetic Torpedo', 'Tool');
        $wFinComb    = $this->findWorkerItem('Mastercool Fin Straightener Comb', 'Tool');
        $wChemical   = $this->findWorkerItem('SuperKleen Alkaline AC Coil Chemical Cleaner', 'Material');
        $wWashBag    = $this->findWorkerItem('Waterproof AC Cleaning Service Wash Bag', 'Material');
        $wCopper14   = $this->findWorkerItem('Copper Pipe Coil 1/4"', 'Material');
        $wInsulation = $this->findWorkerItem('Aeroflex Closed Cell Insulation Tube 1/4"', 'Material');
        $wElecTape   = $this->findWorkerItem('3M Scotch 33+ Heavy Duty Vinyl Electrical Tape', 'Material');
        $wR32        = $this->findWorkerItem('Refrigerant R32 Cylinder', 'Material');
        $wVinylTape  = $this->findWorkerItem('UV-Resistant Non-Adhesive Vinyl Wrapping Tape', 'Material');
        $wSilicone   = $this->findWorkerItem('Pioneer All-Purpose RTV Neutral Silicone', 'Material');

        // Resolve AC Units Inventory
        $acDaikinAvail = DB::table('ac_units_inventory')->where('serial_number', 'DK-INV-2026-99201')->first();
        $acDaikinSold  = DB::table('ac_units_inventory')->where('serial_number', 'DK-INV-2026-99202')->first();
        $acCarrierRes  = DB::table('ac_units_inventory')->where('serial_number', 'CR-AUR-2026-77312')->first();
        $acPanaRes     = DB::table('ac_units_inventory')->where('serial_number', 'PN-AER-2026-11029')->first();
        $acMitsuAvail  = DB::table('ac_units_inventory')->where('serial_number', 'MH-FLR-2026-66412')->first();
        $acYorkOB      = DB::table('ac_units_inventory')->where('serial_number', 'YK-CS-2026-33821')->first();
        $acSamsungSold = DB::table('ac_units_inventory')->where('serial_number', 'SM-WNF-2026-88219')->first();
        $acKolinAvail  = DB::table('ac_units_inventory')->where('serial_number', 'KL-WND-2026-55210')->first();

        // Resolve For-Sale Inventory Items (for Item Orders)
        $spCapacitor  = DB::table('inventory_items')->where('serial_number', 'CAP-355-002')->first();
        $spStepper    = DB::table('inventory_items')->where('serial_number', 'SP-PAN-SM-002')->first();
        $spOrderBase  = DB::table('inventory_items')->where('serial_number', 'OB-SP-DK-PCB-01')->first();
        $saleArmaflex = DB::table('inventory_items')->where('inventory_mode', 'sale')->where('item_name', 'like', '%Armaflex Foam Insulation%')->first();
        $saleCutter   = DB::table('inventory_items')->where('inventory_mode', 'sale')->where('item_name', 'like', '%Heavy-Duty Copper Tube Cutter%')->first();
        $saleClamp    = DB::table('inventory_items')->where('serial_number', 'FS-CLM-603')->first();
        $saleTablets  = DB::table('inventory_items')->where('inventory_mode', 'sale')->where('item_name', 'like', '%Anti-Algae Tablets%')->first();

        $receiptService = app(ReceiptService::class);
        $forecastingService = app(ForecastingService::class);
        $warrantyService = app(WarrantyTierService::class);

        // =========================================================================
        // SCENARIO 1: Completed Cleaning (Repeat Individual Customer -> Forecast Due Soon)
        // =========================================================================
        $b01Date = $workDay(-74, 9, 0);
        $b01 = Booking::create([
            'client_id' => $custEduardo->user_id,
            'service_id' => 3,
            'assigned_tech_id' => $headTech->user_id,
            'lead_technician_id' => $headTech->user_id,
            'assistant_technician_id' => $techDanilo->user_id,
            'assigned_team_id' => $team1?->team_id,
            'assigned_by' => $manager->user_id,
            'assigned_at' => $b01Date->copy()->subDays(2),
            'scheduled_date' => $b01Date,
            'booking_status' => 'Approved',
            'service_payment_method' => 'Cash',
            'quotation_status' => 'Signed by ' . $custEduardo->name,
            'service_order_status' => 'Completed',
            'policy_acknowledged' => true,
            'notes' => 'Quarterly deep disassembly cleaning for 2 split units in master bedroom and living area.',
            'units_data' => [
                [
                    'unit_type' => 'Wall-Mounted Split Type',
                    'ac_type' => 'Wall-Mounted Split Type',
                    'motor_type' => 'Inverter',
                    'brand' => 'Daikin',
                    'model_number' => 'FTKQ35TVM',
                    'capacity_type' => 'hp',
                    'capacity' => '1.5 HP',
                    'quantity' => 2,
                    'unit_notes' => 'Living room and master bedroom',
                ],
            ],
            'service_details' => [
                'seed_key' => 'seed_b01_completed_cleaning',
                'service_type' => 'Deep Disassembly Cleaning',
                'last_cleaned' => '3–6 months ago',
                'primary_motor_type' => 'Inverter',
                'preferred_arrival_time' => '09:00 AM',
                'preferred_arrival_time_raw' => '09:00',
                'rate_type' => 'Regular Rate',
                'is_differential' => false,
                'job_started_by_tech' => true,
                'job_started_at' => $b01Date->copy()->toISOString(),
                'requested_by_name' => $custEduardo->name,
                'completed_by_manager_at' => $b01Date->copy()->addHours(4)->toISOString(),
                'payment_turnover' => [
                    'total_service_price' => 2500.00,
                    'installation_fee' => 2500.00,
                    'remaining_installation_fee' => 2450.00,
                    'reservation_down_payment' => 50.00,
                    'net_collected' => 2450.00,
                    'amount_turned_over' => 2450.00,
                    'payment_method' => 'Cash',
                    'diagnosis' => 'Moderate lint and biofilm accumulation on evaporator fins and blower wheel.',
                    'work_done' => 'Full blower disassembly, alkaline coil washdown, drain line flushing, and airflow temperature test.',
                    'ac_brand' => 'Daikin',
                    'ac_type' => 'Wall-Mounted Split Type',
                    'collected_by_tech_id' => $headTech->user_id,
                    'collected_by_tech_name' => $headTech->name,
                    'turned_over_at' => $b01Date->copy()->addHours(3)->toISOString(),
                    'verified_by_manager' => true,
                    'verified_by_user_id' => $manager->user_id,
                    'verified_at' => $b01Date->copy()->addHours(4)->toISOString(),
                    'status' => 'Turnover Verified & Booking Completed',
                    'is_invalid' => false,
                    'invalid_reason' => null,
                ],
            ],
            'created_at' => $b01Date->copy()->subDays(4),
            'updated_at' => $b01Date->copy()->addHours(4),
        ]);

        $b01ResPay = $this->createReservationPayment($b01, $custEduardo, 50.00, 'Paid', $b01Date->copy()->subDays(4));
        $receiptService->issueForBookingPayment($b01, $b01ResPay, $manager);

        $b01->update(['booking_status' => 'Completed']);
        $b01BalPay = Payment::create([
            'booking_id' => $b01->booking_id,
            'booking_price' => 2500.00,
            'unit_price' => 0.00,
            'spare_parts_price' => 0.00,
            'amount_paid' => 2450.00,
            'payment_status' => 'Paid',
            'payment_method' => 'Cash',
            'payment_type' => 'Service Balance Turnover Payment',
            'notes' => 'Post-service payment turnover verified and received by Manager Maria Garcia.',
            'payment_date' => $b01Date->copy()->addHours(4),
            'created_at' => $b01Date->copy()->addHours(3),
            'updated_at' => $b01Date->copy()->addHours(4),
        ]);
        $receiptService->issueForBookingPayment($b01->fresh(), $b01BalPay, $manager);

        $this->seedQuotationDocument($b01, $custEduardo, $adminAsst, $superAdmin, 'Deep Disassembly Cleaning (2x Daikin 1.5HP Split)', [
            ['description' => 'Deep Disassembly & Chemical Coil Washdown — Daikin 1.5HP Inverter Split', 'quantity' => 2, 'unit_price' => 1250.00, 'discount' => 0, 'tax_rate' => 12],
        ], $b01Date->copy()->subDays(2), 'Finalized');

        $this->seedSoaDocument($b01, $custEduardo, $adminAsst, $superAdmin, 'Service Billing — Deep Cleaning (2 Units)', [
            ['description' => 'Completed Deep Disassembly Cleaning (2x Daikin 1.5HP Split)', 'quantity' => 2, 'unit_price' => 1250.00, 'discount' => 0, 'tax_rate' => 12],
        ], $b01Date, 'Finalized');

        $this->seedChecklist($b01, $headTech, $team1?->team_id, $tplCleaningKit, ToolChecklist::STATUS_COMPLETED, [
            ['item' => $wWasher, 'qty' => 1, 'status' => 'returned'],
            ['item' => $wScrewdrv, 'qty' => 1, 'status' => 'returned'],
            ['item' => $wFinComb, 'qty' => 1, 'status' => 'returned'],
            ['item' => $wChemical, 'qty' => 1, 'status' => 'consumed'],
            ['item' => $wWashBag, 'qty' => 1, 'status' => 'consumed'],
        ], $toolsMan, $manager, $b01Date);

        $this->seedServiceReport($b01, $headTech, 'Cleaning / Preventive Maintenance', 'Moderate dust and biofilm buildup on evaporator coils and blower.', 'Full disassembly washdown, chemical coil sanitation, drain flushing, and delta-T verification (8.5°C).', null, 'Schedule next PMS within 90 days.', 'Daikin', 'Wall-Mounted Split Type', 'DK-RES-1501', $b01Date, $b01Date->copy()->addHours(3), 'Completed');
        $this->seedFeedback($b01, 5, 'Very thorough cleaning! Both units cool much faster now and the team left zero mess.', $b01Date->copy()->addDay());
        $forecastingService->generateCustomerForecastForBooking($b01->booking_id);

        // =========================================================================
        // SCENARIO 2: Completed B2B Corporate Commercial Maintenance (Multi-Team + Overdue Manually Adjusted Forecast)
        // =========================================================================
        $b02Date = $workDay(-82, 8, 30);
        $b02 = Booking::create([
            'client_id' => $custHotel->user_id,
            'service_id' => 3,
            'assigned_tech_id' => $techRodel->user_id,
            'lead_technician_id' => $techRodel->user_id,
            'assistant_technician_id' => $techCris->user_id,
            'assigned_team_id' => $team3?->team_id,
            'assigned_by' => $manager->user_id,
            'assigned_at' => $b02Date->copy()->subDays(3),
            'scheduled_date' => $b02Date,
            'booking_status' => 'Approved',
            'service_payment_method' => 'GCash',
            'quotation_status' => 'Signed by ' . $custHotel->name,
            'service_order_status' => 'Completed',
            'policy_acknowledged' => true,
            'notes' => 'Quarterly banquet hall & lobby commercial cassette chemical washdown (2 teams deployed).',
            'units_data' => [
                [
                    'unit_type' => 'Ceiling Cassette',
                    'ac_type' => 'Ceiling Cassette',
                    'motor_type' => 'Inverter',
                    'brand' => 'Carrier',
                    'model_number' => '40KMC036',
                    'capacity_type' => 'commercial',
                    'capacity' => '3.0 TR',
                    'quantity' => 4,
                ],
                [
                    'unit_type' => 'Floor-Mounted',
                    'ac_type' => 'Floor-Mounted',
                    'motor_type' => 'Inverter',
                    'brand' => 'Mitsubishi Heavy Ind.',
                    'model_number' => 'FDF125',
                    'capacity_type' => 'commercial',
                    'capacity' => '4.0 TR',
                    'quantity' => 2,
                ],
            ],
            'service_details' => [
                'seed_key' => 'seed_b02_completed_b2b_commercial',
                'service_type' => 'Chemical Coil Washdown',
                'last_cleaned' => '3–6 months ago',
                'primary_motor_type' => 'Inverter',
                'preferred_arrival_time' => '08:30 AM',
                'preferred_arrival_time_raw' => '08:30',
                'rate_type' => 'Regular Rate',
                'is_differential' => false,
                'slots_consumed' => 2,
                'additional_teams' => [
                    [
                        'team_id' => $team4?->team_id,
                        'team_name' => 'Team 4',
                        'members' => [
                            ['user_id' => $techGil->user_id, 'full_name' => $techGil->name],
                            ['user_id' => $techEdu->user_id, 'full_name' => $techEdu->name],
                        ],
                    ],
                ],
                'job_started_by_tech' => true,
                'job_started_at' => $b02Date->copy()->toISOString(),
                'requested_by_name' => $custHotel->company_name . ' (' . $custHotel->name . ')',
                'completed_by_manager_at' => $b02Date->copy()->addHours(6)->toISOString(),
                'payment_turnover' => [
                    'total_service_price' => 15000.00,
                    'installation_fee' => 15000.00,
                    'remaining_installation_fee' => 14950.00,
                    'reservation_down_payment' => 50.00,
                    'net_collected' => 14950.00,
                    'amount_turned_over' => 14950.00,
                    'payment_method' => 'GCash',
                    'reference_number' => $this->nextGcashRef(),
                    'diagnosis' => 'Heavy dust load on banquet hall ceiling cassettes and clogged condensate pumps.',
                    'work_done' => 'Chemical washdown on 4 ceiling cassettes and 2 floor-mounted units, drain pump descaling, amp draw verification.',
                    'ac_brand' => 'Carrier / Mitsubishi',
                    'ac_type' => 'Ceiling Cassette',
                    'collected_by_tech_id' => $techRodel->user_id,
                    'collected_by_tech_name' => $techRodel->name,
                    'turned_over_at' => $b02Date->copy()->addHours(5)->toISOString(),
                    'verified_by_manager' => true,
                    'verified_by_user_id' => $manager->user_id,
                    'verified_at' => $b02Date->copy()->addHours(6)->toISOString(),
                    'status' => 'Turnover Verified & Booking Completed',
                    'is_invalid' => false,
                    'invalid_reason' => null,
                ],
            ],
            'created_at' => $b02Date->copy()->subDays(6),
            'updated_at' => $b02Date->copy()->addHours(6),
        ]);

        $b02ResPay = $this->createReservationPayment($b02, $custHotel, 50.00, 'Paid', $b02Date->copy()->subDays(6));
        $receiptService->issueForBookingPayment($b02, $b02ResPay, $manager);

        $b02->update(['booking_status' => 'Completed']);
        $b02BalPay = Payment::create([
            'booking_id' => $b02->booking_id,
            'booking_price' => 15000.00,
            'unit_price' => 0.00,
            'spare_parts_price' => 0.00,
            'amount_paid' => 14950.00,
            'payment_status' => 'Paid',
            'payment_method' => 'GCash',
            'reference_number' => $b02->service_details['payment_turnover']['reference_number'],
            'sender_name' => $custHotel->name,
            'sender_number' => $custHotel->contact_number,
            'payment_type' => 'Service Balance Turnover Payment',
            'notes' => 'Corporate quarterly maintenance payment settled via GCash.',
            'payment_date' => $b02Date->copy()->addHours(6),
            'created_at' => $b02Date->copy()->addHours(5),
            'updated_at' => $b02Date->copy()->addHours(6),
        ]);
        $receiptService->issueForBookingPayment($b02->fresh(), $b02BalPay, $manager);

        $this->seedQuotationDocument($b02, $custHotel, $adminAsst, $superAdmin, 'Quarterly Commercial AC Chemical Washdown (6 Units)', [
            ['description' => 'Chemical Coil Washdown & Drain Pump Descaling — 3.0 TR Ceiling Cassette', 'quantity' => 4, 'unit_price' => 2500.00, 'discount' => 0, 'tax_rate' => 12],
            ['description' => 'Chemical Coil Washdown & Blower Service — 4.0 TR Floor-Mounted Tower', 'quantity' => 2, 'unit_price' => 2500.00, 'discount' => 0, 'tax_rate' => 12],
        ], $b02Date->copy()->subDays(4), 'Finalized');

        $this->seedSoaDocument($b02, $custHotel, $adminAsst, $superAdmin, 'Corporate Quarterly HVAC Maintenance Billing', [
            ['description' => 'Chemical Coil Washdown — 4x Carrier Ceiling Cassette (3.0 TR)', 'quantity' => 4, 'unit_price' => 2500.00, 'discount' => 0, 'tax_rate' => 12],
            ['description' => 'Chemical Coil Washdown — 2x Mitsubishi Floor-Mounted (4.0 TR)', 'quantity' => 2, 'unit_price' => 2500.00, 'discount' => 0, 'tax_rate' => 12],
        ], $b02Date, 'Finalized');

        $this->seedChecklist($b02, $techRodel, $team3?->team_id, $tplCleaningKit, ToolChecklist::STATUS_COMPLETED, [
            ['item' => $wIndWasher, 'qty' => 1, 'status' => 'returned'],
            ['item' => $wClampMeter, 'qty' => 1, 'status' => 'returned'],
            ['item' => $wChemical, 'qty' => 2, 'status' => 'consumed'],
            ['item' => $wWashBag, 'qty' => 2, 'status' => 'consumed'],
        ], $toolsMan, $manager, $b02Date);

        $this->seedServiceReport($b02, $techRodel, 'Cleaning / Preventive Maintenance', 'Heavy commercial dust buildup and slow condensate pumps on 2 cassettes.', 'Completed chemical washdown across 6 units, cleaned float switches, balanced discharge airflow.', null, 'Heavy 24/7 hotel occupancy — recommend 60–75 day maintenance cycle.', 'Carrier', 'Ceiling Cassette', 'HTL-CAS-01..04', $b02Date, $b02Date->copy()->addHours(5), 'Completed');
        $this->seedFeedback($b02, 5, 'Outstanding commercial coordination. Minimal disruption to hotel guests and complete service documentation.', $b02Date->copy()->addDay());

        $b02Forecast = $forecastingService->generateCustomerForecastForBooking($b02->booking_id);
        if ($b02Forecast) {
            $forecastingService->updateForecastDueDate(
                $b02Forecast,
                $today->copy()->subDays(3)->toDateString(),
                $manager->user_id,
                '24/7 hotel banquet & lobby operation — manually prioritized overdue PMS reminder.'
            );
        }

        // =========================================================================
        // SCENARIO 3: Completed Repair with Spare Part Deliver & Replace + Differential Rate + Paid Reschedule History
        // =========================================================================
        $b03Date = $workDay(-19, 18, 0);
        $b03PrevDate = $workDay(-21, 18, 0);
        $b03ItemOrder = null;

        if ($spCapacitor) {
            $spRef = $this->nextGcashRef();
            $b03ItemOrder = ItemOrder::create([
                'client_id' => $custJericho->user_id,
                'item_id' => $spCapacitor->item_id,
                'item_category' => 'spare_part',
                'quantity' => 1,
                'is_order_base' => false,
                'stock_deducted' => true,
                'unit_price' => 650.00,
                'total_amount' => 650.00,
                'down_payment_amount' => 325.00,
                'amount_paid' => 325.00,
                'remaining_balance' => 325.00,
                'payment_method' => 'GCash',
                'reference_number' => $spRef,
                'sender_name' => $custJericho->name,
                'sender_number' => $custJericho->contact_number,
                'payment_review_status' => 'Sufficient',
                'fulfillment_type' => 'delivery_replace',
                'order_status' => 'Scheduled for Replacement',
                'notes' => '50% GCash down payment verified; scheduled for technician delivery & replacement.',
                'created_at' => $b03Date->copy()->subDays(4),
                'updated_at' => $b03Date->copy()->subDays(3),
            ]);
            $receiptService->issueForItemOrder($b03ItemOrder, 'down_payment', $adminAsst);

            DB::table('inventory_items')->where('item_id', $spCapacitor->item_id)->update([
                'quantity_on_hand' => 0,
                'status' => 'Sold',
                'last_updated' => $now,
            ]);
        }

        $b03 = Booking::create([
            'client_id' => $custJericho->user_id,
            'service_id' => 2,
            'assigned_tech_id' => $techArnel->user_id,
            'lead_technician_id' => $techArnel->user_id,
            'assistant_technician_id' => $techMark->user_id,
            'assigned_team_id' => $team2?->team_id,
            'assigned_by' => $manager->user_id,
            'assigned_at' => $b03Date->copy()->subDays(2),
            'scheduled_date' => $b03Date,
            'booking_status' => 'Approved',
            'service_payment_method' => 'GCash',
            'quotation_status' => 'Signed by ' . $custJericho->name,
            'service_order_status' => 'Completed',
            'policy_acknowledged' => true,
            'notes' => 'Night shift differential repair — outdoor compressor capacitor replacement & refrigerant check.',
            'units_data' => [
                [
                    'unit_type' => 'Wall-Mounted Split Type',
                    'ac_type' => 'Wall-Mounted Split Type',
                    'motor_type' => 'Inverter',
                    'brand' => 'Panasonic',
                    'model_number' => 'CS-PU12WKQ',
                    'capacity_type' => 'hp',
                    'capacity' => '1.5 HP',
                    'quantity' => 1,
                    'issue' => 'Not Cooling / Error Code',
                ],
            ],
            'service_details' => [
                'seed_key' => 'seed_b03_completed_repair_differential',
                'problems' => ['Not Cooling', 'Error Code'],
                'description' => 'Outdoor fan runs briefly then trips with blinking timer LED.',
                'primary_motor_type' => 'Inverter',
                'preferred_arrival_time' => '06:00 PM',
                'preferred_arrival_time_raw' => '18:00',
                'rate_type' => 'Differential Rate',
                'is_differential' => true,
                'item_order_id' => $b03ItemOrder?->order_id,
                'spare_part_item_id' => $spCapacitor?->item_id,
                'spare_part_name' => $spCapacitor?->item_name ?? 'Dual Run Capacitor 35+5 uF 450VAC Round',
                'spare_part_quantity' => 1,
                'spare_part_paid_amount' => 325.00,
                'spare_part_remaining_balance' => 325.00,
                'booking_fee_waived' => true,
                'booking_fee_waived_reason' => 'Waived — Spare Part Down Payment Paid',
                'job_started_by_tech' => true,
                'job_started_at' => $b03Date->copy()->toISOString(),
                'requested_by_name' => $custJericho->name,
                'completed_by_manager_at' => $b03Date->copy()->addHours(3)->toISOString(),
                'payment_turnover' => [
                    'total_service_price' => 2175.00,
                    'installation_fee' => 1850.00,
                    'remaining_installation_fee' => 1850.00,
                    'reservation_down_payment' => 0.00,
                    'item_order_id' => $b03ItemOrder?->order_id,
                    'spare_part_name' => $spCapacitor?->item_name ?? 'Dual Run Capacitor 35+5 uF 450VAC Round',
                    'spare_part_quantity' => 1,
                    'spare_part_unit' => 'pc',
                    'spare_part_total_amount' => 650.00,
                    'spare_part_paid_amount' => 325.00,
                    'spare_part_remaining_balance' => 325.00,
                    'net_collected' => 2175.00,
                    'amount_turned_over' => 2175.00,
                    'payment_method' => 'GCash',
                    'reference_number' => $this->nextGcashRef(),
                    'diagnosis' => 'Weak dual run capacitor reading 18 uF (rated 35+5 uF) causing compressor hard-start trip.',
                    'work_done' => 'Replaced dual run capacitor, tightened terminal lugs, verified operating current at 4.8A and suction pressure at 128 PSI.',
                    'ac_brand' => 'Panasonic',
                    'ac_type' => 'Wall-Mounted Split Type',
                    'parts_replaced' => '1x Dual Run Capacitor 35+5 uF 450VAC Round',
                    'collected_by_tech_id' => $techArnel->user_id,
                    'collected_by_tech_name' => $techArnel->name,
                    'turned_over_at' => $b03Date->copy()->addHours(2)->toISOString(),
                    'verified_by_manager' => true,
                    'verified_by_user_id' => $manager->user_id,
                    'verified_at' => $b03Date->copy()->addHours(3)->toISOString(),
                    'status' => 'Turnover Verified & Booking Completed',
                    'is_invalid' => false,
                    'invalid_reason' => null,
                ],
            ],
            'created_at' => $b03Date->copy()->subDays(4),
            'updated_at' => $b03Date->copy()->addHours(3),
        ]);

        // Record paid reschedule history for B03
        $b03ReschedPay = Payment::create([
            'booking_id' => $b03->booking_id,
            'booking_price' => 0.00,
            'amount_paid' => 50.00,
            'payment_status' => 'Paid',
            'payment_method' => 'GCash',
            'payment_type' => 'Reschedule Fee',
            'reference_number' => $this->nextGcashRef(),
            'sender_name' => $custJericho->name,
            'sender_number' => $custJericho->contact_number,
            'notes' => 'In-Progress Rescheduling Fee payment',
            'payment_date' => $b03PrevDate,
            'created_at' => $b03PrevDate,
            'updated_at' => $b03PrevDate,
        ]);
        $receiptService->issueForBookingPayment($b03, $b03ReschedPay, $manager);

        DB::table('reschedule_bookings')->insert([
            'booking_id' => $b03->booking_id,
            'client_id' => $custJericho->user_id,
            'schedule_id' => null,
            'previous_scheduled_date' => $b03PrevDate,
            'new_scheduled_date' => $b03Date,
            'reschedule_reason' => 'Homeowner delayed at work — moved night shift appointment by 2 days.',
            'reschedule_fee' => 50.00,
            'payment_id' => $b03ReschedPay->payment_id,
            'status' => 'Approved',
            'created_at' => $b03PrevDate,
            'updated_at' => $b03PrevDate,
        ]);

        $b03->update(['booking_status' => 'Completed']);
        $b03BalPay = Payment::create([
            'booking_id' => $b03->booking_id,
            'booking_price' => 1850.00,
            'unit_price' => 0.00,
            'spare_parts_price' => 325.00,
            'amount_paid' => 2175.00,
            'payment_status' => 'Paid',
            'payment_method' => 'GCash',
            'reference_number' => $b03->service_details['payment_turnover']['reference_number'],
            'sender_name' => $custJericho->name,
            'sender_number' => $custJericho->contact_number,
            'payment_type' => 'Service Balance Turnover Payment',
            'notes' => 'Repair labor (Differential Rate) + remaining spare part balance verified by Manager.',
            'payment_date' => $b03Date->copy()->addHours(3),
            'created_at' => $b03Date->copy()->addHours(2),
            'updated_at' => $b03Date->copy()->addHours(3),
        ]);
        $b03Inv = $receiptService->issueForBookingPayment($b03->fresh(), $b03BalPay, $manager);

        if ($b03ItemOrder) {
            $b03ItemOrder->update([
                'linked_booking_id' => $b03->booking_id,
                'amount_paid' => 650.00,
                'remaining_balance' => 0.00,
                'order_status' => 'Completed',
                'confirmed_by' => $manager->user_id,
                'confirmed_by_name' => $manager->name,
                'transaction_date' => $b03Date->copy()->addHours(3),
                'receipt_reference_number' => $b03Inv?->receipt_number,
            ]);

            if (Schema::hasTable('inventory_sales')) {
                DB::table('inventory_sales')->insert([
                    'booking_id' => $b03->booking_id,
                    'payment_id' => $b03BalPay->payment_id,
                    'item_order_id' => $b03ItemOrder->order_id,
                    'sale_type' => 'spare_part',
                    'item_id' => $spCapacitor->item_id,
                    'item_name' => $spCapacitor->item_name,
                    'serial_number' => $spCapacitor->serial_number,
                    'sub_category' => $spCapacitor->sub_category,
                    'item_type' => 'Spare Part',
                    'quantity' => 1,
                    'unit' => 'pc',
                    'cost_price' => 350.00,
                    'unit_price' => 650.00,
                    'total_amount' => 650.00,
                    'profit' => 300.00,
                    'payment_method' => 'GCash',
                    'payment_status' => 'Paid',
                    'client_id' => $custJericho->user_id,
                    'customer_name' => $custJericho->name,
                    'customer_contact' => $custJericho->contact_number,
                    'customer_address' => $custJericho->address,
                    'warranty_period' => 6,
                    'warranty_start_date' => $b03Date->toDateString(),
                    'warranty_expiry_date' => $b03Date->copy()->addMonths(6)->toDateString(),
                    'warranty_status' => 'Active',
                    'sold_by' => $manager->user_id,
                    'sold_by_name' => $manager->name,
                    'receipt_reference_number' => $b03Inv?->receipt_number,
                    'notes' => 'Delivered and replaced during Repair Booking #' . $b03->booking_id,
                    'sold_at' => $b03Date->copy()->addHours(3),
                    'created_at' => $b03Date->copy()->addHours(3),
                    'updated_at' => $b03Date->copy()->addHours(3),
                ]);
            }
        }

        $this->seedQuotationDocument($b03, $custJericho, $adminAsst, $superAdmin, 'Night Shift Repair & Capacitor Replacement (Panasonic 1.5HP)', [
            ['description' => 'Troubleshooting, Electrical Diagnostic & Capacitor Replacement Labor (Differential Rate)', 'quantity' => 1, 'unit_price' => 1850.00, 'discount' => 0, 'tax_rate' => 12],
            ['description' => 'Dual Run Capacitor 35+5 uF 450VAC Round (Spare Part Balance)', 'quantity' => 1, 'unit_price' => 325.00, 'discount' => 0, 'tax_rate' => 12],
        ], $b03Date->copy()->subDay(), 'Finalized');

        $this->seedChecklist($b03, $techArnel, $team2?->team_id, $tplRepairKit, ToolChecklist::STATUS_COMPLETED, [
            ['item' => $wClampMeter, 'qty' => 1, 'status' => 'returned'],
            ['item' => $wManifold, 'qty' => 1, 'status' => 'returned'],
            ['item' => $wElecTape, 'qty' => 2, 'status' => 'partially_returned', 'qty_returned' => 1],
        ], $toolsMan, $manager, $b03Date);

        $this->seedServiceReport($b03, $techArnel, 'Repair / Check-up', 'Degraded dual run capacitor (18 uF vs 35 uF nominal).', 'Replaced capacitor, tested compressor startup current and discharge temp.', '1x Dual Run Capacitor 35+5 uF 450VAC Round', 'Monitor condenser airflow; next preventive cleaning in 3 months.', 'Panasonic', 'Wall-Mounted Split Type', 'PN-12WKQ-882', $b03Date, $b03Date->copy()->addHours(2), 'Completed');
        $this->seedFeedback($b03, 4, 'Appreciate the evening service availability and quick capacitor swap.', $b03Date->copy()->addDays(2));
        $forecastingService->generateCustomerForecastForBooking($b03->booking_id);

        // =========================================================================
        // SCENARIO 4A & 4B: Full Ocular Inspection -> AC Unit Orders -> Completed Installation
        // =========================================================================
        $b04ADate = $workDay(-16, 10, 0);
        $b04A = Booking::create([
            'client_id' => $custRoberto->user_id,
            'service_id' => 4,
            'assigned_tech_id' => $headTech->user_id,
            'lead_technician_id' => $headTech->user_id,
            'assistant_technician_id' => null,
            'assigned_team_id' => null,
            'assigned_by' => $manager->user_id,
            'assigned_at' => $b04ADate->copy()->subDays(2),
            'scheduled_date' => $b04ADate,
            'booking_status' => 'Completed',
            'service_payment_method' => 'Free',
            'quotation_status' => 'Not Applicable',
            'service_order_status' => 'Completed',
            'policy_acknowledged' => true,
            'notes' => 'Free residential ocular site inspection for newly renovated 2-room residence in Canelar.',
            'units_data' => [],
            'service_details' => [
                'seed_key' => 'seed_b04a_completed_ocular',
                'is_ocular_inspection' => true,
                'property_type' => 'Residential',
                'rooms_to_inspect' => 2,
                'site_notes' => 'Two rooms need brand new inverter split-type units.',
                'preferred_arrival_time' => '10:00 AM',
                'preferred_arrival_time_raw' => '10:00',
                'rate_type' => 'Regular Rate',
                'is_differential' => false,
                'inspection_status' => 'Submitted',
                'inspection_submitted_at' => $b04ADate->copy()->addHours(4)->toISOString(),
                'inspection_submitted_by' => $adminAsst->user_id,
                'ocular_personnel' => [
                    [
                        'user_id' => $headTech->user_id,
                        'name' => $headTech->name,
                        'full_name' => $headTech->name,
                        'role_id' => 7,
                        'role_name' => 'Head Technician',
                        'role' => 'Head Technician',
                        'short_role' => 'Tech',
                        'personnel_role' => 'technician',
                    ],
                    [
                        'user_id' => $adminAsst->user_id,
                        'name' => $adminAsst->name,
                        'full_name' => $adminAsst->name,
                        'role_id' => 3,
                        'role_name' => 'Admin Assistant',
                        'role' => 'Admin Assistant',
                        'short_role' => 'Admin Asst',
                        'personnel_role' => 'admin_assistant',
                    ],
                ],
                'technician_ocular_result' => [
                    'submitted_by_user_id' => $headTech->user_id,
                    'submitted_by_name' => $headTech->name,
                    'last_submitted_stage' => 'after',
                    'stages_submitted' => ['after'],
                    'technician_notes' => 'Electrical panel has spare 20A & 30A breaker slots. Exterior wall suitable for L-bracket mounting.',
                    'rooms_count' => 2,
                    'recommended_total_hp' => 3.5,
                    'submitted_at' => $b04ADate->copy()->addHours(2)->toISOString(),
                    'updated_at' => $b04ADate->copy()->addHours(2)->toISOString(),
                ],
            ],
            'created_at' => $b04ADate->copy()->subDays(3),
            'updated_at' => $b04ADate->copy()->addHours(4),
        ]);

        // Ocular Checklist (Tools Only!)
        $this->seedChecklist($b04A, $headTech, null, $tplOcularKit, ToolChecklist::STATUS_COMPLETED, [
            ['item' => $wIrThermo, 'qty' => 1, 'status' => 'returned'],
            ['item' => $wTapeMeas, 'qty' => 1, 'status' => 'returned'],
            ['item' => $wSpiritLvl, 'qty' => 1, 'status' => 'returned'],
        ], $toolsMan, $manager, $b04ADate);

        $room1Calc = OcularInspectionService::calculateCoolingCapacity([
            'unit_of_measurement' => 'Meters',
            'room_length' => 4.5,
            'room_width' => 4.0,
            'ceiling_height' => 2.8,
            'room_category' => 'Master Bedroom',
            'sun_exposure_level' => 'Heavy/West',
            'maximum_occupancy' => 2,
            'window_size_glazing' => 'Medium',
            'heat_generating_equipment' => 1,
        ]);
        $room1Id = DB::table('ocular_inspection_rooms')->insertGetId([
            'booking_id' => $b04A->booking_id,
            'room_name' => 'Master Bedroom',
            'unit_of_measurement' => 'Meters',
            'room_length' => 4.5,
            'room_width' => 4.0,
            'ceiling_height' => 2.8,
            'room_category' => 'Master Bedroom',
            'sun_exposure_level' => 'Heavy/West',
            'maximum_occupancy' => 2,
            'window_size_glazing' => 'Medium',
            'heat_generating_equipment' => 1,
            'estimated_btu' => $room1Calc['estimated_btu'],
            'estimated_hp' => $room1Calc['estimated_hp'],
            'created_by' => $headTech->user_id,
            'created_at' => $b04ADate->copy()->addHours(2),
            'updated_at' => $b04ADate->copy()->addHours(2),
        ], 'room_id');

        $room2Calc = OcularInspectionService::calculateCoolingCapacity([
            'unit_of_measurement' => 'Meters',
            'room_length' => 6.0,
            'room_width' => 4.5,
            'ceiling_height' => 3.0,
            'room_category' => 'Living Room',
            'sun_exposure_level' => 'Moderate',
            'maximum_occupancy' => 6,
            'window_size_glazing' => 'Large Glass Facade',
            'heat_generating_equipment' => 2,
        ]);
        $room2Id = DB::table('ocular_inspection_rooms')->insertGetId([
            'booking_id' => $b04A->booking_id,
            'room_name' => 'Main Living & Dining Area',
            'unit_of_measurement' => 'Meters',
            'room_length' => 6.0,
            'room_width' => 4.5,
            'ceiling_height' => 3.0,
            'room_category' => 'Living Room',
            'sun_exposure_level' => 'Moderate',
            'maximum_occupancy' => 6,
            'window_size_glazing' => 'Large Glass Facade',
            'heat_generating_equipment' => 2,
            'estimated_btu' => $room2Calc['estimated_btu'],
            'estimated_hp' => $room2Calc['estimated_hp'],
            'created_by' => $headTech->user_id,
            'created_at' => $b04ADate->copy()->addHours(2),
            'updated_at' => $b04ADate->copy()->addHours(2),
        ], 'room_id');

        $rec1Id = DB::table('ocular_inspection_recommendations')->insertGetId([
            'booking_id' => $b04A->booking_id,
            'room_id' => $room1Id,
            'ac_unit_id' => $acDaikinSold?->ac_unit_id,
            'recommended_capacity' => 1.5,
            'recommended_ac_type' => 'Wall-Mounted Split',
            'motor_type_recommendation' => 'Inverter',
            'brand_recommendation' => 'Daikin',
            'price_range_label' => '₱34,999',
            'model' => 'FTKQ35TVM D-Smart Queen Inverter',
            'inventory_status' => 'On-Hand',
            'unit_price' => 34999.00,
            'notes' => 'Ideal quiet inverter unit for West-facing master bedroom.',
            'status' => 'Selected',
            'created_by' => $adminAsst->user_id,
            'created_at' => $b04ADate->copy()->addHours(3),
            'updated_at' => $b04ADate->copy()->addHours(4),
        ], 'recommendation_id');

        $rec2Id = DB::table('ocular_inspection_recommendations')->insertGetId([
            'booking_id' => $b04A->booking_id,
            'room_id' => $room2Id,
            'ac_unit_id' => $acCarrierRes?->ac_unit_id,
            'recommended_capacity' => 2.0,
            'recommended_ac_type' => 'Wall-Mounted Split',
            'motor_type_recommendation' => 'Inverter',
            'brand_recommendation' => 'Carrier',
            'price_range_label' => '₱43,500',
            'model' => 'FP-53CSN018 Aura Inverter High Wall',
            'inventory_status' => 'On-Hand',
            'unit_price' => 43500.00,
            'notes' => 'Strong high-wall throw recommended for open living room with glass windows.',
            'status' => 'Selected',
            'created_by' => $adminAsst->user_id,
            'created_at' => $b04ADate->copy()->addHours(3),
            'updated_at' => $b04ADate->copy()->addHours(4),
        ], 'recommendation_id');

        // Completed AC Unit Order #1 (Daikin 1.5 HP) + Completed Installation Booking 4B
        $b04BDate = $workDay(-9, 9, 0);
        $daikinTiers = $acDaikinSold
            ? $warrantyService->resolveStoredTiers($acDaikinSold->warranty_tiers ?? null, (int) $acDaikinSold->warranty_period)
            : WarrantyTierService::PRESETS;

        $acOrder1 = AcUnitOrder::create([
            'ocular_booking_id' => $b04A->booking_id,
            'client_id' => $custRoberto->user_id,
            'recommendation_id' => $rec1Id,
            'ac_unit_id' => $acDaikinSold->ac_unit_id,
            'warranty_tiers_snapshot' => $daikinTiers,
            'quantity' => 1,
            'unit_price' => 34999.00,
            'total_unit_price' => 34999.00,
            'down_payment_amount' => 7000.00,
            'remaining_unit_balance' => 27999.00,
            'delivery_fee' => 500.00,
            'installation_fee' => 4500.00,
            'payment_method' => 'GCash',
            'fulfillment_type' => 'delivery_installation',
            'reference_number' => $this->nextGcashRef(),
            'sender_name' => $custRoberto->name,
            'sender_number' => $custRoberto->contact_number,
            'down_payment_status' => 'Approved',
            'down_payment_reviewed_by' => $adminAsst->user_id,
            'down_payment_reviewed_at' => $b04ADate->copy()->addDays(2),
            'delivery_address' => $custRoberto->address,
            'contact_number' => $custRoberto->contact_number,
            'order_status' => 'Completed',
            'confirmed_by' => $manager->user_id,
            'confirmed_at' => $b04BDate->copy()->addHours(5),
            'notes' => 'Master bedroom unit delivered and installed with 5-year compressor warranty activated.',
            'created_at' => $b04ADate->copy()->addDay(),
            'updated_at' => $b04BDate->copy()->addHours(5),
        ]);
        $receiptService->issueForAcUnitOrder($acOrder1, 'down_payment', $adminAsst);

        $b04B = Booking::create([
            'client_id' => $custRoberto->user_id,
            'service_id' => 1,
            'assigned_tech_id' => $headTech->user_id,
            'lead_technician_id' => $headTech->user_id,
            'assistant_technician_id' => $techDanilo->user_id,
            'assigned_team_id' => $team1?->team_id,
            'assigned_by' => $manager->user_id,
            'assigned_at' => $b04BDate->copy()->subDays(2),
            'scheduled_date' => $b04BDate,
            'booking_status' => 'Completed',
            'service_payment_method' => 'Cash',
            'quotation_status' => 'Signed by ' . $custRoberto->name,
            'service_order_status' => 'Completed',
            'policy_acknowledged' => true,
            'notes' => 'Company-supplied AC installation linked to Ocular Inspection #' . $b04A->booking_id . ' and AC Order #' . $acOrder1->order_id,
            'units_data' => [
                [
                    'unit_type' => 'Wall-Mounted Split Type',
                    'ac_type' => 'Split',
                    'motor_type' => 'Inverter',
                    'brand' => 'Daikin',
                    'model_number' => 'FTKQ35TVM D-Smart Queen Inverter',
                    'capacity_type' => 'hp',
                    'capacity' => '1.5 HP',
                    'horsepower' => 1.5,
                    'quantity' => 1,
                ],
            ],
            'service_details' => [
                'seed_key' => 'seed_b04b_completed_company_install',
                'install_type' => 'New Installation',
                'unit_available' => 'Yes (Purchased from Cooling Tower)',
                'company_supplied_unit' => true,
                'ac_unit_order_id' => $acOrder1->order_id,
                'booking_fee_waived' => true,
                'location_type' => 'Residential',
                'floor_level' => '2nd Floor',
                'primary_motor_type' => 'Inverter',
                'preferred_arrival_time' => '09:00 AM',
                'preferred_arrival_time_raw' => '09:00',
                'rate_type' => 'Regular Rate',
                'is_differential' => false,
                'job_started_by_tech' => true,
                'job_started_at' => $b04BDate->copy()->toISOString(),
                'requested_by_name' => $custRoberto->name,
                'unit_purchase_confirmed_at' => $b04BDate->copy()->addHours(5)->toISOString(),
                'completed_by_manager_at' => $b04BDate->copy()->addHours(5)->toISOString(),
                'payment_turnover' => [
                    'total_service_price' => 32999.00,
                    'installation_fee' => 4500.00,
                    'remaining_installation_fee' => 4500.00,
                    'unit_remaining_balance' => 27999.00,
                    'delivery_fee' => 500.00,
                    'ac_unit_order_id' => $acOrder1->order_id,
                    'reservation_down_payment' => 0.00,
                    'net_collected' => 32999.00,
                    'amount_turned_over' => 32999.00,
                    'payment_method' => 'Cash',
                    'diagnosis' => 'New installation site verified per ocular inspection report.',
                    'work_done' => 'Mounted indoor/outdoor brackets, flared 3m copper line, pulled deep vacuum to 450 microns, commissioned Daikin 1.5HP unit.',
                    'ac_brand' => 'Daikin',
                    'ac_type' => 'Wall-Mounted Split Type',
                    'collected_by_tech_id' => $headTech->user_id,
                    'collected_by_tech_name' => $headTech->name,
                    'turned_over_at' => $b04BDate->copy()->addHours(4)->toISOString(),
                    'verified_by_manager' => true,
                    'verified_by_user_id' => $manager->user_id,
                    'verified_at' => $b04BDate->copy()->addHours(5)->toISOString(),
                    'status' => 'Turnover Verified & Booking Completed',
                    'is_invalid' => false,
                    'invalid_reason' => null,
                ],
            ],
            'created_at' => $b04ADate->copy()->addDays(2),
            'updated_at' => $b04BDate->copy()->addHours(5),
        ]);

        $acOrder1->update(['installation_booking_id' => $b04B->booking_id]);

        $b04BPay = Payment::create([
            'booking_id' => $b04B->booking_id,
            'booking_price' => 5000.00,
            'unit_price' => 34999.00,
            'spare_parts_price' => 0.00,
            'amount_paid' => 32999.00,
            'payment_status' => 'Paid',
            'payment_method' => 'Cash',
            'payment_type' => 'Service Balance Turnover Payment',
            'notes' => 'Remaining AC unit balance + delivery & installation fee verified by Manager.',
            'payment_date' => $b04BDate->copy()->addHours(5),
            'created_at' => $b04BDate->copy()->addHours(4),
            'updated_at' => $b04BDate->copy()->addHours(5),
        ]);
        $b04BInv = $receiptService->issueForBookingPayment($b04B, $b04BPay, $manager);

        $this->seedChecklist($b04B, $headTech, $team1?->team_id, $tplSplitInstall, ToolChecklist::STATUS_COMPLETED, [
            ['item' => $wVacPump, 'qty' => 1, 'status' => 'returned'],
            ['item' => $wFlaring, 'qty' => 1, 'status' => 'returned'],
            ['item' => $wManifold, 'qty' => 1, 'status' => 'returned'],
            ['item' => $wCopper14, 'qty' => 1, 'status' => 'consumed'],
            ['item' => $wInsulation, 'qty' => 2, 'status' => 'consumed'],
            ['item' => $wVinylTape, 'qty' => 2, 'status' => 'consumed'],
            ['item' => $wSilicone, 'qty' => 1, 'status' => 'consumed'],
        ], $toolsMan, $manager, $b04BDate);

        $this->seedServiceReport($b04B, $headTech, 'Installation', 'Room pre-inspected via Ocular #' . $b04A->booking_id, 'Installed Daikin FTKQ35TVM 1.5HP split inverter, vacuum tested, verified condensate drainage and cooling performance.', null, 'First PMS recommended after 90 days to maintain full warranty.', 'Daikin', 'Wall-Mounted Split Type', 'DK-INV-2026-99202', $b04BDate, $b04BDate->copy()->addHours(4), 'Completed');
        $this->seedFeedback($b04B, 5, 'Smooth from free ocular inspection all the way to clean installation!', $b04BDate->copy()->addDay());
        $forecastingService->generateCustomerForecastForBooking($b04B->booking_id);

        if (Schema::hasTable('inventory_sales') && $acDaikinSold) {
            DB::table('inventory_sales')->updateOrInsert(
                ['sale_type' => 'ac_unit', 'ac_unit_id' => $acDaikinSold->ac_unit_id],
                [
                    'booking_id' => $b04B->booking_id,
                    'payment_id' => $b04BPay->payment_id,
                    'item_name' => 'Daikin FTKQ35TVM D-Smart Queen Inverter',
                    'brand' => 'Daikin',
                    'model' => 'FTKQ35TVM D-Smart Queen Inverter',
                    'serial_number' => 'DK-INV-2026-99202',
                    'sub_category' => 'Split',
                    'motor_type' => 'Inverter',
                    'item_type' => 'AC Unit',
                    'horsepower' => '1.5 HP',
                    'quantity' => 1,
                    'unit' => 'unit',
                    'cost_price' => 28500.00,
                    'unit_price' => 34999.00,
                    'total_amount' => 34999.00,
                    'profit' => 6499.00,
                    'payment_method' => 'Cash',
                    'payment_status' => 'Paid',
                    'client_id' => $custRoberto->user_id,
                    'customer_name' => $custRoberto->name,
                    'customer_contact' => $custRoberto->contact_number,
                    'customer_address' => $custRoberto->address,
                    'warranty_period' => 60,
                    'warranty_tiers_snapshot' => json_encode($daikinTiers),
                    'warranty_start_date' => $b04BDate->toDateString(),
                    'warranty_expiry_date' => $b04BDate->copy()->addYears(5)->toDateString(),
                    'warranty_status' => 'Active',
                    'sold_by' => $manager->user_id,
                    'sold_by_name' => $manager->name,
                    'receipt_reference_number' => $b04BInv?->receipt_number,
                    'notes' => 'Sold via Ocular Inspection #' . $b04A->booking_id . ' & Installation #' . $b04B->booking_id,
                    'sold_at' => $b04BDate->copy()->addHours(5),
                    'created_at' => $b04BDate->copy()->addHours(5),
                    'updated_at' => $b04BDate->copy()->addHours(5),
                ]
            );
        }

        // Also record Samsung direct AC unit sale for Eduardo Mendoza (replaces old Makati row with Zamboanga City)
        if (Schema::hasTable('inventory_sales') && $acSamsungSold) {
            $samTiers = $warrantyService->resolveStoredTiers($acSamsungSold->warranty_tiers ?? null, (int) $acSamsungSold->warranty_period);
            DB::table('inventory_sales')->updateOrInsert(
                ['sale_type' => 'ac_unit', 'ac_unit_id' => $acSamsungSold->ac_unit_id],
                [
                    'booking_id' => null,
                    'payment_id' => null,
                    'item_name' => 'Samsung AR24TYEAAWKN WindFree Premium Inverter',
                    'brand' => 'Samsung',
                    'model' => 'AR24TYEAAWKN WindFree Premium Inverter',
                    'serial_number' => 'SM-WNF-2026-88219',
                    'sub_category' => 'Split',
                    'motor_type' => 'Inverter',
                    'item_type' => 'AC Unit',
                    'horsepower' => '2.5 HP',
                    'quantity' => 1,
                    'unit' => 'unit',
                    'cost_price' => 44000.00,
                    'unit_price' => 52900.00,
                    'total_amount' => 52900.00,
                    'profit' => 8900.00,
                    'payment_method' => 'GCash',
                    'payment_status' => 'Paid',
                    'client_id' => $custEduardo->user_id,
                    'customer_name' => $custEduardo->name,
                    'customer_contact' => $custEduardo->contact_number,
                    'customer_address' => $custEduardo->address,
                    'warranty_period' => 120,
                    'warranty_tiers_snapshot' => json_encode($samTiers),
                    'warranty_start_date' => $today->copy()->subMonth()->toDateString(),
                    'warranty_expiry_date' => $today->copy()->subMonth()->addYears(10)->toDateString(),
                    'warranty_status' => 'Active',
                    'sold_by' => $adminAsst->user_id,
                    'sold_by_name' => $adminAsst->name,
                    'notes' => 'Direct showroom AC purchase with 10-year inverter compressor warranty.',
                    'sold_at' => $today->copy()->subMonth(),
                    'created_at' => $today->copy()->subMonth(),
                    'updated_at' => $today->copy()->subMonth(),
                ]
            );
            $forecastingService->activateAcUnitWarrantyForecast($acSamsungSold->ac_unit_id, [
                'warranty_tiers_snapshot' => $samTiers,
                'warranty_period' => 120,
                'warranty_start_date' => $today->copy()->subMonth()->toDateString(),
                'warranty_expiry_date' => $today->copy()->subMonth()->addYears(10)->toDateString(),
                'customer_name' => $custEduardo->name,
                'customer_contact' => $custEduardo->contact_number,
            ]);
        }

        // =========================================================================
        // SCENARIO 5: Completed Cleaning with Resolved Customer Complaint
        // =========================================================================
        $b05Date = $workDay(-12, 13, 30);
        $b05 = Booking::create([
            'client_id' => $custAngela->user_id,
            'service_id' => 3,
            'assigned_tech_id' => $techJomar->user_id,
            'lead_technician_id' => $techJomar->user_id,
            'assistant_technician_id' => $techNestor->user_id,
            'assigned_team_id' => $team5?->team_id,
            'assigned_by' => $manager->user_id,
            'assigned_at' => $b05Date->copy()->subDays(2),
            'scheduled_date' => $b05Date,
            'booking_status' => 'Approved',
            'service_payment_method' => 'Cash',
            'quotation_status' => 'Signed by ' . $custAngela->name,
            'service_order_status' => 'Completed',
            'policy_acknowledged' => true,
            'notes' => 'Routine split-type preventive cleaning in Brgy. Putik.',
            'units_data' => [
                [
                    'unit_type' => 'Wall-Mounted Split Type',
                    'ac_type' => 'Wall-Mounted Split Type',
                    'motor_type' => 'Inverter',
                    'brand' => 'Carrier',
                    'model_number' => 'FP-53CSN012',
                    'capacity_type' => 'hp',
                    'capacity' => '1.0 HP',
                    'quantity' => 1,
                ],
            ],
            'service_details' => [
                'seed_key' => 'seed_b05_completed_with_complaint',
                'service_type' => 'Standard Basic Filter Cleaning',
                'last_cleaned' => '6–12 months ago',
                'primary_motor_type' => 'Inverter',
                'preferred_arrival_time' => '01:30 PM',
                'preferred_arrival_time_raw' => '13:30',
                'rate_type' => 'Regular Rate',
                'is_differential' => false,
                'job_started_by_tech' => true,
                'job_started_at' => $b05Date->copy()->addMinutes(20)->toISOString(),
                'requested_by_name' => $custAngela->name,
                'completed_by_manager_at' => $b05Date->copy()->addHours(3)->toISOString(),
                'payment_turnover' => [
                    'total_service_price' => 1200.00,
                    'installation_fee' => 1200.00,
                    'remaining_installation_fee' => 1150.00,
                    'reservation_down_payment' => 50.00,
                    'net_collected' => 1150.00,
                    'amount_turned_over' => 1150.00,
                    'payment_method' => 'Cash',
                    'diagnosis' => 'Clogged pre-filters and dusty indoor coil.',
                    'work_done' => 'Cleaned filters, pressure-washed evaporator and outdoor condenser coils, checked drain flow.',
                    'ac_brand' => 'Carrier',
                    'ac_type' => 'Wall-Mounted Split Type',
                    'collected_by_tech_id' => $techJomar->user_id,
                    'collected_by_tech_name' => $techJomar->name,
                    'turned_over_at' => $b05Date->copy()->addHours(2)->toISOString(),
                    'verified_by_manager' => true,
                    'verified_by_user_id' => $manager->user_id,
                    'verified_at' => $b05Date->copy()->addHours(3)->toISOString(),
                    'status' => 'Turnover Verified & Booking Completed',
                    'is_invalid' => false,
                    'invalid_reason' => null,
                ],
            ],
            'created_at' => $b05Date->copy()->subDays(3),
            'updated_at' => $b05Date->copy()->addHours(3),
        ]);

        $b05ResPay = $this->createReservationPayment($b05, $custAngela, 50.00, 'Paid', $b05Date->copy()->subDays(3));
        $receiptService->issueForBookingPayment($b05, $b05ResPay, $manager);
        $b05->update(['booking_status' => 'Completed']);
        $b05BalPay = Payment::create([
            'booking_id' => $b05->booking_id,
            'booking_price' => 1200.00,
            'amount_paid' => 1150.00,
            'payment_status' => 'Paid',
            'payment_method' => 'Cash',
            'payment_type' => 'Service Balance Turnover Payment',
            'notes' => 'Verified by Manager.',
            'payment_date' => $b05Date->copy()->addHours(3),
            'created_at' => $b05Date->copy()->addHours(2),
            'updated_at' => $b05Date->copy()->addHours(3),
        ]);
        $receiptService->issueForBookingPayment($b05->fresh(), $b05BalPay, $manager);
        $this->seedChecklist($b05, $techJomar, $team5?->team_id, $tplCleaningKit, ToolChecklist::STATUS_COMPLETED, [
            ['item' => $wWasher, 'qty' => 1, 'status' => 'returned'],
            ['item' => $wWashBag, 'qty' => 1, 'status' => 'consumed'],
        ], $toolsMan, $manager, $b05Date);
        $this->seedServiceReport($b05, $techJomar, 'Cleaning / Preventive Maintenance', 'Dust buildup on filter mesh and blower.', 'Completed standard cleaning and drain flush.', null, 'Next service due in 3 months.', 'Carrier', 'Wall-Mounted Split Type', 'CR-PUTIK-09', $b05Date, $b05Date->copy()->addHours(2), 'Completed');
        $this->seedFeedback($b05, 4, 'Technicians arrived a bit late due to rain along Putik highway, but the cleaning job itself was spotless.', $b05Date->copy()->addDay());
        $forecastingService->generateCustomerForecastForBooking($b05->booking_id);

        // =========================================================================
        // SCENARIO 6: In-Progress — Payment Turnover Awaiting Manager Verification!
        // =========================================================================
        $b06Date = $workDay(0, 9, 0);
        $b06 = Booking::create([
            'client_id' => $custMaricel->user_id,
            'service_id' => 2,
            'assigned_tech_id' => $techArnel->user_id,
            'lead_technician_id' => $techArnel->user_id,
            'assistant_technician_id' => $techMark->user_id,
            'assigned_team_id' => $team2?->team_id,
            'assigned_by' => $manager->user_id,
            'assigned_at' => $b06Date->copy()->subDays(2),
            'scheduled_date' => $b06Date,
            'booking_status' => 'In-Progress',
            'service_payment_method' => 'Cash',
            'quotation_status' => 'Signed by ' . $custMaricel->name,
            'service_order_status' => 'Service Order Generated',
            'policy_acknowledged' => true,
            'notes' => 'Water leaking from indoor unit & weak cooling. Technician turned over ₱3,150 cash to Manager for verification.',
            'units_data' => [
                [
                    'unit_type' => 'Wall-Mounted Split Type',
                    'ac_type' => 'Wall-Mounted Split Type',
                    'motor_type' => 'Inverter',
                    'brand' => 'LG',
                    'model_number' => 'HSN12ISY2',
                    'capacity_type' => 'hp',
                    'capacity' => '1.5 HP',
                    'quantity' => 1,
                    'issue' => 'Water Leaking, Weak Cooling',
                ],
            ],
            'service_details' => [
                'seed_key' => 'seed_b06_inprogress_turnover_pending',
                'problems' => ['Water Leaking', 'Weak Cooling'],
                'description' => 'Indoor unit drips water along bedroom wall after 30 minutes of operation.',
                'primary_motor_type' => 'Inverter',
                'preferred_arrival_time' => '09:00 AM',
                'preferred_arrival_time_raw' => '09:00',
                'rate_type' => 'Regular Rate',
                'is_differential' => false,
                'job_started_by_tech' => true,
                'job_started_at' => $b06Date->copy()->toISOString(),
                'payment_turnover' => [
                    'total_service_price' => 3200.00,
                    'installation_fee' => 3200.00,
                    'remaining_installation_fee' => 3150.00,
                    'reservation_down_payment' => 50.00,
                    'net_collected' => 3150.00,
                    'payment_method' => 'Cash',
                    'diagnosis' => 'Blocked drain pan outlet and minor flare-nut R32 refrigerant seepage (low suction at 92 PSI).',
                    'work_done' => 'Cleared drain line blockage, re-flared 1/4" liquid line connection, vacuumed and topped up R32 refrigerant to spec.',
                    'ac_brand' => 'LG',
                    'ac_type' => 'Wall-Mounted Split Type',
                    'parts_replaced' => 'Flare nut & R32 refrigerant top-up',
                    'collected_by_tech_id' => $techArnel->user_id,
                    'collected_by_tech_name' => $techArnel->name,
                    'turned_over_at' => $now->copy()->subHours(1)->toISOString(),
                    'status' => 'Turned Over to Manager — Awaiting Verification',
                    'is_invalid' => false,
                    'invalid_reason' => null,
                ],
            ],
            'created_at' => $b06Date->copy()->subDays(3),
            'updated_at' => $now->copy()->subHours(1),
        ]);

        $b06ResPay = $this->createReservationPayment($b06, $custMaricel, 50.00, 'Paid', $b06Date->copy()->subDays(3));
        $receiptService->issueForBookingPayment($b06, $b06ResPay, $manager);
        Payment::create([
            'booking_id' => $b06->booking_id,
            'booking_price' => 3200.00,
            'amount_paid' => 3150.00,
            'payment_status' => 'Pending',
            'payment_method' => 'Cash',
            'payment_type' => 'Service Balance Payment',
            'notes' => 'Collected by technician after service (₱50.00 reservation deducted) and turned over to Manager.',
            'payment_date' => $now->copy()->subHours(1),
            'created_at' => $now->copy()->subHours(1),
            'updated_at' => $now->copy()->subHours(1),
        ]);
        $this->seedQuotationDocument($b06, $custMaricel, $adminAsst, $superAdmin, 'Drain Line Repair & R32 Leak Fix (LG 1.5HP Split)', [
            ['description' => 'Leak Troubleshooting, Re-flaring & Drain Pan De-clogging', 'quantity' => 1, 'unit_price' => 1700.00, 'discount' => 0, 'tax_rate' => 12],
            ['description' => 'R32 Refrigerant System Recharging & Pressure Balancing', 'quantity' => 1, 'unit_price' => 1500.00, 'discount' => 0, 'tax_rate' => 12],
        ], $b06Date->copy()->subDay(), 'Finalized');
        $this->seedChecklist($b06, $techArnel, $team2?->team_id, $tplRepairKit, ToolChecklist::STATUS_COMPLETED, [
            ['item' => $wVacPump, 'qty' => 1, 'status' => 'returned'],
            ['item' => $wManifold, 'qty' => 1, 'status' => 'returned'],
            ['item' => $wFlaring, 'qty' => 1, 'status' => 'returned'],
            ['item' => $wR32, 'qty' => 1, 'status' => 'consumed'],
        ], $toolsMan, $manager, $b06Date);
        $this->seedServiceReport($b06, $techArnel, 'Repair / Check-up', 'Blocked drain line and weeping flare joint on 1/4" liquid line.', 'Re-flared joint, pressure tested, evacuated, recharged R32, cleared drain line.', 'Flare nut & R32 top-up', 'Awaiting Manager turnover verification.', 'LG', 'Wall-Mounted Split Type', 'LG-SM-1204', $b06Date, $now->copy()->subHours(1), 'In-Progress');
        $this->seedScheduleRows($b06, [$techArnel->user_id, $techMark->user_id], $b06Date, 3);

        // =========================================================================
        // SCENARIO 7: In-Progress — Payment Turnover Marked INVALID by Manager (Needs Resubmission)
        // =========================================================================
        $b07Date = $workDay(0, 10, 30);
        $b07 = Booking::create([
            'client_id' => $custColdChain->user_id,
            'service_id' => 2,
            'assigned_tech_id' => $techGil->user_id,
            'lead_technician_id' => $techGil->user_id,
            'assistant_technician_id' => $techEdu->user_id,
            'assigned_team_id' => $team4?->team_id,
            'assigned_by' => $manager->user_id,
            'assigned_at' => $b07Date->copy()->subDays(2),
            'scheduled_date' => $b07Date,
            'booking_status' => 'In-Progress',
            'service_payment_method' => 'GCash',
            'quotation_status' => 'Signed by ' . $custColdChain->name,
            'service_order_status' => 'Service Order Generated',
            'policy_acknowledged' => true,
            'notes' => 'Commercial ceiling suspended condenser bearing noise. [Manager Invalidated Turnover]: GCash reference mismatch.',
            'units_data' => [
                [
                    'unit_type' => 'Ceiling Suspended',
                    'ac_type' => 'Ceiling Suspended',
                    'motor_type' => 'Inverter',
                    'brand' => 'York',
                    'model_number' => 'YC-50CS',
                    'capacity_type' => 'commercial',
                    'capacity' => '5.0 TR',
                    'quantity' => 2,
                    'issue' => 'Unusual Vibration or Noise',
                ],
            ],
            'service_details' => [
                'seed_key' => 'seed_b07_inprogress_turnover_invalid',
                'problems' => ['Unusual Vibration or Noise', 'Weak Cooling'],
                'description' => 'Loud metallic rattle from outdoor condenser bay #2 at San Jose Gusu warehouse.',
                'primary_motor_type' => 'Inverter',
                'preferred_arrival_time' => '10:30 AM',
                'preferred_arrival_time_raw' => '10:30',
                'rate_type' => 'Regular Rate',
                'is_differential' => false,
                'job_started_by_tech' => true,
                'job_started_at' => $b07Date->copy()->toISOString(),
                'payment_turnover' => [
                    'total_service_price' => 6800.00,
                    'installation_fee' => 6800.00,
                    'remaining_installation_fee' => 6750.00,
                    'reservation_down_payment' => 50.00,
                    'net_collected' => 6750.00,
                    'payment_method' => 'GCash',
                    'reference_number' => '9042611990000',
                    'diagnosis' => 'Worn condenser fan motor mounts and misaligned fan blade causing heavy vibration.',
                    'work_done' => 'Replaced anti-vibration mounts, balanced fan blade assembly, tightened shroud bolts, checked refrigerant subcooling.',
                    'ac_brand' => 'York',
                    'ac_type' => 'Ceiling Suspended',
                    'collected_by_tech_id' => $techGil->user_id,
                    'collected_by_tech_name' => $techGil->name,
                    'turned_over_at' => $now->copy()->subHours(2)->toISOString(),
                    'status' => 'Invalid',
                    'is_invalid' => true,
                    'invalid_reason' => 'GCash reference number did not match our settlement statement. Please verify the customer transfer screenshot and resubmit.',
                    'invalidated_at' => $now->copy()->subMinutes(45)->toISOString(),
                    'invalidated_by_user_id' => $manager->user_id,
                ],
            ],
            'created_at' => $b07Date->copy()->subDays(3),
            'updated_at' => $now->copy()->subMinutes(45),
        ]);

        $b07ResPay = $this->createReservationPayment($b07, $custColdChain, 50.00, 'Paid', $b07Date->copy()->subDays(3));
        $receiptService->issueForBookingPayment($b07, $b07ResPay, $manager);
        Payment::create([
            'booking_id' => $b07->booking_id,
            'booking_price' => 6800.00,
            'amount_paid' => 6750.00,
            'payment_status' => 'Pending',
            'payment_method' => 'GCash',
            'reference_number' => '9042611990000',
            'payment_type' => 'Service Balance Payment',
            'notes' => 'Turned over by technician — marked Invalid by Manager pending corrected GCash ref.',
            'payment_date' => $now->copy()->subHours(2),
            'created_at' => $now->copy()->subHours(2),
            'updated_at' => $now->copy()->subMinutes(45),
        ]);
        $this->seedQuotationDocument($b07, $custColdChain, $adminAsst, $superAdmin, 'Commercial York 5.0TR Condenser Vibration & Fan Repair', [
            ['description' => 'Commercial Condenser Fan Re-alignment, Mount Replacement & Diagnostic (2 Units)', 'quantity' => 2, 'unit_price' => 3400.00, 'discount' => 0, 'tax_rate' => 12],
        ], $b07Date->copy()->subDay(), 'Finalized');
        $this->seedChecklist($b07, $techGil, $team4?->team_id, $tplRepairKit, ToolChecklist::STATUS_COMPLETED, [
            ['item' => $wClampMeter, 'qty' => 1, 'status' => 'returned'],
            ['item' => $wLeakDet, 'qty' => 1, 'status' => 'returned'],
            ['item' => $wElecTape, 'qty' => 1, 'status' => 'consumed'],
        ], $toolsMan, $manager, $b07Date);
        $this->seedServiceReport($b07, $techGil, 'Repair / Check-up', 'Degraded rubber isolators and loose condenser blade hub.', 'Installed new isolators, balanced fan blade, confirmed normal amp draw.', 'Condenser anti-vibration pads', 'Pending corrected payment turnover reference.', 'York', 'Ceiling Suspended', 'YK-CC-5002', $b07Date, $now->copy()->subHours(2), 'In-Progress');
        $this->seedScheduleRows($b07, [$techGil->user_id, $techEdu->user_id], $b07Date, 3);

        // =========================================================================
        // SCENARIO 8: In-Progress — Active Field Custody (Checklist Approved, Power Tool Borrowed, Waiting to Sign Quotation)
        // =========================================================================
        $b08Date = $workDay(0, 13, 30);
        $b08 = Booking::create([
            'client_id' => $custEduardo->user_id,
            'service_id' => 1,
            'assigned_tech_id' => $headTech->user_id,
            'lead_technician_id' => $headTech->user_id,
            'assistant_technician_id' => $techDanilo->user_id,
            'assigned_team_id' => $team1?->team_id,
            'assigned_by' => $manager->user_id,
            'assigned_at' => $b08Date->copy()->subDays(2),
            'scheduled_date' => $b08Date,
            'booking_status' => 'In-Progress',
            'service_payment_method' => 'Cash',
            'quotation_status' => 'waiting for customer to sign',
            'service_order_status' => 'Service Order Generated',
            'policy_acknowledged' => true,
            'notes' => 'Guest room window-type relocation to newly constructed wall sleeve. Team currently on-site.',
            'units_data' => [
                [
                    'unit_type' => 'Window Type',
                    'ac_type' => 'Window Type',
                    'motor_type' => 'Inverter',
                    'brand' => 'Kolin',
                    'model_number' => 'KAG-100WCINV',
                    'capacity_type' => 'hp',
                    'capacity' => '1.0 HP',
                    'quantity' => 1,
                ],
            ],
            'service_details' => [
                'seed_key' => 'seed_b08_inprogress_active_tools_borrowed',
                'install_type' => 'Relocation',
                'unit_available' => 'Yes',
                'company_supplied_unit' => false,
                'location_type' => 'Residential',
                'floor_level' => '1st Floor / Ground',
                'electrical_available' => 'Yes',
                'primary_motor_type' => 'Inverter',
                'preferred_arrival_time' => '01:30 PM',
                'preferred_arrival_time_raw' => '13:30',
                'rate_type' => 'Regular Rate',
                'is_differential' => false,
                'job_started_by_tech' => true,
                'job_started_at' => $b08Date->copy()->toISOString(),
                'checklist_approved_by_name' => $manager->name,
            ],
            'created_at' => $b08Date->copy()->subDays(3),
            'updated_at' => $now->copy()->subMinutes(30),
        ]);

        $b08ResPay = $this->createReservationPayment($b08, $custEduardo, 50.00, 'Paid', $b08Date->copy()->subDays(3));
        $receiptService->issueForBookingPayment($b08, $b08ResPay, $manager);
        $this->seedQuotationDocument($b08, $custEduardo, $adminAsst, $superAdmin, 'Window-Type Unit Relocation & Bracket Framing (Kolin 1.0HP)', [
            ['description' => 'Dismantling, Wall Sleeve Framing & Re-Installation of 1.0HP Window Inverter', 'quantity' => 1, 'unit_price' => 2200.00, 'discount' => 0, 'tax_rate' => 12],
            ['description' => 'Silicone Weatherproofing & Steel Support Angle Bar', 'quantity' => 1, 'unit_price' => 450.00, 'discount' => 0, 'tax_rate' => 12],
        ], $b08Date->copy()->subDay(), 'Finalized');

        // Checklist Approved -> Power Tool (Bosch Drill) actively Borrowed in inventory & Checked Out!
        $this->seedChecklist($b08, $headTech, $team1?->team_id, $tplSplitInstall, ToolChecklist::STATUS_APPROVED, [
            ['item' => $wDrill, 'qty' => 1, 'status' => 'assigned'],
            ['item' => $wSpiritLvl, 'qty' => 1, 'status' => 'assigned'],
            ['item' => $wTapeMeas, 'qty' => 1, 'status' => 'assigned'],
            ['item' => $wSilicone, 'qty' => 1, 'status' => 'consumed'],
        ], $toolsMan, $manager, $b08Date);
        if ($wDrill) {
            DB::table('inventory_items')->where('item_id', $wDrill->item_id)->update([
                'quantity_on_hand' => 0,
                'status' => 'Borrowed',
                'last_updated' => $now,
            ]);
        }
        $this->seedServiceReport($b08, $headTech, 'Installation', null, null, null, null, 'Kolin', 'Window Type', null, $b08Date, null, 'In-Progress');
        $this->seedScheduleRows($b08, [$headTech->user_id, $techDanilo->user_id], $b08Date, 3);

        // =========================================================================
        // SCENARIO 9: In-Progress — Checklist Partially Completed by Tools Man (Awaiting Manager Stage-2 Completion)
        // =========================================================================
        $b09Date = $workDay(-1, 8, 30);
        $b09 = Booking::create([
            'client_id' => $custClarissa->user_id,
            'service_id' => 3,
            'assigned_tech_id' => $techRodel->user_id,
            'lead_technician_id' => $techRodel->user_id,
            'assistant_technician_id' => $techCris->user_id,
            'assigned_team_id' => $team3?->team_id,
            'assigned_by' => $manager->user_id,
            'assigned_at' => $b09Date->copy()->subDays(2),
            'scheduled_date' => $b09Date,
            'booking_status' => 'In-Progress',
            'service_payment_method' => 'Cash',
            'quotation_status' => 'waiting for customer to sign',
            'service_order_status' => 'Service Order Generated',
            'policy_acknowledged' => true,
            'notes' => '2x Samsung Split-Type filter & coil cleaning. Tools returned to Pedro Reyes — awaiting Manager final checklist completion.',
            'units_data' => [
                [
                    'unit_type' => 'Wall-Mounted Split Type',
                    'ac_type' => 'Wall-Mounted Split Type',
                    'motor_type' => 'Inverter',
                    'brand' => 'Samsung',
                    'model_number' => 'AR12TYHYE',
                    'capacity_type' => 'hp',
                    'capacity' => '1.0 HP',
                    'quantity' => 2,
                ],
            ],
            'service_details' => [
                'seed_key' => 'seed_b09_inprogress_checklist_partial_complete',
                'service_type' => 'Standard Basic Filter Cleaning',
                'last_cleaned' => '3–6 months ago',
                'primary_motor_type' => 'Inverter',
                'preferred_arrival_time' => '08:30 AM',
                'preferred_arrival_time_raw' => '08:30',
                'rate_type' => 'Regular Rate',
                'is_differential' => false,
                'job_started_by_tech' => true,
                'job_started_at' => $b09Date->copy()->toISOString(),
                'checklist_approved_by_name' => $manager->name,
            ],
            'created_at' => $b09Date->copy()->subDays(3),
            'updated_at' => $now->copy()->subHours(2),
        ]);

        $b09ResPay = $this->createReservationPayment($b09, $custClarissa, 50.00, 'Paid', $b09Date->copy()->subDays(3));
        $receiptService->issueForBookingPayment($b09, $b09ResPay, $manager);
        $this->seedQuotationDocument($b09, $custClarissa, $adminAsst, $superAdmin, 'Preventive Cleaning for 2x Samsung 1.0HP Split Units', [
            ['description' => 'Standard Filter & Evaporator Cleaning — Samsung 1.0HP Split', 'quantity' => 2, 'unit_price' => 1100.00, 'discount' => 0, 'tax_rate' => 12],
        ], $b09Date->copy()->subDay(), 'Finalized');
        $this->seedChecklist($b09, $techRodel, $team3?->team_id, $tplCleaningKit, ToolChecklist::STATUS_PARTIALLY_COMPLETED, [
            ['item' => $wWasher, 'qty' => 1, 'status' => 'returned'],
            ['item' => $wScrewdrv, 'qty' => 1, 'status' => 'returned'],
            ['item' => $wChemical, 'qty' => 1, 'status' => 'consumed'],
        ], $toolsMan, $manager, $b09Date);
        $this->seedServiceReport($b09, $techRodel, 'Cleaning / Preventive Maintenance', 'Routine dust accumulation on indoor fins.', 'Completed washdown and filter cleaning on both bedroom units.', null, 'Awaiting final checklist completion and payment turnover.', 'Samsung', 'Wall-Mounted Split Type', 'SM-GW-101', $b09Date, null, 'In-Progress');
        $this->seedScheduleRows($b09, [$techRodel->user_id, $techCris->user_id], $b09Date, 3);

        // =========================================================================
        // SCENARIO 10: In-Progress — Failed Booking Reported by Technician (Pending Manager Review!)
        // =========================================================================
        $b10Date = $workDay(-1, 14, 0);
        $b10 = Booking::create([
            'client_id' => $custJericho->user_id,
            'service_id' => 2,
            'assigned_tech_id' => $techJomar->user_id,
            'lead_technician_id' => $techJomar->user_id,
            'assistant_technician_id' => $techNestor->user_id,
            'assigned_team_id' => $team5?->team_id,
            'assigned_by' => $manager->user_id,
            'assigned_at' => $b10Date->copy()->subDays(2),
            'scheduled_date' => $b10Date,
            'booking_status' => 'In-Progress',
            'service_payment_method' => 'Cash',
            'quotation_status' => 'waiting for customer to sign',
            'service_order_status' => 'Service Order Generated',
            'policy_acknowledged' => true,
            'notes' => "[Technician Failed Booking Report by {$techJomar->name}]: Customer declined to sign the on-site quotation after compressor replacement estimate exceeded their budget.",
            'units_data' => [
                [
                    'unit_type' => 'Wall-Mounted Split Type',
                    'ac_type' => 'Wall-Mounted Split Type',
                    'motor_type' => 'Non-Inverter',
                    'brand' => 'Midea',
                    'model_number' => 'MSAF-18CRN',
                    'capacity_type' => 'hp',
                    'capacity' => '2.0 HP',
                    'quantity' => 1,
                    'issue' => 'Unit Not Turning On',
                ],
            ],
            'service_details' => [
                'seed_key' => 'seed_b10_inprogress_failed_booking_pending_review',
                'problems' => ['Unit Not Turning On', 'Electrical Issue'],
                'description' => 'Breaker trips immediately whenever outdoor unit tries to kick in.',
                'primary_motor_type' => 'Non-Inverter',
                'preferred_arrival_time' => '02:00 PM',
                'preferred_arrival_time_raw' => '14:00',
                'rate_type' => 'Regular Rate',
                'is_differential' => false,
                'job_started_by_tech' => true,
                'job_started_at' => $b10Date->copy()->toISOString(),
                'failed_booking' => [
                    'status' => 'Pending Manager Review',
                    'reason' => 'Customer declined to sign the on-site quotation after grounded compressor diagnosis and replacement estimate exceeded their budget.',
                    'submitted_by_user_id' => $techJomar->user_id,
                    'submitted_by_name' => $techJomar->name,
                    'submitted_at' => $now->copy()->subHours(3)->toISOString(),
                    'decision' => null,
                    'reviewed_by_user_id' => null,
                    'reviewed_by_name' => null,
                    'reviewed_at' => null,
                    'review_notes' => null,
                    'invalid_reason' => null,
                ],
            ],
            'created_at' => $b10Date->copy()->subDays(3),
            'updated_at' => $now->copy()->subHours(3),
        ]);

        $b10ResPay = $this->createReservationPayment($b10, $custJericho, 50.00, 'Paid', $b10Date->copy()->subDays(3));
        $receiptService->issueForBookingPayment($b10, $b10ResPay, $manager);
        $this->seedQuotationDocument($b10, $custJericho, $adminAsst, $superAdmin, '2.0HP Grounded Compressor Replacement Estimate (Midea)', [
            ['description' => '2.0HP Rotary Compressor Replacement, Brazing & System Flushing', 'quantity' => 1, 'unit_price' => 14500.00, 'discount' => 0, 'tax_rate' => 12],
        ], $b10Date->copy()->subDay(), 'Finalized');
        // Tools & unused materials fully returned and checklist Completed so Manager can review Failed Booking right away
        $this->seedChecklist($b10, $techJomar, $team5?->team_id, $tplRepairKit, ToolChecklist::STATUS_COMPLETED, [
            ['item' => $wClampMeter, 'qty' => 1, 'status' => 'returned'],
            ['item' => $wManifold, 'qty' => 1, 'status' => 'returned'],
            ['item' => $wElecTape, 'qty' => 2, 'status' => 'returned', 'qty_returned' => 2],
        ], $toolsMan, $manager, $b10Date);
        $this->seedScheduleRows($b10, [$techJomar->user_id, $techNestor->user_id], $b10Date, 2);

        // =========================================================================
        // SCENARIO 11: Approved (Upcoming +2WD) — Checklist Partially Approved by Tools Man (Ready for Manager Final Approval!)
        // =========================================================================
        $b11Date = $workDay(2, 9, 0);
        $b11 = Booking::create([
            'client_id' => $custHotel->user_id,
            'service_id' => 1,
            'assigned_tech_id' => $headTech->user_id,
            'lead_technician_id' => $headTech->user_id,
            'assistant_technician_id' => $techDanilo->user_id,
            'assigned_team_id' => $team1?->team_id,
            'assigned_by' => $manager->user_id,
            'assigned_at' => $now->copy()->subDay(),
            'scheduled_date' => $b11Date,
            'booking_status' => 'Approved',
            'service_payment_method' => 'GCash',
            'quotation_status' => 'Quotation Issued',
            'service_order_status' => 'Pending Quotation',
            'policy_acknowledged' => true,
            'notes' => 'New executive suite installation (2x Daikin 2.0HP customer-supplied units). Checklist partially approved by Pedro Reyes.',
            'units_data' => [
                [
                    'unit_type' => 'Wall-Mounted Split Type',
                    'ac_type' => 'Wall-Mounted Split Type',
                    'motor_type' => 'Inverter',
                    'brand' => 'Daikin',
                    'model_number' => 'FTKQ50TVM',
                    'capacity_type' => 'hp',
                    'capacity' => '2.0 HP',
                    'quantity' => 2,
                ],
            ],
            'service_details' => [
                'seed_key' => 'seed_b11_approved_checklist_partial_approved',
                'install_type' => 'New Installation',
                'unit_available' => 'Yes',
                'company_supplied_unit' => false,
                'location_type' => 'Commercial',
                'floor_level' => '3rd Floor',
                'electrical_available' => 'Yes',
                'piping_available' => 'No',
                'drain_line_available' => 'Yes',
                'primary_motor_type' => 'Inverter',
                'preferred_arrival_time' => '09:00 AM',
                'preferred_arrival_time_raw' => '09:00',
                'rate_type' => 'Regular Rate',
                'is_differential' => false,
            ],
            'created_at' => $now->copy()->subDays(2),
            'updated_at' => $now->copy()->subHours(4),
        ]);

        $b11ResPay = $this->createReservationPayment($b11, $custHotel, 50.00, 'Paid', $now->copy()->subDays(2));
        $receiptService->issueForBookingPayment($b11, $b11ResPay, $manager);
        $this->seedQuotationDocument($b11, $custHotel, $adminAsst, $superAdmin, 'Executive Suite Split-Type Installation (2x Daikin 2.0HP)', [
            ['description' => 'Standard Split-Type Installation Labor (2.0HP Inverter)', 'quantity' => 2, 'unit_price' => 4500.00, 'discount' => 0, 'tax_rate' => 12],
            ['description' => 'Additional Insulated Copper Tubing & Breaker Provision', 'quantity' => 2, 'unit_price' => 1650.00, 'discount' => 0, 'tax_rate' => 12],
        ], $today, 'Finalized');
        $this->seedChecklist($b11, $headTech, $team1?->team_id, $tplSplitInstall, ToolChecklist::STATUS_PARTIALLY_APPROVED, [
            ['item' => $wVacPump, 'qty' => 1, 'status' => 'assigned'],
            ['item' => $wFlaring, 'qty' => 1, 'status' => 'assigned'],
            ['item' => $wManifold, 'qty' => 1, 'status' => 'assigned'],
            ['item' => $wCopper14, 'qty' => 2, 'status' => 'consumed'],
            ['item' => $wInsulation, 'qty' => 4, 'status' => 'consumed'],
        ], $toolsMan, null, $now->copy()->subHours(4));
        $this->seedScheduleRows($b11, [$headTech->user_id, $techDanilo->user_id], $b11Date, 4);

        // =========================================================================
        // SCENARIO 12: Approved (Upcoming +2WD) — Linked Paid Spare Part Order (Deliver & Replace) + Pending Checklist
        // =========================================================================
        $b12Date = $workDay(2, 13, 30);
        $b12ItemOrder = null;

        if ($spStepper) {
            $b12ItemOrder = ItemOrder::create([
                'client_id' => $custClarissa->user_id,
                'item_id' => $spStepper->item_id,
                'item_category' => 'spare_part',
                'quantity' => 1,
                'is_order_base' => false,
                'stock_deducted' => true,
                'unit_price' => 890.00,
                'total_amount' => 890.00,
                'down_payment_amount' => 445.00,
                'amount_paid' => 445.00,
                'remaining_balance' => 445.00,
                'payment_method' => 'GCash',
                'reference_number' => $this->nextGcashRef(),
                'sender_name' => $custClarissa->name,
                'sender_number' => $custClarissa->contact_number,
                'payment_review_status' => 'Sufficient',
                'fulfillment_type' => 'delivery_replace',
                'order_status' => 'Scheduled for Replacement',
                'notes' => 'Customer selected Deliver & Replace — reservation fee waived.',
                'created_at' => $now->copy()->subDays(2),
                'updated_at' => $now->copy()->subDay(),
            ]);
            $receiptService->issueForItemOrder($b12ItemOrder, 'down_payment', $adminAsst);

            DB::table('inventory_items')->where('item_id', $spStepper->item_id)->update([
                'quantity_on_hand' => 0,
                'status' => 'Reserved',
                'last_updated' => $now,
            ]);
        }

        $b12 = Booking::create([
            'client_id' => $custClarissa->user_id,
            'service_id' => 2,
            'assigned_tech_id' => $techArnel->user_id,
            'lead_technician_id' => $techArnel->user_id,
            'assistant_technician_id' => $techMark->user_id,
            'assigned_team_id' => $team2?->team_id,
            'assigned_by' => $manager->user_id,
            'assigned_at' => $now->copy()->subHours(12),
            'scheduled_date' => $b12Date,
            'booking_status' => 'Approved',
            'service_payment_method' => 'Cash',
            'quotation_status' => 'Pending Assessment',
            'service_order_status' => 'Pending Quotation',
            'policy_acknowledged' => true,
            'notes' => 'Deliver & replace indoor swing louver stepper motor (Booking fee waived via paid spare part order).',
            'units_data' => [
                [
                    'unit_type' => 'Wall-Mounted Split Type',
                    'ac_type' => 'Wall-Mounted Split Type',
                    'motor_type' => 'Inverter',
                    'brand' => 'Panasonic',
                    'model_number' => 'CS-PU9WKQ',
                    'capacity_type' => 'hp',
                    'capacity' => '1.0 HP',
                    'quantity' => 1,
                    'issue' => 'Remote / Control Problem',
                ],
            ],
            'service_details' => [
                'seed_key' => 'seed_b12_approved_spare_part_pending_checklist',
                'problems' => ['Other'],
                'description' => 'Indoor swing louver stuck halfway; replacement stepper motor ordered from catalog.',
                'primary_motor_type' => 'Inverter',
                'preferred_arrival_time' => '01:30 PM',
                'preferred_arrival_time_raw' => '13:30',
                'rate_type' => 'Regular Rate',
                'is_differential' => false,
                'item_order_id' => $b12ItemOrder?->order_id,
                'spare_part_item_id' => $spStepper?->item_id,
                'spare_part_name' => $spStepper?->item_name ?? 'Panasonic Split Indoor Swing Louver Stepper Motor',
                'spare_part_quantity' => 1,
                'spare_part_paid_amount' => 445.00,
                'spare_part_remaining_balance' => 445.00,
                'booking_fee_waived' => true,
                'booking_fee_waived_reason' => 'Waived — Spare Part Down Payment Paid',
            ],
            'created_at' => $now->copy()->subDay(),
            'updated_at' => $now->copy()->subHours(12),
        ]);

        if ($b12ItemOrder) {
            $b12ItemOrder->update(['linked_booking_id' => $b12->booking_id]);
        }

        // Pending Checklist submitted by Arnel Castro (ready for Tools Man Pedro Reyes Stage-1 Partial Approval)
        $this->seedChecklist($b12, $techArnel, $team2?->team_id, $tplRepairKit, ToolChecklist::STATUS_PENDING, [
            ['item' => $wClampMeter, 'qty' => 1, 'status' => 'assigned'],
            ['item' => $wScrewdrv, 'qty' => 1, 'status' => 'assigned'],
            ['item' => $wElecTape, 'qty' => 1, 'status' => 'consumed'],
        ], null, null, $now->copy()->subHours(6));
        $this->seedScheduleRows($b12, [$techArnel->user_id, $techMark->user_id], $b12Date, 2);

        // =========================================================================
        // SCENARIO 13: Approved (Upcoming +3WD) — Linked to AC Unit Order #2 (Installation Scheduled, No Checklist Yet!)
        // =========================================================================
        $b13Date = $workDay(3, 9, 0);
        $carrierTiers = $acCarrierRes
            ? $warrantyService->resolveStoredTiers($acCarrierRes->warranty_tiers ?? null, (int) $acCarrierRes->warranty_period)
            : WarrantyTierService::PRESETS;

        $acOrder2 = AcUnitOrder::create([
            'ocular_booking_id' => $b04A->booking_id,
            'client_id' => $custRoberto->user_id,
            'recommendation_id' => $rec2Id,
            'ac_unit_id' => $acCarrierRes->ac_unit_id,
            'warranty_tiers_snapshot' => $carrierTiers,
            'quantity' => 1,
            'unit_price' => 43500.00,
            'total_unit_price' => 43500.00,
            'down_payment_amount' => 7000.00,
            'remaining_unit_balance' => 36500.00,
            'delivery_fee' => 500.00,
            'installation_fee' => 5000.00,
            'payment_method' => 'GCash',
            'fulfillment_type' => 'delivery_installation',
            'reference_number' => $this->nextGcashRef(),
            'sender_name' => $custRoberto->name,
            'sender_number' => $custRoberto->contact_number,
            'down_payment_status' => 'Approved',
            'down_payment_reviewed_by' => $adminAsst->user_id,
            'down_payment_reviewed_at' => $now->copy()->subDays(2),
            'delivery_address' => $custRoberto->address,
            'contact_number' => $custRoberto->contact_number,
            'order_status' => 'Installation Scheduled',
            'notes' => 'Living room Carrier 2.0HP unit from Ocular Recommendation #2 — ready for installation dispatch.',
            'created_at' => $now->copy()->subDays(3),
            'updated_at' => $now->copy()->subDay(),
        ]);
        $receiptService->issueForAcUnitOrder($acOrder2, 'down_payment', $adminAsst);

        $b13 = Booking::create([
            'client_id' => $custRoberto->user_id,
            'service_id' => 1,
            'assigned_tech_id' => $techRodel->user_id,
            'lead_technician_id' => $techRodel->user_id,
            'assistant_technician_id' => $techCris->user_id,
            'assigned_team_id' => $team3?->team_id,
            'assigned_by' => $manager->user_id,
            'assigned_at' => $now->copy()->subDay(),
            'scheduled_date' => $b13Date,
            'booking_status' => 'Approved',
            'service_payment_method' => 'Cash',
            'quotation_status' => 'Accepted',
            'service_order_status' => 'Service Order Generated',
            'policy_acknowledged' => true,
            'notes' => 'Scheduled Delivery & Installation for AC Unit Order #' . $acOrder2->order_id . ' (Carrier 2.0HP Aura Inverter).',
            'units_data' => [
                [
                    'unit_type' => 'Wall-Mounted Split Type',
                    'ac_type' => 'Split',
                    'motor_type' => 'Inverter',
                    'brand' => 'Carrier',
                    'model_number' => 'FP-53CSN018 Aura Inverter High Wall',
                    'capacity_type' => 'hp',
                    'capacity' => '2.0 HP',
                    'horsepower' => 2.0,
                    'quantity' => 1,
                ],
            ],
            'service_details' => [
                'seed_key' => 'seed_b13_approved_ac_order_install_no_checklist',
                'install_type' => 'New Installation',
                'unit_available' => 'Yes (Purchased from Cooling Tower)',
                'company_supplied_unit' => true,
                'ac_unit_order_id' => $acOrder2->order_id,
                'booking_fee_waived' => true,
                'location_type' => 'Residential',
                'floor_level' => '1st Floor / Ground',
                'primary_motor_type' => 'Inverter',
                'preferred_arrival_time' => '09:00 AM',
                'preferred_arrival_time_raw' => '09:00',
                'rate_type' => 'Regular Rate',
                'is_differential' => false,
            ],
            'created_at' => $now->copy()->subDays(2),
            'updated_at' => $now->copy()->subDay(),
        ]);

        $acOrder2->update(['installation_booking_id' => $b13->booking_id]);
        $this->seedScheduleRows($b13, [$techRodel->user_id, $techCris->user_id], $b13Date, 4);

        // =========================================================================
        // SCENARIO 14: In-Progress Ocular Inspection — Technician Submitted Room Measurements (Admin Assistant Review!)
        // =========================================================================
        $b14Date = $workDay(0, 10, 0);
        $b14 = Booking::create([
            'client_id' => $custColdChain->user_id,
            'service_id' => 4,
            'assigned_tech_id' => $techJomar->user_id,
            'lead_technician_id' => $techJomar->user_id,
            'assistant_technician_id' => null,
            'assigned_team_id' => null,
            'assigned_by' => $manager->user_id,
            'assigned_at' => $b14Date->copy()->subDays(2),
            'scheduled_date' => $b14Date,
            'booking_status' => 'In-Progress',
            'service_payment_method' => 'Free',
            'quotation_status' => 'Not Applicable',
            'service_order_status' => 'Pending Inspection',
            'policy_acknowledged' => true,
            'notes' => 'Free site ocular inspection for ColdChain warehouse office expansion & server monitoring room.',
            'units_data' => [],
            'service_details' => [
                'seed_key' => 'seed_b14_inprogress_ocular_tech_submitted',
                'is_ocular_inspection' => true,
                'property_type' => 'Commercial',
                'rooms_to_inspect' => 2,
                'site_notes' => '24/7 server monitoring room needs reliable inverter cooling.',
                'preferred_arrival_time' => '10:00 AM',
                'preferred_arrival_time_raw' => '10:00',
                'rate_type' => 'Regular Rate',
                'is_differential' => false,
                'inspection_status' => 'Technician Submitted',
                'job_started_by_tech' => true,
                'job_started_at' => $b14Date->copy()->toISOString(),
                'ocular_personnel' => [
                    [
                        'user_id' => $techJomar->user_id,
                        'name' => $techJomar->name,
                        'full_name' => $techJomar->name,
                        'role_id' => 5,
                        'role_name' => 'Technician',
                        'role' => 'Technician',
                        'short_role' => 'Tech',
                        'personnel_role' => 'technician',
                    ],
                    [
                        'user_id' => $adminAsst->user_id,
                        'name' => $adminAsst->name,
                        'full_name' => $adminAsst->name,
                        'role_id' => 3,
                        'role_name' => 'Admin Assistant',
                        'role' => 'Admin Assistant',
                        'short_role' => 'Admin Asst',
                        'personnel_role' => 'admin_assistant',
                    ],
                ],
                'technician_ocular_result' => [
                    'submitted_by_user_id' => $techJomar->user_id,
                    'submitted_by_name' => $techJomar->name,
                    'last_submitted_stage' => 'after',
                    'stages_submitted' => ['after'],
                    'technician_notes' => 'Measured both dispatch office and server room. Recommended floor standing for open dispatch office and dedicated inverter split for server room.',
                    'rooms_count' => 2,
                    'recommended_total_hp' => 5.0,
                    'submitted_at' => $now->copy()->subHours(1)->toISOString(),
                    'updated_at' => $now->copy()->subHours(1)->toISOString(),
                ],
            ],
            'created_at' => $b14Date->copy()->subDays(3),
            'updated_at' => $now->copy()->subHours(1),
        ]);

        // Ocular Checklist Approved (Extech IR Thermometer actively Borrowed)
        $this->seedChecklist($b14, $techJomar, null, $tplOcularKit, ToolChecklist::STATUS_APPROVED, [
            ['item' => $wIrThermo, 'qty' => 1, 'status' => 'assigned'],
            ['item' => $wTapeMeas, 'qty' => 1, 'status' => 'assigned'],
        ], $toolsMan, $manager, $b14Date);
        if ($wIrThermo) {
            DB::table('inventory_items')->where('item_id', $wIrThermo->item_id)->update([
                'quantity_on_hand' => 0,
                'status' => 'Borrowed',
                'last_updated' => $now,
            ]);
        }

        $ccRoom1Calc = OcularInspectionService::calculateCoolingCapacity([
            'unit_of_measurement' => 'Meters',
            'room_length' => 7.5,
            'room_width' => 5.0,
            'ceiling_height' => 3.2,
            'room_category' => 'Commercial Office',
            'sun_exposure_level' => 'Heavy/West',
            'maximum_occupancy' => 10,
            'window_size_glazing' => 'Large Glass Facade',
            'heat_generating_equipment' => 6,
        ]);
        $ccRoom1Id = DB::table('ocular_inspection_rooms')->insertGetId([
            'booking_id' => $b14->booking_id,
            'room_name' => 'Cold Dispatch Office',
            'unit_of_measurement' => 'Meters',
            'room_length' => 7.5,
            'room_width' => 5.0,
            'ceiling_height' => 3.2,
            'room_category' => 'Commercial Office',
            'sun_exposure_level' => 'Heavy/West',
            'maximum_occupancy' => 10,
            'window_size_glazing' => 'Large Glass Facade',
            'heat_generating_equipment' => 6,
            'estimated_btu' => $ccRoom1Calc['estimated_btu'],
            'estimated_hp' => $ccRoom1Calc['estimated_hp'],
            'created_by' => $techJomar->user_id,
            'created_at' => $now->copy()->subHours(1),
            'updated_at' => $now->copy()->subHours(1),
        ], 'room_id');

        $ccRoom2Calc = OcularInspectionService::calculateCoolingCapacity([
            'unit_of_measurement' => 'Meters',
            'room_length' => 4.0,
            'room_width' => 3.5,
            'ceiling_height' => 2.8,
            'room_category' => 'Server Room',
            'sun_exposure_level' => 'Shaded',
            'maximum_occupancy' => 2,
            'window_size_glazing' => 'Small',
            'heat_generating_equipment' => 1500,
        ]);
        DB::table('ocular_inspection_rooms')->insert([
            'booking_id' => $b14->booking_id,
            'room_name' => 'Server & Telemetry Monitoring Room',
            'unit_of_measurement' => 'Meters',
            'room_length' => 4.0,
            'room_width' => 3.5,
            'ceiling_height' => 2.8,
            'room_category' => 'Server Room',
            'sun_exposure_level' => 'Shaded',
            'maximum_occupancy' => 2,
            'window_size_glazing' => 'Small',
            'heat_generating_equipment' => 1500,
            'estimated_btu' => $ccRoom2Calc['estimated_btu'],
            'estimated_hp' => $ccRoom2Calc['estimated_hp'],
            'created_by' => $techJomar->user_id,
            'created_at' => $now->copy()->subHours(1),
            'updated_at' => $now->copy()->subHours(1),
        ]);

        // 1 Draft Recommendation ready for Admin Assistant to finish & submit to client
        DB::table('ocular_inspection_recommendations')->insert([
            'booking_id' => $b14->booking_id,
            'room_id' => $ccRoom1Id,
            'ac_unit_id' => $acMitsuAvail?->ac_unit_id,
            'recommended_capacity' => 3.0,
            'recommended_ac_type' => 'Floor Standing',
            'motor_type_recommendation' => 'Inverter',
            'brand_recommendation' => 'Mitsubishi Heavy Ind.',
            'price_range_label' => '₱74,900',
            'model' => 'FDF71ZVD Inverter Floor Standing Package Unit',
            'inventory_status' => 'On-Hand',
            'unit_price' => 74900.00,
            'notes' => 'Draft recommendation — add server room split unit before submitting to client.',
            'status' => 'Draft',
            'created_by' => $adminAsst->user_id,
            'created_at' => $now->copy()->subMinutes(20),
            'updated_at' => $now->copy()->subMinutes(20),
        ]);
        $this->seedScheduleRows($b14, [$techJomar->user_id], $b14Date, 2);

        // =========================================================================
        // SCENARIO 15A, 15B, 15C: Pending Bookings (Regular Cleaning, Free Ocular, Differential Install + Reschedule History)
        // =========================================================================
        $b15ADate = $workDay(3, 10, 30);
        $b15A = Booking::create([
            'client_id' => $custDennis->user_id,
            'service_id' => 3,
            'scheduled_date' => $b15ADate,
            'alternative_schedule' => $workDay(4, 10, 30)->format('Y-m-d H:i'),
            'booking_status' => 'Pending',
            'service_payment_method' => 'Cash',
            'quotation_status' => 'Pending Assessment',
            'service_order_status' => 'Pending Quotation',
            'policy_acknowledged' => true,
            'notes' => 'First-time deep cleaning request for 1.5HP window unit in Pasonanca.',
            'units_data' => [
                [
                    'unit_type' => 'Window Type',
                    'ac_type' => 'Window Type',
                    'motor_type' => 'Inverter',
                    'brand' => 'Kolin',
                    'model_number' => 'KAG-150WCINV',
                    'capacity_type' => 'hp',
                    'capacity' => '1.5 HP',
                    'quantity' => 1,
                ],
            ],
            'service_details' => [
                'seed_key' => 'seed_b15a_pending_cleaning',
                'service_type' => 'Deep Disassembly Cleaning',
                'last_cleaned' => 'Over a year',
                'primary_motor_type' => 'Inverter',
                'preferred_arrival_time' => '10:30 AM',
                'preferred_arrival_time_raw' => '10:30',
                'rate_type' => 'Regular Rate',
                'is_differential' => false,
            ],
            'created_at' => $now->copy()->subHours(5),
            'updated_at' => $now->copy()->subHours(5),
        ]);
        $this->createReservationPayment($b15A, $custDennis, 50.00, 'Paid', $now->copy()->subHours(5));

        $b15BDate = $workDay(4, 14, 0);
        Booking::create([
            'client_id' => $custFarhana->user_id,
            'service_id' => 4,
            'scheduled_date' => $b15BDate,
            'booking_status' => 'Pending',
            'service_payment_method' => 'Free',
            'quotation_status' => 'Not Applicable',
            'service_order_status' => 'Pending Inspection',
            'policy_acknowledged' => true,
            'notes' => 'Planning to buy 2 split-type units for new Baliwasan apartment — requesting free thermal load inspection.',
            'units_data' => [],
            'service_details' => [
                'seed_key' => 'seed_b15b_pending_ocular',
                'is_ocular_inspection' => true,
                'inspection_status' => 'Pending Inspection',
                'property_type' => 'Residential',
                'rooms_to_inspect' => 2,
                'site_notes' => '2nd floor apartment along R.T. Lim Blvd.',
                'preferred_arrival_time' => '02:00 PM',
                'preferred_arrival_time_raw' => '14:00',
                'rate_type' => 'Regular Rate',
                'is_differential' => false,
            ],
            'created_at' => $now->copy()->subHours(3),
            'updated_at' => $now->copy()->subHours(3),
        ]);

        $b15CDate = $workDay(4, 18, 0);
        $b15C = Booking::create([
            'client_id' => $custMaricel->user_id,
            'service_id' => 1,
            'scheduled_date' => $b15CDate,
            'booking_status' => 'Pending',
            'service_payment_method' => 'GCash',
            'quotation_status' => 'Pending Assessment',
            'service_order_status' => 'Pending Quotation',
            'policy_acknowledged' => true,
            'notes' => 'Evening differential-rate installation request for newly bought Daikin 1.5HP split unit (customer has unit on-hand).',
            'units_data' => [
                [
                    'unit_type' => 'Wall-Mounted Split Type',
                    'ac_type' => 'Wall-Mounted Split Type',
                    'motor_type' => 'Inverter',
                    'brand' => 'Daikin',
                    'model_number' => 'FTKQ35TVM',
                    'capacity_type' => 'hp',
                    'capacity' => '1.5 HP',
                    'quantity' => 1,
                ],
            ],
            'service_details' => [
                'seed_key' => 'seed_b15c_pending_differential_install',
                'install_type' => 'New Installation',
                'unit_available' => 'Yes',
                'company_supplied_unit' => false,
                'location_type' => 'Residential',
                'floor_level' => '2nd Floor',
                'electrical_available' => 'Yes',
                'piping_available' => 'No',
                'drain_line_available' => 'Yes',
                'primary_motor_type' => 'Inverter',
                'preferred_arrival_time' => '06:00 PM',
                'preferred_arrival_time_raw' => '18:00',
                'rate_type' => 'Differential Rate',
                'is_differential' => true,
            ],
            'created_at' => $now->copy()->subDays(2),
            'updated_at' => $now->copy()->subHours(4),
        ]);
        $this->createReservationPayment($b15C, $custMaricel, 50.00, 'Paid', $now->copy()->subDays(2));

        // Free customer reschedule history on B15C
        DB::table('reschedule_bookings')->insert([
            'booking_id' => $b15C->booking_id,
            'client_id' => $custMaricel->user_id,
            'schedule_id' => null,
            'previous_scheduled_date' => $workDay(3, 18, 0),
            'new_scheduled_date' => $b15CDate,
            'reschedule_reason' => 'Unit delivery from appliance store moved by one day.',
            'reschedule_fee' => 0.00,
            'payment_id' => null,
            'status' => 'Approved',
            'created_at' => $now->copy()->subHours(4),
            'updated_at' => $now->copy()->subHours(4),
        ]);

        // =========================================================================
        // SCENARIO 16: Reschedule Notice (Manager Issued Free Half-Day Reschedule Notice)
        // =========================================================================
        $b16Date = $workDay(5, 9, 0);
        $b16 = Booking::create([
            'client_id' => $custClarissa->user_id,
            'service_id' => 3,
            'scheduled_date' => $b16Date,
            'booking_status' => 'Reschedule Notice',
            'service_payment_method' => 'Cash',
            'quotation_status' => 'Pending Assessment',
            'service_order_status' => 'Pending Quotation',
            'policy_acknowledged' => true,
            'notes' => "[Manager]: Issued Reschedule Notice (Free reschedule; Morning / Noon blocked on {$b16Date->toDateString()}).",
            'units_data' => [
                [
                    'unit_type' => 'Wall-Mounted Split Type',
                    'ac_type' => 'Wall-Mounted Split Type',
                    'motor_type' => 'Inverter',
                    'brand' => 'Samsung',
                    'model_number' => 'AR18TYHYE',
                    'capacity_type' => 'hp',
                    'capacity' => '2.0 HP',
                    'quantity' => 1,
                ],
            ],
            'service_details' => [
                'seed_key' => 'seed_b16_reschedule_notice',
                'service_type' => 'Chemical Coil Washdown',
                'last_cleaned' => '6–12 months ago',
                'primary_motor_type' => 'Inverter',
                'preferred_arrival_time' => '09:00 AM',
                'preferred_arrival_time_raw' => '09:00',
                'rate_type' => 'Regular Rate',
                'is_differential' => false,
                'reschedule_notice_by_manager' => true,
                'reschedule_notice_at' => $now->copy()->subHours(2)->toISOString(),
                'reschedule_notice_original_date' => $b16Date->toDateString(),
                'reschedule_notice_blocked_period' => 'morning_noon',
                'reschedule_notice_message' => "Your preferred Morning / Noon schedule on {$b16Date->format('M d, Y')} is unavailable due to a commercial dispatch. Please choose an afternoon slot or another vacant date at no extra cost.",
            ],
            'created_at' => $now->copy()->subDay(),
            'updated_at' => $now->copy()->subHours(2),
        ]);
        $this->createReservationPayment($b16, $custClarissa, 50.00, 'Paid', $now->copy()->subDay());

        // =========================================================================
        // SCENARIO 18: Payment Incomplete (Live 10-Minute Settlement Window)
        // =========================================================================
        $b18Date = $workDay(5, 14, 0);
        $b18DueAt = $now->copy()->addMinutes(10);
        $b18 = Booking::create([
            'client_id' => $custFarhana->user_id,
            'service_id' => 2,
            'scheduled_date' => $b18Date,
            'booking_status' => 'Payment Incomplete',
            'service_payment_method' => 'GCash',
            'quotation_status' => 'Pending Assessment',
            'service_order_status' => 'Pending Quotation',
            'policy_acknowledged' => true,
            'notes' => '[Manager]: Marked as Payment Incomplete. Customer given 10 minutes until ' . $b18DueAt->format('h:i:s A') . ' to complete reservation fee.',
            'units_data' => [
                [
                    'unit_type' => 'Wall-Mounted Split Type',
                    'ac_type' => 'Wall-Mounted Split Type',
                    'motor_type' => 'Inverter',
                    'brand' => 'Panasonic',
                    'capacity_type' => 'hp',
                    'capacity' => '1.0 HP',
                    'quantity' => 1,
                    'issue' => 'Foul Odor',
                ],
            ],
            'service_details' => [
                'seed_key' => 'seed_b18_payment_incomplete_live',
                'problems' => ['Foul Odor', 'Weak Cooling'],
                'description' => 'Musty odor when AC starts up in the evening.',
                'primary_motor_type' => 'Inverter',
                'preferred_arrival_time' => '02:00 PM',
                'preferred_arrival_time_raw' => '14:00',
                'rate_type' => 'Regular Rate',
                'is_differential' => false,
                'payment_incomplete_notified_at' => $now->copy()->toISOString(),
                'payment_due_at' => $b18DueAt->toISOString(),
                'payment_incomplete_note' => 'Only ₱30.00 was received for the ₱50.00 reservation fee. Please settle the remaining ₱20.00 within 10 minutes.',
            ],
            'created_at' => $now->copy()->subMinutes(15),
            'updated_at' => $now->copy(),
        ]);
        $this->createReservationPayment($b18, $custFarhana, 30.00, 'Incomplete', $now->copy()->subMinutes(15), 'Partial GCash payment received — awaiting balance completion within 10 minutes.');

        // =========================================================================
        // SCENARIO 17A, 17B, 17C: Cancelled Bookings (3 Distinct Real-World Causes!)
        // =========================================================================

        // 17A: Auto-Cancelled due to Expired Payment Incomplete (Payment Returned)
        $b17ADate = $workDay(-5, 10, 0);
        $b17A = Booking::create([
            'client_id' => $custDennis->user_id,
            'service_id' => 2,
            'scheduled_date' => $b17ADate,
            'booking_status' => 'Cancelled',
            'cancellation_reason' => 'Automatically cancelled: Incomplete payment was not completed within the 10-minute window. Payment returned.',
            'service_payment_method' => 'Cash',
            'quotation_status' => 'Pending Assessment',
            'service_order_status' => 'Pending Quotation',
            'policy_acknowledged' => true,
            'notes' => '[Manager]: Marked as Payment Incomplete (only ₱25 received instead of ₱50). Auto-cancelled after 10-minute timeout.',
            'units_data' => [
                [
                    'unit_type' => 'Window Type',
                    'ac_type' => 'Window Type',
                    'motor_type' => 'Non-Inverter',
                    'brand' => 'Kolin',
                    'capacity_type' => 'hp',
                    'capacity' => '1.0 HP',
                    'quantity' => 1,
                    'issue' => 'Weak Cooling',
                ],
            ],
            'service_details' => [
                'seed_key' => 'seed_b17a_cancelled_payment_timeout',
                'problems' => ['Weak Cooling'],
                'description' => 'Air feels lukewarm during afternoon.',
                'primary_motor_type' => 'Non-Inverter',
                'preferred_arrival_time' => '10:00 AM',
                'preferred_arrival_time_raw' => '10:00',
                'rate_type' => 'Regular Rate',
                'is_differential' => false,
                'payment_incomplete_notified_at' => $b17ADate->copy()->subDays(2)->toISOString(),
                'payment_expired_at' => $b17ADate->copy()->subDays(2)->addMinutes(10)->toISOString(),
                'payment_returned' => true,
            ],
            'created_at' => $b17ADate->copy()->subDays(2),
            'updated_at' => $b17ADate->copy()->subDays(2)->addMinutes(10),
        ]);
        $this->createReservationPayment($b17A, $custDennis, 25.00, 'Returned', $b17ADate->copy()->subDays(2), 'Payment returned after 10-minute payment completion timeout.');

        // 17B: Cancelled via Validated Failed Booking (Customer Refused to Sign Quotation -> Fee Forfeited + AR Receipt!)
        $b17BDate = $workDay(-6, 14, 0);
        $b17B = Booking::create([
            'client_id' => $custAngela->user_id,
            'service_id' => 2,
            'assigned_tech_id' => $techArnel->user_id,
            'lead_technician_id' => $techArnel->user_id,
            'assistant_technician_id' => $techMark->user_id,
            'assigned_team_id' => $team2?->team_id,
            'assigned_by' => $manager->user_id,
            'assigned_at' => $b17BDate->copy()->subDays(2),
            'scheduled_date' => $b17BDate,
            'booking_status' => 'Approved',
            'service_payment_method' => 'Cash',
            'quotation_status' => 'Customer Refused to Sign',
            'service_order_status' => 'Service Order Generated',
            'policy_acknowledged' => true,
            'cancellation_reason' => 'Customer refused to sign quotation — Decided to replace the 8-year-old unit instead of investing in a new inverter PCB board.',
            'notes' => '[Manager Confirmed Failed Booking]: Valid — Booking cancelled. Reservation booking fee forfeited and recorded in Sales & Records.',
            'units_data' => [
                [
                    'unit_type' => 'Wall-Mounted Split Type',
                    'ac_type' => 'Wall-Mounted Split Type',
                    'motor_type' => 'Inverter',
                    'brand' => 'Carrier',
                    'capacity_type' => 'hp',
                    'capacity' => '1.5 HP',
                    'quantity' => 1,
                    'issue' => 'Unit Not Turning On',
                ],
            ],
            'service_details' => [
                'seed_key' => 'seed_b17b_cancelled_failed_booking_valid',
                'problems' => ['Unit Not Turning On'],
                'description' => 'No power indicator after voltage fluctuation.',
                'primary_motor_type' => 'Inverter',
                'preferred_arrival_time' => '02:00 PM',
                'preferred_arrival_time_raw' => '14:00',
                'rate_type' => 'Regular Rate',
                'is_differential' => false,
                'job_started_by_tech' => true,
                'job_started_at' => $b17BDate->copy()->toISOString(),
                'booking_fee_forfeited' => true,
                'booking_fee_non_refundable' => true,
                'failed_booking_cancelled_at' => $b17BDate->copy()->addHours(2)->toISOString(),
                'failed_booking' => [
                    'status' => 'Valid',
                    'decision' => 'valid',
                    'reason' => 'Decided to replace the 8-year-old unit instead of investing in a new inverter PCB board.',
                    'submitted_by_user_id' => $techArnel->user_id,
                    'submitted_by_name' => $techArnel->name,
                    'submitted_at' => $b17BDate->copy()->addHour()->toISOString(),
                    'reviewed_by_user_id' => $manager->user_id,
                    'reviewed_by_name' => $manager->name,
                    'reviewed_at' => $b17BDate->copy()->addHours(2)->toISOString(),
                    'review_notes' => 'Verified with customer via phone call. Reservation fee forfeited per policy.',
                    'invalid_reason' => null,
                ],
            ],
            'created_at' => $b17BDate->copy()->subDays(3),
            'updated_at' => $b17BDate->copy()->addHours(2),
        ]);
        $b17BPay = $this->createReservationPayment($b17B, $custAngela, 50.00, 'Paid', $b17BDate->copy()->subDays(3), 'Booking cancelled after quotation refusal — reservation fee forfeited and recorded in Sales & Records.');
        $receiptService->issueForBookingPayment($b17B, $b17BPay, $manager);
        $b17B->update(['booking_status' => 'Cancelled']);
        $this->seedChecklist($b17B, $techArnel, $team2?->team_id, $tplRepairKit, ToolChecklist::STATUS_COMPLETED, [
            ['item' => $wClampMeter, 'qty' => 1, 'status' => 'returned'],
            ['item' => $wElecTape, 'qty' => 1, 'status' => 'returned', 'qty_returned' => 1],
        ], $toolsMan, $manager, $b17BDate);
        $this->seedServiceReport($b17B, $techArnel, 'Repair / Check-up', 'Burnt outdoor IPM PCB board due to power surge.', 'Performed on-site diagnosis and presented PCB replacement quotation.', null, 'Booking cancelled due to failed quotation signature.', 'Carrier', 'Wall-Mounted Split Type', 'CR-OLD-881', $b17BDate, $b17BDate->copy()->addHour(), 'Incomplete');

        // 17C: Cancelled by Customer (>24 hours notice -> Payment Returned)
        $b17CDate = $workDay(-17, 9, 30);
        $b17C = Booking::create([
            'client_id' => $custEduardo->user_id,
            'service_id' => 3,
            'scheduled_date' => $b17CDate,
            'booking_status' => 'Cancelled',
            'cancellation_reason' => 'Customer cancelled more than 24 hours prior due to out-of-town travel.',
            'service_payment_method' => 'Cash',
            'quotation_status' => 'Pending Assessment',
            'service_order_status' => 'Pending Quotation',
            'policy_acknowledged' => true,
            'notes' => 'Cancelled voluntarily by customer with >24h notice; reservation fee refunded.',
            'units_data' => [
                [
                    'unit_type' => 'Wall-Mounted Split Type',
                    'ac_type' => 'Wall-Mounted Split Type',
                    'motor_type' => 'Inverter',
                    'brand' => 'Samsung',
                    'capacity_type' => 'hp',
                    'capacity' => '2.5 HP',
                    'quantity' => 1,
                ],
            ],
            'service_details' => [
                'seed_key' => 'seed_b17c_cancelled_voluntary',
                'service_type' => 'Standard Basic Filter Cleaning',
                'last_cleaned' => '3–6 months ago',
                'primary_motor_type' => 'Inverter',
                'preferred_arrival_time' => '09:30 AM',
                'preferred_arrival_time_raw' => '09:30',
                'rate_type' => 'Regular Rate',
                'is_differential' => false,
                'payment_returned' => true,
            ],
            'created_at' => $b17CDate->copy()->subDays(4),
            'updated_at' => $b17CDate->copy()->subDays(2),
        ]);
        $this->createReservationPayment($b17C, $custEduardo, 50.00, 'Returned', $b17CDate->copy()->subDays(4), 'Refunded due to timely (>24h) customer cancellation.');

        // =========================================================================
        // ADDITIONAL STANDALONE AC UNIT ORDERS (3 more stages for full coverage!)
        // =========================================================================
        // Order #3: Pending Down Payment Review (Farhana Hassan — Panasonic 1.0HP Split)
        if ($acPanaRes) {
            $panaTiers = $warrantyService->resolveStoredTiers($acPanaRes->warranty_tiers ?? null, (int) $acPanaRes->warranty_period);
            AcUnitOrder::create([
                'ocular_booking_id' => null,
                'client_id' => $custFarhana->user_id,
                'ac_unit_id' => $acPanaRes->ac_unit_id,
                'warranty_tiers_snapshot' => $panaTiers,
                'quantity' => 1,
                'unit_price' => 27500.00,
                'total_unit_price' => 27500.00,
                'down_payment_amount' => 7000.00,
                'remaining_unit_balance' => 20500.00,
                'delivery_fee' => 0.00,
                'installation_fee' => 0.00,
                'payment_method' => 'GCash',
                'fulfillment_type' => null,
                'reference_number' => $this->nextGcashRef(),
                'sender_name' => $custFarhana->name,
                'sender_number' => $custFarhana->contact_number,
                'down_payment_status' => 'Pending Review',
                'delivery_address' => $custFarhana->address,
                'contact_number' => $custFarhana->contact_number,
                'order_status' => 'Pending Down Payment Review',
                'notes' => 'Customer submitted ₱7,000 GCash down payment — awaiting Admin Assistant verification.',
                'created_at' => $now->copy()->subHours(3),
                'updated_at' => $now->copy()->subHours(3),
            ]);
        }

        // Order #4: Pending Fulfillment Selection (Zamboanga Grand Bay Hotel — Order-Base York 5.0HP)
        if ($acYorkOB) {
            $yorkTiers = $warrantyService->resolveStoredTiers($acYorkOB->warranty_tiers ?? null, (int) $acYorkOB->warranty_period);
            $acOrder4 = AcUnitOrder::create([
                'ocular_booking_id' => null,
                'client_id' => $custHotel->user_id,
                'ac_unit_id' => $acYorkOB->ac_unit_id,
                'warranty_tiers_snapshot' => $yorkTiers,
                'quantity' => 1,
                'unit_price' => 108000.00,
                'total_unit_price' => 108000.00,
                'down_payment_amount' => 7000.00,
                'remaining_unit_balance' => 101000.00,
                'delivery_fee' => 0.00,
                'installation_fee' => 0.00,
                'payment_method' => 'GCash',
                'fulfillment_type' => null,
                'reference_number' => $this->nextGcashRef(),
                'sender_name' => $custHotel->name,
                'sender_number' => $custHotel->contact_number,
                'down_payment_status' => 'Approved',
                'down_payment_reviewed_by' => $adminAsst->user_id,
                'down_payment_reviewed_at' => $now->copy()->subDay(),
                'delivery_address' => $custHotel->address,
                'contact_number' => $custHotel->contact_number,
                'order_status' => 'Pending Fulfillment Selection',
                'notes' => 'Order-Base unit (Estimated Arrival: ' . ($acYorkOB->expected_arrival ?? $today->copy()->addDays(14)->toDateString()) . ') | Down payment approved; awaiting customer fulfillment choice.',
                'created_at' => $now->copy()->subDays(2),
                'updated_at' => $now->copy()->subDay(),
            ]);
            $receiptService->issueForAcUnitOrder($acOrder4, 'down_payment', $adminAsst);
        }

        // Order #5: Down Payment Rejected (Dennis Villanueva — Kolin 1.5HP Window)
        if ($acKolinAvail) {
            $kolinTiers = $warrantyService->resolveStoredTiers($acKolinAvail->warranty_tiers ?? null, (int) $acKolinAvail->warranty_period);
            AcUnitOrder::create([
                'ocular_booking_id' => null,
                'client_id' => $custDennis->user_id,
                'ac_unit_id' => $acKolinAvail->ac_unit_id,
                'warranty_tiers_snapshot' => $kolinTiers,
                'quantity' => 1,
                'unit_price' => 23900.00,
                'total_unit_price' => 23900.00,
                'down_payment_amount' => 7000.00,
                'remaining_unit_balance' => 16900.00,
                'delivery_fee' => 0.00,
                'installation_fee' => 0.00,
                'payment_method' => 'GCash',
                'fulfillment_type' => null,
                'reference_number' => '9042611888999',
                'sender_name' => $custDennis->name,
                'sender_number' => $custDennis->contact_number,
                'down_payment_status' => 'Rejected',
                'down_payment_reviewed_by' => $adminAsst->user_id,
                'down_payment_reviewed_at' => $now->copy()->subHours(6),
                'down_payment_review_notes' => 'Reference number could not be found in company GCash ledger. Please re-submit a clear screenshot.',
                'delivery_address' => $custDennis->address,
                'contact_number' => $custDennis->contact_number,
                'order_status' => 'Down Payment Rejected',
                'notes' => 'Customer may resubmit down payment proof.',
                'created_at' => $now->copy()->subDay(),
                'updated_at' => $now->copy()->subHours(6),
            ]);
        }

        // =========================================================================
        // ADDITIONAL ITEM ORDERS (Completed Pickup w/ Void Requested Receipt, Pending Review, Awaiting Fulfillment, Ready for Pickup, Cancelled)
        // =========================================================================

        // Item Order #3: Completed Pickup Material (Eduardo Mendoza) -> Issued Sales Invoice + Void Requested by Admin Assistant!
        if ($saleArmaflex) {
            $io3 = ItemOrder::create([
                'client_id' => $custEduardo->user_id,
                'item_id' => $saleArmaflex->item_id,
                'item_category' => 'material',
                'quantity' => 4,
                'is_order_base' => false,
                'stock_deducted' => true,
                'unit_price' => 130.00,
                'total_amount' => 520.00,
                'down_payment_amount' => 0.00,
                'amount_paid' => 520.00,
                'remaining_balance' => 0.00,
                'payment_method' => 'Cash',
                'payment_review_status' => 'Sufficient',
                'fulfillment_type' => 'pickup',
                'order_status' => 'Completed',
                'confirmed_by' => $adminAsst->user_id,
                'confirmed_by_name' => $adminAsst->name,
                'transaction_date' => $now->copy()->subDays(2),
                'notes' => 'Walk-in counter pickup for 4x Armaflex insulation tubes.',
                'created_at' => $now->copy()->subDays(3),
                'updated_at' => $now->copy()->subDays(2),
            ]);
            $io3Inv = $receiptService->issueForItemOrder($io3, 'final_pickup', $adminAsst);
            if ($io3Inv) {
                $io3->update(['receipt_reference_number' => $io3Inv->receipt_number]);
                // Request void so Manager / Super Admin have a real pending Void Request in Receipts module!
                $receiptService->requestVoid($io3Inv, $adminAsst, 'Customer requested re-issuance under corporate receipt details.');
            }
            if (Schema::hasTable('inventory_sales')) {
                DB::table('inventory_sales')->insert([
                    'item_order_id' => $io3->order_id,
                    'sale_type' => 'tools_materials',
                    'item_id' => $saleArmaflex->item_id,
                    'item_name' => $saleArmaflex->item_name,
                    'sub_category' => $saleArmaflex->sub_category,
                    'item_type' => 'Material',
                    'quantity' => 4,
                    'unit' => 'pc',
                    'cost_price' => 75.00,
                    'unit_price' => 130.00,
                    'total_amount' => 520.00,
                    'profit' => 220.00,
                    'payment_method' => 'Cash',
                    'payment_status' => 'Paid',
                    'client_id' => $custEduardo->user_id,
                    'customer_name' => $custEduardo->name,
                    'customer_contact' => $custEduardo->contact_number,
                    'customer_address' => $custEduardo->address,
                    'sold_by' => $adminAsst->user_id,
                    'sold_by_name' => $adminAsst->name,
                    'receipt_reference_number' => $io3Inv?->receipt_number,
                    'notes' => 'Walk-in material pickup release.',
                    'sold_at' => $now->copy()->subDays(2),
                    'created_at' => $now->copy()->subDays(2),
                    'updated_at' => $now->copy()->subDays(2),
                ]);
            }
        }

        // Item Order #4: Pending Payment Review (Maricel Santos — For-Sale Power Tool)
        if ($saleClamp) {
            ItemOrder::create([
                'client_id' => $custMaricel->user_id,
                'item_id' => $saleClamp->item_id,
                'item_category' => 'tool',
                'quantity' => 1,
                'is_order_base' => false,
                'stock_deducted' => false,
                'unit_price' => 2150.00,
                'total_amount' => 2150.00,
                'down_payment_amount' => 1075.00,
                'amount_paid' => 1075.00,
                'remaining_balance' => 1075.00,
                'payment_method' => 'GCash',
                'reference_number' => $this->nextGcashRef(),
                'sender_name' => $custMaricel->name,
                'sender_number' => $custMaricel->contact_number,
                'payment_review_status' => 'Pending Review',
                'fulfillment_type' => 'pickup',
                'order_status' => 'Pending Payment Review',
                'notes' => '50% GCash down payment submitted for serialized clamp multimeter — awaiting Admin Assistant review.',
                'created_at' => $now->copy()->subHours(2),
                'updated_at' => $now->copy()->subHours(2),
            ]);
        }

        // Item Order #5: Awaiting Fulfillment Choice (Farhana Hassan — Order-Base Spare Part)
        if ($spOrderBase) {
            $io5 = ItemOrder::create([
                'client_id' => $custFarhana->user_id,
                'item_id' => $spOrderBase->item_id,
                'item_category' => 'spare_part',
                'quantity' => 1,
                'is_order_base' => true,
                'stock_deducted' => false,
                'unit_price' => 9200.00,
                'total_amount' => 9200.00,
                'down_payment_amount' => 4600.00,
                'amount_paid' => 4600.00,
                'remaining_balance' => 4600.00,
                'payment_method' => 'GCash',
                'reference_number' => $this->nextGcashRef(),
                'sender_name' => $custFarhana->name,
                'sender_number' => $custFarhana->contact_number,
                'payment_review_status' => 'Sufficient',
                'fulfillment_type' => null,
                'order_status' => 'Awaiting Fulfillment Choice',
                'notes' => 'Order-Base Daikin Main Outdoor PCB — down payment confirmed. Customer can choose Store Pickup or Deliver & Replace.',
                'created_at' => $now->copy()->subDays(2),
                'updated_at' => $now->copy()->subDay(),
            ]);
            $receiptService->issueForItemOrder($io5, 'down_payment', $adminAsst);
        }

        // Item Order #6: Ready for Pickup (Jericho Enriquez — For-Sale Hand Tool)
        if ($saleCutter) {
            $io6 = ItemOrder::create([
                'client_id' => $custJericho->user_id,
                'item_id' => $saleCutter->item_id,
                'item_category' => 'tool',
                'quantity' => 2,
                'is_order_base' => false,
                'stock_deducted' => false,
                'unit_price' => 520.00,
                'total_amount' => 1040.00,
                'down_payment_amount' => 520.00,
                'amount_paid' => 520.00,
                'remaining_balance' => 520.00,
                'payment_method' => 'GCash',
                'reference_number' => $this->nextGcashRef(),
                'sender_name' => $custJericho->name,
                'sender_number' => $custJericho->contact_number,
                'payment_review_status' => 'Sufficient',
                'fulfillment_type' => 'pickup',
                'order_status' => 'Ready for Pickup',
                'notes' => 'Down payment confirmed — packed and waiting at store counter for customer pickup.',
                'created_at' => $now->copy()->subDay(),
                'updated_at' => $now->copy()->subHours(5),
            ]);
            $receiptService->issueForItemOrder($io6, 'down_payment', $adminAsst);
        }

        // Item Order #7: Cancelled (Dennis Villanueva — Payment Incomplete Timeout)
        if ($saleTablets) {
            ItemOrder::create([
                'client_id' => $custDennis->user_id,
                'item_id' => $saleTablets->item_id,
                'item_category' => 'material',
                'quantity' => 6,
                'is_order_base' => false,
                'stock_deducted' => false,
                'unit_price' => 320.00,
                'total_amount' => 1920.00,
                'down_payment_amount' => 960.00,
                'amount_paid' => 500.00,
                'remaining_balance' => 1420.00,
                'payment_method' => 'GCash',
                'reference_number' => '9042611777001',
                'sender_name' => $custDennis->name,
                'sender_number' => $custDennis->contact_number,
                'payment_review_status' => 'Payment Incomplete',
                'payment_incomplete_reason' => 'Only ₱500.00 received out of ₱960.00 required 50% down payment.',
                'payment_incomplete_at' => $now->copy()->subDays(4),
                'payment_deadline_at' => $now->copy()->subDays(4)->addMinutes(10),
                'fulfillment_type' => 'pickup',
                'order_status' => 'Cancelled',
                'cancellation_reason' => 'Automatically cancelled: Incomplete GCash payment was not settled within the 10-minute window.',
                'created_at' => $now->copy()->subDays(4),
                'updated_at' => $now->copy()->subDays(4)->addMinutes(10),
            ]);
        }

        // =========================================================================
        // CUSTOMER COMPLAINTS (Pending, Resolved, Dismissed — all linked to real bookings!)
        // =========================================================================
        $hasComplaintExtraCols = Schema::hasColumn('customer_complaints', 'management_response');

        $complaints = [
            [
                'customer_id' => $custAngela->user_id,
                'booking_id' => $b05->booking_id,
                'complaint_details' => 'Technicians arrived 20 minutes past the 1:30 PM slot due to heavy rain along Putik highway. Appreciate an SMS heads-up next time.',
                'complaint_date' => $b05Date->copy()->addHours(4),
                'status' => 'Resolved',
                'management_response' => 'We apologize for the weather delay along Putik highway. We have reminded our dispatch team to send proactive ETA updates whenever rain slows transit.',
                'resolved_by' => $manager->user_id,
                'resolved_at' => $b05Date->copy()->addDay(),
            ],
            [
                'customer_id' => $custJericho->user_id,
                'booking_id' => $b03->booking_id,
                'complaint_details' => 'Outdoor condenser casing has a slight rattle at high fan speed a few days after capacitor replacement. Requesting a quick check.',
                'complaint_date' => $now->copy()->subHours(8),
                'status' => 'Pending',
                'management_response' => null,
                'resolved_by' => null,
                'resolved_at' => null,
            ],
            [
                'customer_id' => $custEduardo->user_id,
                'booking_id' => $b17C->booking_id,
                'complaint_details' => 'Thought my ₱50 reservation fee had not been returned yet after I cancelled.',
                'complaint_date' => $b17CDate->copy()->subDay(),
                'status' => 'Dismissed',
                'management_response' => 'GCash refund receipt was verified and confirmed received by the customer.',
                'resolved_by' => $adminAsst->user_id,
                'resolved_at' => $b17CDate,
            ],
        ];

        foreach ($complaints as $comp) {
            $row = [
                'customer_id' => $comp['customer_id'],
                'booking_id' => $comp['booking_id'],
                'complaint_details' => $comp['complaint_details'],
                'complaint_date' => $comp['complaint_date'],
                'status' => $comp['status'],
                'created_at' => $comp['complaint_date'],
                'updated_at' => $comp['resolved_at'] ?? $comp['complaint_date'],
            ];
            if ($hasComplaintExtraCols) {
                $row['management_response'] = $comp['management_response'];
                $row['resolved_by'] = $comp['resolved_by'];
                $row['resolved_at'] = $comp['resolved_at'];
            }
            DB::table('customer_complaints')->insert($row);
        }

        // =========================================================================
        // ANNOUNCEMENTS (Covering audience_type: all, roles, users)
        // =========================================================================
        $hasAudienceCols = Schema::hasColumn('announcements', 'audience_type');
        $announcements = [
            [
                'id' => 1,
                'created_by' => $superAdmin->user_id,
                'title' => 'Summer Peak Season Readiness & Safety Protocols',
                'message' => 'All Zamboanga City field technicians are reminded to inspect vacuum pumps, manifold gauges, and insulated safety gloves before dispatch. Stay hydrated during rooftop condenser and cooling tower servicing.',
                'target_role_id' => 5,
                'audience_type' => 'roles',
                'target_role_ids' => [5, 7],
                'target_user_ids' => null,
                'created_at' => $now->copy()->subDays(14),
            ],
            [
                'id' => 2,
                'created_by' => $manager->user_id,
                'title' => 'Quarterly Preventive Maintenance Advisory for Zamboanga City Clients',
                'message' => 'Keep your air-conditioning units running at peak efficiency! Book your 3-month preventive maintenance check through the portal—remember Sunday is our team rest day, and regular slots run 8:00 AM to 4:00 PM Monday through Saturday.',
                'target_role_id' => null,
                'audience_type' => 'all',
                'target_role_ids' => null,
                'target_user_ids' => null,
                'created_at' => $now->copy()->subDays(7),
            ],
            [
                'id' => 3,
                'created_by' => $superAdmin->user_id,
                'title' => 'Two-Stage Checklist Approval & Return Reminder',
                'message' => 'Tools Man Pedro Reyes handles Stage 1 partial approval and tool return verification, while Manager / Admin Assistant finalize Stage 2 approval (after Quotation issuance) and final checklist completion.',
                'target_role_id' => null,
                'audience_type' => 'roles',
                'target_role_ids' => [2, 3, 4],
                'target_user_ids' => null,
                'created_at' => $now->copy()->subDays(3),
            ],
            [
                'id' => 4,
                'created_by' => $manager->user_id,
                'title' => 'TESDA NC II Renewal Reminder for Upcoming Expiries',
                'message' => 'Please prepare your TESDA NC II renewal documents at least 30 days ahead of expiry and coordinate with Operations for your scheduled assessment day.',
                'target_role_id' => null,
                'audience_type' => 'users',
                'target_role_ids' => null,
                'target_user_ids' => [$techArnel->user_id, $techNestor->user_id],
                'created_at' => $now->copy()->subDay(),
            ],
        ];

        foreach ($announcements as $anc) {
            $payload = [
                'created_by' => $anc['created_by'],
                'title' => $anc['title'],
                'message' => $anc['message'],
                'target_role_id' => $anc['target_role_id'],
                'created_at' => $anc['created_at'],
                'updated_at' => $anc['created_at'],
            ];
            if ($hasAudienceCols) {
                $payload['audience_type'] = $anc['audience_type'];
                $payload['target_role_ids'] = $anc['target_role_ids'] !== null ? json_encode($anc['target_role_ids']) : null;
                $payload['target_user_ids'] = $anc['target_user_ids'] !== null ? json_encode($anc['target_user_ids']) : null;
            }
            DB::table('announcements')->updateOrInsert(['id' => $anc['id']], $payload);
        }

        // =========================================================================
        // STAFF MESSAGES (Operational inter-staff threads)
        // =========================================================================
        if (Schema::hasTable('staff_messages')) {
            $messages = [
                [
                    'sender_id' => $toolsMan->user_id,
                    'recipient_id' => $manager->user_id,
                    'subject' => 'Low Stock Alert: Nitrogen Cylinder & Damaged Makita Blower',
                    'body' => 'Ma\'am Maria, our 40L Nitrogen Pressure-Test Cylinder is down to 2 cylinders (below reorder level of 4), and Makita 18V Compact Blower (MKT-BLW-9904) is tagged Damaged awaiting replacement switch.',
                    'is_read' => false,
                    'created_at' => $now->copy()->subHours(5),
                ],
                [
                    'sender_id' => $headTech->user_id,
                    'recipient_id' => $manager->user_id,
                    'subject' => 'Checklist Partially Approved for Zamboanga Grand Bay Hotel Install',
                    'body' => 'Team 1 checklist for Zamboanga Grand Bay Hotel installation has been partially approved by Pedro and Quotation QU-09 is ready for your Stage 2 final approval.',
                    'is_read' => false,
                    'created_at' => $now->copy()->subHours(3),
                ],
                [
                    'sender_id' => $adminAsst->user_id,
                    'recipient_id' => $superAdmin->user_id,
                    'subject' => 'B2B Verification Queue & Ocular Inspection Update',
                    'body' => 'Ma\'am Georgita, Pasonanca Garden Café & Roastery has a pending B2B verification request, and Jomar just uploaded room measurements for Mindanao ColdChain Logistics ocular inspection.',
                    'is_read' => false,
                    'created_at' => $now->copy()->subHours(2),
                ],
            ];

            foreach ($messages as $msg) {
                DB::table('staff_messages')->updateOrInsert(
                    ['sender_id' => $msg['sender_id'], 'recipient_id' => $msg['recipient_id'], 'subject' => $msg['subject']],
                    array_merge($msg, ['updated_at' => $msg['created_at']])
                );
            }
        }

        // =========================================================================
        // ACTIVITY LOGS (Clean operational audit trail)
        // =========================================================================
        $activityLogs = [
            [
                'user_id' => $superAdmin->user_id,
                'action_type' => 'SYSTEM_AUTH',
                'description' => 'Super Administrator Georgita K. Apostol logged into Zamboanga City Operations Portal.',
                'created_at' => $now->copy()->subDays(7),
            ],
            [
                'user_id' => $headTech->user_id,
                'action_type' => 'CREATE_TEAM',
                'description' => 'Configured technician squads Team 1 through Team 5 across all 10 certified technicians.',
                'created_at' => $now->copy()->subDays(6),
            ],
            [
                'user_id' => $toolsMan->user_id,
                'action_type' => 'CREATE',
                'description' => 'Published 5 active Tools & Materials Checklist Templates mapped to services and AC unit types.',
                'created_at' => $now->copy()->subDays(5),
            ],
            [
                'user_id' => $manager->user_id,
                'action_type' => 'BOOKING_RESCHEDULE_NOTICE',
                'description' => "Issued free Reschedule Notice for Clarissa Lim's Cleaning Booking #{$b16->booking_id}.",
                'created_at' => $now->copy()->subHours(2),
            ],
            [
                'user_id' => $techJomar->user_id,
                'action_type' => 'OCULAR_TECH_RESULT_SUBMITTED',
                'description' => "Submitted Ocular Inspection room measurements (2 rooms) for Mindanao ColdChain Logistics Booking #{$b14->booking_id}.",
                'created_at' => $now->copy()->subHour(),
            ],
        ];

        foreach ($activityLogs as $log) {
            DB::table('activity_logs')->updateOrInsert(
                ['user_id' => $log['user_id'], 'action_type' => $log['action_type'], 'description' => $log['description']],
                array_merge($log, ['updated_at' => $log['created_at']])
            );
        }
    }

    // ─── Helper Methods ───

    private function cleanupLegacyOrphanedSeedRows(): void
    {
        if (Schema::hasTable('tool_checkouts')) {
            DB::table('tool_checkouts')
                ->whereNull('booking_id')
                ->whereIn('checkout_id', [1, 2, 3])
                ->delete();
        }

        if (Schema::hasTable('customer_complaints')) {
            DB::table('customer_complaints')
                ->whereNull('booking_id')
                ->where('complaint_details', 'like', '%EDSA%')
                ->delete();
        }

        if (Schema::hasTable('inventory_sales')) {
            DB::table('inventory_sales')
                ->whereNull('booking_id')
                ->whereIn('sale_id', [3, 4])
                ->where(function ($q) {
                    $q->where('customer_address', 'like', '%Makati%')
                        ->orWhere('customer_address', 'like', '%Taguig%');
                })
                ->delete();
        }
    }

    private function nextGcashRef(): string
    {
        $ref = '90426120' . str_pad((string) $this->gcashSeq, 5, '0', STR_PAD_LEFT);
        $this->gcashSeq++;

        return $ref;
    }

    private function findWorkerItem(string $nameFragment, string $itemType): ?object
    {
        return DB::table('inventory_items')
            ->where('inventory_mode', 'worker')
            ->where('item_type', $itemType)
            ->where('item_name', 'like', '%' . $nameFragment . '%')
            ->orderBy('item_id')
            ->first();
    }

    private function createReservationPayment(
        Booking $booking,
        User $customer,
        float $amount,
        string $status,
        Carbon $paidAt,
        string $notes = 'Appointment Reservation Fee (Schedule Security)'
    ): Payment {
        return Payment::create([
            'booking_id' => $booking->booking_id,
            'booking_price' => 0.00,
            'unit_price' => 0.00,
            'spare_parts_price' => 0.00,
            'amount_paid' => $amount,
            'payment_status' => $status,
            'payment_method' => 'GCash',
            'payment_type' => 'Appointment Reservation Fee',
            'reference_number' => $this->nextGcashRef(),
            'sender_name' => $customer->name,
            'sender_number' => $customer->contact_number,
            'notes' => $notes,
            'payment_date' => $paidAt,
            'created_at' => $paidAt,
            'updated_at' => $paidAt,
        ]);
    }

    private function seedScheduleRows(Booking $booking, array $technicianIds, Carbon $start, int $durationHours = 3): void
    {
        if (! Schema::hasTable('schedule')) {
            return;
        }

        foreach (array_unique(array_filter($technicianIds)) as $techId) {
            DB::table('schedule')->insert([
                'technician_id' => (int) $techId,
                'scheduled_booking_id' => $booking->booking_id,
                'start_time' => $start->copy(),
                'end_time' => $start->copy()->addHours($durationHours),
            ]);
        }
    }

    private function seedChecklist(
        Booking $booking,
        User $creator,
        ?int $teamId,
        ?int $templateId,
        string $status,
        array $itemsSpec,
        ?User $toolsMan,
        ?User $manager,
        Carbon $timestamp
    ): ToolChecklist {
        $isPartiallyApproved = in_array($status, [
            ToolChecklist::STATUS_PARTIALLY_APPROVED,
            ToolChecklist::STATUS_APPROVED,
            ToolChecklist::STATUS_PARTIALLY_COMPLETED,
            ToolChecklist::STATUS_COMPLETED,
        ], true);
        $isApproved = in_array($status, [
            ToolChecklist::STATUS_APPROVED,
            ToolChecklist::STATUS_PARTIALLY_COMPLETED,
            ToolChecklist::STATUS_COMPLETED,
        ], true);
        $isPartiallyCompleted = in_array($status, [
            ToolChecklist::STATUS_PARTIALLY_COMPLETED,
            ToolChecklist::STATUS_COMPLETED,
        ], true);
        $isCompleted = ($status === ToolChecklist::STATUS_COMPLETED);

        $checklist = ToolChecklist::create([
            'booking_id' => $booking->booking_id,
            'technician_id' => $creator->user_id,
            'team_id' => $teamId,
            'checklist_template_id' => $templateId,
            'status' => $status,
            'notes' => "Checklist for Booking #{$booking->booking_id} ({$status}).",
            'partially_approved_by' => $isPartiallyApproved ? $toolsMan?->user_id : null,
            'partially_approved_at' => $isPartiallyApproved ? $timestamp->copy()->subMinutes(45) : null,
            'approved_by' => $isApproved ? $manager?->user_id : null,
            'approved_at' => $isApproved ? $timestamp->copy()->subMinutes(20) : null,
            'partially_completed_by' => $isPartiallyCompleted ? $toolsMan?->user_id : null,
            'partially_completed_at' => $isPartiallyCompleted ? $timestamp->copy()->addHours(2) : null,
            'completed_by' => $isCompleted ? $manager?->user_id : null,
            'completed_at' => $isCompleted ? $timestamp->copy()->addHours(3) : null,
            'created_at' => $timestamp->copy()->subHour(),
            'updated_at' => $timestamp->copy()->addHours($isCompleted ? 3 : 1),
        ]);

        $serviceName = DB::table('services')->where('service_id', $booking->service_id)->value('service_name') ?? 'Aircon Service';

        foreach ($itemsSpec as $spec) {
            $inv = $spec['item'] ?? null;
            if (! $inv) {
                continue;
            }
            $qty = max(1, (int) ($spec['qty'] ?? 1));
            $isTool = strtolower((string) $inv->item_type) === 'tool';
            $qtyReturned = $isTool ? 0 : (int) ($spec['qty_returned'] ?? 0);
            $itemStatus = $spec['status'] ?? ($isTool ? 'assigned' : 'consumed');

            ToolChecklistItem::create([
                'checklist_id' => $checklist->checklist_id,
                'item_id' => $inv->item_id,
                'item_type' => $inv->item_type,
                'quantity_requested' => $qty,
                'quantity_approved' => $qty,
                'quantity_returned' => $qtyReturned,
                'status' => $itemStatus,
                'notes' => $isTool && $itemStatus === 'returned' ? 'Returned and inspected in good condition' : null,
                'created_at' => $timestamp->copy()->subHour(),
                'updated_at' => $timestamp->copy()->addHours($isCompleted ? 3 : 1),
            ]);

            // Record custody/material logs only once checklist has reached Stage-2 Approved or beyond
            if ($isApproved) {
                $qtyUsed = max(0, $qty - $qtyReturned);
                if (! $isTool && $qtyUsed > 0) {
                    DB::table('booking_materials')->insert([
                        'booking_id' => $booking->booking_id,
                        'item_id' => $inv->item_id,
                        'quantity_used' => $qtyUsed,
                        'logged_at' => $timestamp,
                    ]);
                }

                $checkoutStatus = $isTool
                    ? ($itemStatus === 'returned' ? 'Returned' : 'Checked Out')
                    : ($qtyReturned >= $qty ? 'Returned' : 'Used / Consumed');

                DB::table('tool_checkouts')->insert([
                    'item_id' => $inv->item_id,
                    'item_name' => $inv->item_name,
                    'item_type' => $inv->item_type,
                    'log_type' => $isTool ? 'borrow' : 'material_usage',
                    'technician_id' => $creator->user_id,
                    'technician_name' => $creator->name,
                    'service_name' => $serviceName,
                    'booking_id' => $booking->booking_id,
                    'quantity' => $qty,
                    'checkout_date' => $timestamp,
                    'return_date' => ($isTool && $itemStatus === 'returned') ? $timestamp->copy()->addHours(2) : null,
                    'status' => $checkoutStatus,
                    'notes' => "Checklist #{$checklist->checklist_id} — {$serviceName} ({$status})",
                    'created_at' => $timestamp,
                    'updated_at' => $timestamp->copy()->addHours($isCompleted ? 3 : 1),
                ]);
            }
        }

        return $checklist;
    }

    private function seedServiceReport(
        Booking $booking,
        User $tech,
        string $serviceName,
        ?string $diagnosis,
        ?string $workDone,
        ?string $partsReplaced,
        ?string $recommendations,
        ?string $acBrand,
        ?string $acType,
        ?string $serial,
        Carbon $startedAt,
        ?Carbon $completedAt,
        string $status
    ): void {
        DB::table('service_reports')->insert([
            'booking_id' => $booking->booking_id,
            'technician_id' => $tech->user_id,
            'service_name' => $serviceName,
            'diagnosis' => $diagnosis,
            'work_done' => $workDone,
            'parts_replaced' => $partsReplaced,
            'recommendations' => $recommendations,
            'ac_brand' => $acBrand,
            'ac_type' => $acType,
            'unit_serial_number' => $serial,
            'job_started_at' => $startedAt,
            'job_completed_at' => $completedAt,
            'status' => $status,
            'created_at' => $startedAt,
            'updated_at' => $completedAt ?? $startedAt,
        ]);
    }

    private function seedFeedback(Booking $booking, int $rating, string $feedbackText, Carbon $submittedAt): void
    {
        DB::table('customer_feedback_and_ratings')->insert([
            'booking_id' => $booking->booking_id,
            'rating' => $rating,
            'feedback' => $feedbackText,
            'submitted_at' => $submittedAt,
            'created_at' => $submittedAt,
            'updated_at' => $submittedAt,
        ]);
    }

    private function seedQuotationDocument(
        Booking $booking,
        User $client,
        User $preparer,
        User $approver,
        string $subject,
        array $items,
        Carbon $issueDate,
        string $status
    ): Document {
        $docNumber = sprintf('QU-%02d', $this->quoteSeq++);
        while (DB::table('documents')->where('document_number', $docNumber)->exists()) {
            $docNumber = sprintf('QU-%02d', $this->quoteSeq++);
        }

        return $this->persistDocument(
            Document::TYPE_QUOTATION,
            'Quotation Form',
            $docNumber,
            $booking,
            $client,
            $preparer,
            $approver,
            $subject,
            $items,
            $issueDate,
            null,
            $issueDate->copy()->addDays(15),
            $status
        );
    }

    private function seedSoaDocument(
        Booking $booking,
        User $client,
        User $preparer,
        User $approver,
        string $subject,
        array $items,
        Carbon $issueDate,
        string $status
    ): Document {
        $docNumber = sprintf('SOA-%02d', $this->soaSeq++);
        while (DB::table('documents')->where('document_number', $docNumber)->exists()) {
            $docNumber = sprintf('SOA-%02d', $this->soaSeq++);
        }

        return $this->persistDocument(
            Document::TYPE_STATEMENT,
            'Statement of Account',
            $docNumber,
            $booking,
            $client,
            $preparer,
            $approver,
            $subject,
            $items,
            $issueDate,
            $issueDate->copy()->addDays(7),
            null,
            $status
        );
    }

    private function persistDocument(
        string $docType,
        string $formName,
        string $docNumber,
        Booking $booking,
        User $client,
        User $preparer,
        User $approver,
        string $subject,
        array $rawItems,
        Carbon $issueDate,
        ?Carbon $dueDate,
        ?Carbon $expiryDate,
        string $status
    ): Document {
        $subtotal = 0.0;
        $discountTotal = 0.0;
        $vatableAmount = 0.0;
        $taxTotal = 0.0;
        $processed = [];

        foreach (array_values($rawItems) as $idx => $item) {
            $qty = round((float) $item['quantity'], 2);
            $unitPrice = round((float) $item['unit_price'], 2);
            $discount = round((float) ($item['discount'] ?? 0), 2);
            $taxRate = round((float) ($item['tax_rate'] ?? 12.0), 2);
            $amount = round(max(0, ($qty * $unitPrice) - $discount), 2);

            $lineVatable = $taxRate > 0 ? round($amount / (1.0 + ($taxRate / 100.0)), 2) : 0.0;
            $lineTax = $taxRate > 0 ? round($amount - $lineVatable, 2) : 0.0;

            $subtotal = round($subtotal + $amount, 2);
            $discountTotal = round($discountTotal + $discount, 2);
            $vatableAmount = round($vatableAmount + $lineVatable, 2);
            $taxTotal = round($taxTotal + $lineTax, 2);

            $processed[] = [
                'item_number' => $idx + 1,
                'description' => $item['description'],
                'quantity' => $qty,
                'unit_price' => $unitPrice,
                'discount' => $discount,
                'tax_rate' => $taxRate,
                'amount' => $amount,
            ];
        }

        $isBusiness = ($client->account_type ?? 'individual') === 'business' && ! empty($client->company_name);
        $clientDisplayName = $isBusiness ? $client->company_name : $client->name;

        $doc = Document::create([
            'document_number' => $docNumber,
            'document_type' => $docType,
            'booking_id' => $booking->booking_id,
            'created_by' => $preparer->user_id,
            'form_name' => $formName,
            'client_name' => $clientDisplayName,
            'client_address' => $client->address,
            'attention_to' => $isBusiness ? $client->name : null,
            'subject' => $subject,
            'service_name' => $subject,
            'issue_date' => $issueDate->toDateString(),
            'due_date' => $dueDate?->toDateString(),
            'expiry_date' => $expiryDate?->toDateString(),
            'subtotal' => $subtotal,
            'discount_total' => $discountTotal,
            'vatable_amount' => $vatableAmount,
            'tax_rate' => 12.00,
            'tax_total' => $taxTotal,
            'grand_total' => $subtotal,
            'inclusions' => 'Standard workmanship warranty, system pressure & temperature commissioning check, site clean-up.',
            'exclusions' => 'Civil works, masonry restoration, electrical panel upgrades beyond standard breaker tap.',
            'workmanship' => '30-day workmanship warranty on installation and repair labor.',
            'payment_terms' => 'Payable via Cash or GCash upon job completion (appointment reservation fee credited).',
            'additional_details' => ['tax_mode' => 'inclusive'],
            'prepared_by_name' => $preparer->name,
            'prepared_by_title' => 'Admin Assistant',
            'approved_by_name' => $approver->name,
            'approved_by_title' => 'Store Manager/Owner',
            'status' => $status,
            'created_at' => $issueDate,
            'updated_at' => $issueDate,
        ]);

        foreach ($processed as $row) {
            DocumentItem::create(array_merge($row, [
                'document_id' => $doc->doc_id,
            ]));
        }

        return $doc;
    }
}
