<?php

namespace Database\Seeders;

use App\Models\ChecklistTemplate;
use App\Models\ChecklistTemplateItem;
use App\Models\User;
use App\Services\WarrantyTierService;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AcUnitsAndTemplatesSeeder extends Seeder
{
    /**
     * Seed AC Units Inventory (with structured multi-tier warranty tiers and motor_type)
     * and reusable Tools & Materials Checklist Templates per service & unit type.
     */
    public function run(): void
    {
        $now = now();
        $tz = config('app.timezone', 'Asia/Manila');
        $today = Carbon::now($tz)->startOfDay();
        $warrantyService = app(WarrantyTierService::class);

        $standardInverterTiers = [
            ['type' => 'outright_replacement', 'label' => 'Outright Replacement', 'duration_value' => 7, 'duration_unit' => 'days', 'notes' => 'Factory defect replacement within 7 days of installation'],
            ['type' => 'parts_and_labor', 'label' => 'Parts & Labor', 'duration_value' => 1, 'duration_unit' => 'years', 'notes' => 'Full parts and service labor coverage'],
            ['type' => 'compressor_condenser', 'label' => 'Compressor / Condenser', 'duration_value' => 5, 'duration_unit' => 'years', 'notes' => 'Inverter compressor manufacturer warranty'],
        ];

        $premiumTenYearTiers = [
            ['type' => 'outright_replacement', 'label' => 'Outright Replacement', 'duration_value' => 7, 'duration_unit' => 'days'],
            ['type' => 'parts_and_labor', 'label' => 'Parts & Labor', 'duration_value' => 1, 'duration_unit' => 'years'],
            ['type' => 'parts_only', 'label' => 'PCB & Parts', 'duration_value' => 2, 'duration_unit' => 'years'],
            ['type' => 'compressor_condenser', 'label' => 'Digital Inverter Compressor', 'duration_value' => 10, 'duration_unit' => 'years'],
        ];

        $commercialThreeYearTiers = [
            ['type' => 'parts_and_labor', 'label' => 'Parts & Labor', 'duration_value' => 1, 'duration_unit' => 'years'],
            ['type' => 'compressor_condenser', 'label' => 'Commercial Compressor', 'duration_value' => 3, 'duration_unit' => 'years'],
        ];

        $windowBasicTiers = [
            ['type' => 'outright_replacement', 'label' => 'Outright Replacement', 'duration_value' => 7, 'duration_unit' => 'days'],
            ['type' => 'parts_and_labor', 'label' => 'Parts & Labor', 'duration_value' => 1, 'duration_unit' => 'years'],
            ['type' => 'compressor_condenser', 'label' => 'Compressor', 'duration_value' => 3, 'duration_unit' => 'years'],
        ];

        // -------------------------------------------------------------
        // 1. AC Units Inventory (10 Units covering Available, Reserved, Sold, Order Base, Defect)
        // -------------------------------------------------------------
        $acUnits = [
            // Existing 6 serials (updated cleanly with proper warranty_period in months & warranty_tiers JSON)
            [
                'brand' => 'Daikin',
                'model' => 'FTKQ35TVM D-Smart Queen Inverter',
                'serial_number' => 'DK-INV-2026-99201',
                'horsepower' => 1.5,
                'ac_type' => 'Split',
                'motor_type' => 'Inverter',
                'refrigerant_type' => 'R32',
                'supplier' => 'Daikin Philippines Logistics Inc.',
                'purchase_price' => 28500.00,
                'selling_price' => 34999.00,
                'purchase_date' => $today->copy()->subMonths(3)->toDateString(),
                'warranty_tiers' => $standardInverterTiers,
                'status' => 'Available',
                'expected_arrival' => null,
            ],
            [
                'brand' => 'Carrier',
                'model' => 'FP-53CSN018 Aura Inverter High Wall',
                'serial_number' => 'CR-AUR-2026-77312',
                'horsepower' => 2.0,
                'ac_type' => 'Split',
                'motor_type' => 'Inverter',
                'refrigerant_type' => 'R410A',
                'supplier' => 'Concepcion-Carrier Air Conditioning Co.',
                'purchase_price' => 36000.00,
                'selling_price' => 43500.00,
                'purchase_date' => $today->copy()->subMonths(2)->toDateString(),
                'warranty_tiers' => $standardInverterTiers,
                'status' => 'Reserved',
                'expected_arrival' => null,
            ],
            [
                'brand' => 'Panasonic',
                'model' => 'CS-PU9WKQ Aero Series Premium Inverter',
                'serial_number' => 'PN-AER-2026-11029',
                'horsepower' => 1.0,
                'ac_type' => 'Split',
                'motor_type' => 'Inverter',
                'refrigerant_type' => 'R32',
                'supplier' => 'Panasonic Manufacturing PH',
                'purchase_price' => 22000.00,
                'selling_price' => 27500.00,
                'purchase_date' => $today->copy()->subWeeks(6)->toDateString(),
                'warranty_tiers' => $standardInverterTiers,
                'status' => 'Reserved',
                'expected_arrival' => null,
            ],
            [
                'brand' => 'Mitsubishi Heavy Ind.',
                'model' => 'FDF71ZVD Inverter Floor Standing Package Unit',
                'serial_number' => 'MH-FLR-2026-66412',
                'horsepower' => 3.0,
                'ac_type' => 'Floor Mounted',
                'motor_type' => 'Inverter',
                'refrigerant_type' => 'R410A',
                'supplier' => 'Mitsubishi Heavy Industries PH',
                'purchase_price' => 62000.00,
                'selling_price' => 74900.00,
                'purchase_date' => $today->copy()->subMonths(4)->toDateString(),
                'warranty_tiers' => $commercialThreeYearTiers,
                'status' => 'Available',
                'expected_arrival' => null,
            ],
            [
                'brand' => 'York',
                'model' => 'YC-50CS Commercial Heavy Duty Inverter Suspended',
                'serial_number' => 'YK-CS-2026-33821',
                'horsepower' => 5.0,
                'ac_type' => 'Ceiling Suspended',
                'motor_type' => 'Inverter',
                'refrigerant_type' => 'R410A',
                'supplier' => 'Johnson Controls PH',
                'purchase_price' => 91000.00,
                'selling_price' => 108000.00,
                'purchase_date' => $today->copy()->subDays(12)->toDateString(),
                'warranty_tiers' => $commercialThreeYearTiers,
                'status' => 'Order Base',
                'expected_arrival' => $today->copy()->addDays(14)->toDateString(),
            ],
            [
                'brand' => 'Samsung',
                'model' => 'AR24TYEAAWKN WindFree Premium Inverter',
                'serial_number' => 'SM-WNF-2026-88219',
                'horsepower' => 2.5,
                'ac_type' => 'Split',
                'motor_type' => 'Inverter',
                'refrigerant_type' => 'R32',
                'supplier' => 'Samsung Electronics Philippines',
                'purchase_price' => 44000.00,
                'selling_price' => 52900.00,
                'purchase_date' => $today->copy()->subMonths(3)->toDateString(),
                'warranty_tiers' => $premiumTenYearTiers,
                'warranty_start_date' => $today->copy()->subMonth()->toDateString(),
                'warranty_expiry_date' => $today->copy()->subMonth()->addYears(10)->toDateString(),
                'warranty_status' => 'Active',
                'customer_name' => 'Eduardo Cruz Mendoza',
                'customer_contact' => '09175554321',
                'sold_at' => $today->copy()->subMonth(),
                'status' => 'Sold',
                'expected_arrival' => null,
            ],
            // 4 Additional Realistic Units for Ocular Recommendations, Orders & Inventory Variety
            [
                'brand' => 'Daikin',
                'model' => 'FTKQ35TVM D-Smart Queen Inverter',
                'serial_number' => 'DK-INV-2026-99202',
                'horsepower' => 1.5,
                'ac_type' => 'Split',
                'motor_type' => 'Inverter',
                'refrigerant_type' => 'R32',
                'supplier' => 'Daikin Philippines Logistics Inc.',
                'purchase_price' => 28500.00,
                'selling_price' => 34999.00,
                'purchase_date' => $today->copy()->subMonths(2)->toDateString(),
                'warranty_tiers' => $standardInverterTiers,
                'warranty_start_date' => $today->copy()->subDays(10)->toDateString(),
                'warranty_expiry_date' => $today->copy()->subDays(10)->addYears(5)->toDateString(),
                'warranty_status' => 'Active',
                'customer_name' => 'Roberto L. Alfaro',
                'customer_contact' => '09176123344',
                'sold_at' => $today->copy()->subDays(10),
                'status' => 'Sold',
                'expected_arrival' => null,
            ],
            [
                'brand' => 'LG',
                'model' => 'HSN18ISY2 Dualcool ThinQ Inverter',
                'serial_number' => 'LG-DINV-2026-44105',
                'horsepower' => 2.0,
                'ac_type' => 'Split',
                'motor_type' => 'Inverter',
                'refrigerant_type' => 'R32',
                'supplier' => 'LG Electronics Philippines',
                'purchase_price' => 34500.00,
                'selling_price' => 41800.00,
                'purchase_date' => $today->copy()->subWeeks(5)->toDateString(),
                'warranty_tiers' => $premiumTenYearTiers,
                'status' => 'Available',
                'expected_arrival' => null,
            ],
            [
                'brand' => 'Kolin',
                'model' => 'KAG-100WCINV Quad Series Window Inverter',
                'serial_number' => 'KL-WND-2026-55210',
                'horsepower' => 1.5,
                'ac_type' => 'Window',
                'motor_type' => 'Inverter',
                'refrigerant_type' => 'R32',
                'supplier' => 'Kolin Philippines International Inc.',
                'purchase_price' => 18500.00,
                'selling_price' => 23900.00,
                'purchase_date' => $today->copy()->subWeeks(4)->toDateString(),
                'warranty_tiers' => $windowBasicTiers,
                'status' => 'Available',
                'expected_arrival' => null,
            ],
            [
                'brand' => 'Midea',
                'model' => 'MCD-36CRN1 Commercial 4-Way Cassette',
                'serial_number' => 'MD-CST-2026-71804',
                'horsepower' => 4.0,
                'ac_type' => 'Cassette',
                'motor_type' => 'Non-Inverter',
                'refrigerant_type' => 'R410A',
                'supplier' => 'Concepcion Midea Inc.',
                'purchase_price' => 54000.00,
                'selling_price' => 64500.00,
                'purchase_date' => $today->copy()->subMonths(2)->toDateString(),
                'warranty_tiers' => $commercialThreeYearTiers,
                'status' => 'Defect',
                'expected_arrival' => null,
            ],
        ];

        $hasWarrantyTiersCol = Schema::hasColumn('ac_units_inventory', 'warranty_tiers');
        $hasMotorTypeCol = Schema::hasColumn('ac_units_inventory', 'motor_type');

        foreach ($acUnits as $unit) {
            $tiers = $unit['warranty_tiers'];
            $maxMonths = $warrantyService->computeMaxDurationMonths($tiers);

            $payload = [
                'brand' => $unit['brand'],
                'model' => $unit['model'],
                'serial_number' => $unit['serial_number'],
                'horsepower' => $unit['horsepower'],
                'ac_type' => $unit['ac_type'],
                'refrigerant_type' => $unit['refrigerant_type'],
                'supplier' => $unit['supplier'],
                'purchase_price' => $unit['purchase_price'],
                'selling_price' => $unit['selling_price'],
                'purchase_date' => $unit['purchase_date'],
                'warranty_period' => $maxMonths,
                'warranty_start_date' => $unit['warranty_start_date'] ?? null,
                'warranty_expiry_date' => $unit['warranty_expiry_date'] ?? null,
                'warranty_status' => $unit['warranty_status'] ?? 'Not Activated',
                'customer_name' => $unit['customer_name'] ?? null,
                'customer_contact' => $unit['customer_contact'] ?? null,
                'sold_at' => $unit['sold_at'] ?? null,
                'status' => $unit['status'],
                'expected_arrival' => $unit['expected_arrival'],
                'created_at' => $now,
                'updated_at' => $now,
            ];

            if ($hasMotorTypeCol) {
                $payload['motor_type'] = $unit['motor_type'];
            }
            if ($hasWarrantyTiersCol) {
                $payload['warranty_tiers'] = json_encode($tiers);
            }

            DB::table('ac_units_inventory')->updateOrInsert(
                ['serial_number' => $unit['serial_number']],
                $payload
            );
        }

        // -------------------------------------------------------------
        // 2. Checklist Templates (5 Active Templates + 1 Archived)
        // -------------------------------------------------------------
        if (! Schema::hasTable('checklist_templates')) {
            return;
        }

        $toolsMan = User::where('email', 'toolsman.pedro@coolingtower.com')->first();
        $creatorId = $toolsMan?->user_id ?? 4;

        $unitTypeIdsByCode = DB::table('unit_types')
            ->get(['id', 'code'])
            ->mapWithKeys(fn ($ut) => [strtolower($ut->code) => (int) $ut->id])
            ->all();

        $utSplit     = $unitTypeIdsByCode['split'] ?? null;
        $utWindow    = $unitTypeIdsByCode['window'] ?? null;
        $utCassette  = $unitTypeIdsByCode['cassette'] ?? null;
        $utFloor     = $unitTypeIdsByCode['floor mounted'] ?? null;
        $utSuspended = $unitTypeIdsByCode['ceiling suspended'] ?? null;

        $findWorkerItem = function (string $nameFragment, ?string $itemType = null): ?object {
            $q = DB::table('inventory_items')
                ->where('inventory_mode', 'worker')
                ->where('item_name', 'like', '%' . $nameFragment . '%');
            if ($itemType !== null) {
                $q->where('item_type', $itemType);
            }

            return $q->orderBy('item_id')->first(['item_id', 'item_type', 'tool_subtype']);
        };

        $templates = [
            [
                'name' => 'Split-Type New Installation Kit',
                'service_id' => 1,
                'is_active' => true,
                'archived_at' => null,
                'unit_type_ids' => array_values(array_filter([$utSplit])),
                'items' => [
                    ['match' => 'Robinair 2-Stage Vacuum Pump', 'type' => 'Tool', 'qty' => 1],
                    ['match' => 'Makita DHP484 Cordless Hammer Driver Drill', 'type' => 'Tool', 'qty' => 1],
                    ['match' => 'Imperial 45-Degree Flaring', 'type' => 'Tool', 'qty' => 1],
                    ['match' => 'Mastercool Digital 4-Way Manifold', 'type' => 'Tool', 'qty' => 1],
                    ['match' => 'Empire 9-Inch Magnetic Torpedo', 'type' => 'Tool', 'qty' => 1],
                    ['match' => 'Copper Pipe Coil 1/4"', 'type' => 'Material', 'qty' => 1],
                    ['match' => 'Aeroflex Closed Cell Insulation Tube 1/4"', 'type' => 'Material', 'qty' => 2],
                    ['match' => 'UV-Resistant Non-Adhesive Vinyl Wrapping Tape', 'type' => 'Material', 'qty' => 2],
                    ['match' => 'Heavy Duty Condenser L-Bracket', 'type' => 'Material', 'qty' => 1],
                    ['match' => 'Pioneer All-Purpose RTV Neutral Silicone', 'type' => 'Material', 'qty' => 1],
                ],
            ],
            [
                'name' => 'Commercial Cassette & Floor-Mounted Installation Kit',
                'service_id' => 1,
                'is_active' => true,
                'archived_at' => null,
                'unit_type_ids' => array_values(array_filter([$utCassette, $utFloor, $utSuspended])),
                'items' => [
                    ['match' => 'Yellow Jacket SuperEvac 8 CFM', 'type' => 'Tool', 'qty' => 1],
                    ['match' => 'DeWalt 20V Max XR Brushless Rotary Hammer', 'type' => 'Tool', 'qty' => 1],
                    ['match' => 'Yellow Jacket Preset Torque Wrench', 'type' => 'Tool', 'qty' => 1],
                    ['match' => 'Hilmor Lever-Type Tube Bender 1/2"', 'type' => 'Tool', 'qty' => 1],
                    ['match' => 'Copper Pipe Coil 1/2"', 'type' => 'Material', 'qty' => 1],
                    ['match' => 'THHN / THWN-2 Stranded Copper Wire 5.5', 'type' => 'Material', 'qty' => 1],
                    ['match' => 'Schneider Electric Miniature Circuit Breaker 30A', 'type' => 'Material', 'qty' => 1],
                    ['match' => 'Expansion Grip Wall Anchors', 'type' => 'Material', 'qty' => 1],
                ],
            ],
            [
                'name' => 'Standard AC Troubleshooting & PCB Repair Kit',
                'service_id' => 2,
                'is_active' => true,
                'archived_at' => null,
                'unit_type_ids' => array_values(array_filter([$utSplit, $utWindow, $utCassette, $utSuspended])),
                'items' => [
                    ['match' => 'Fluke 323 True-RMS AC Clamp Meter', 'type' => 'Tool', 'qty' => 1],
                    ['match' => 'Inficon Tek-Mate Heated Diode', 'type' => 'Tool', 'qty' => 1],
                    ['match' => 'Mastercool Digital 4-Way Manifold', 'type' => 'Tool', 'qty' => 1],
                    ['match' => 'Vessel Ball Grip Precision Insulated Screwdriver', 'type' => 'Tool', 'qty' => 1],
                    ['match' => 'Yellow Jacket Refrigeration Ratchet Wrench', 'type' => 'Tool', 'qty' => 1],
                    ['match' => '3M Scotch 33+ Heavy Duty Vinyl Electrical Tape', 'type' => 'Material', 'qty' => 2],
                    ['match' => 'Insulated Ring Crimp Terminals', 'type' => 'Material', 'qty' => 1],
                ],
            ],
            [
                'name' => 'Deep Disassembly & Chemical Washdown Kit',
                'service_id' => 3,
                'is_active' => true,
                'archived_at' => null,
                'unit_type_ids' => array_values(array_filter([$utSplit, $utWindow, $utCassette, $utFloor])),
                'items' => [
                    ['match' => 'Makita Cordless Pressure Washer 18V', 'type' => 'Tool', 'qty' => 1],
                    ['match' => 'Klein Tools 11-in-1 Magnetic Screwdriver', 'type' => 'Tool', 'qty' => 1],
                    ['match' => 'Mastercool Fin Straightener Comb', 'type' => 'Tool', 'qty' => 1],
                    ['match' => 'SuperKleen Alkaline AC Coil Chemical Cleaner', 'type' => 'Material', 'qty' => 1],
                    ['match' => 'Waterproof AC Cleaning Service Wash Bag', 'type' => 'Material', 'qty' => 1],
                    ['match' => 'Industrial Microfiber Lint-Free Cleaning Towels', 'type' => 'Material', 'qty' => 1],
                    ['match' => 'Heavy Duty Chemical-Resistant Nitrile Gloves', 'type' => 'Material', 'qty' => 1],
                ],
            ],
            [
                'name' => 'Ocular Site & Thermal Load Inspection Toolkit',
                'service_id' => 4,
                'is_active' => true,
                'archived_at' => null,
                'unit_type_ids' => array_values(array_filter([$utSplit, $utWindow, $utCassette, $utFloor, $utSuspended])),
                'items' => [
                    ['match' => 'Extech Dual Laser Infrared Thermometer', 'type' => 'Tool', 'qty' => 1],
                    ['match' => 'Testo 405i Wireless Hot-wire Anemometer', 'type' => 'Tool', 'qty' => 1],
                    ['match' => 'Stanley FatMax 8-Meter Metric Tape Measure', 'type' => 'Tool', 'qty' => 1],
                    ['match' => 'Empire 9-Inch Magnetic Torpedo', 'type' => 'Tool', 'qty' => 1],
                ],
            ],
            [
                'name' => 'Legacy R22 Non-Inverter Recharge Kit (Archived)',
                'service_id' => 2,
                'is_active' => false,
                'archived_at' => $today->copy()->subDays(15),
                'unit_type_ids' => array_values(array_filter([$utWindow])),
                'items' => [
                    ['match' => 'Mastercool Digital 4-Way Manifold', 'type' => 'Tool', 'qty' => 1],
                    ['match' => 'Refrigerant R22 Cylinder', 'type' => 'Material', 'qty' => 1],
                ],
            ],
        ];

        foreach ($templates as $tplDef) {
            $template = ChecklistTemplate::updateOrCreate(
                ['name' => $tplDef['name']],
                [
                    'service_id' => $tplDef['service_id'],
                    'created_by' => $creatorId,
                    'is_active' => $tplDef['is_active'],
                    'archived_at' => $tplDef['archived_at'],
                ]
            );

            if (! empty($tplDef['unit_type_ids'])) {
                $template->unitTypes()->sync($tplDef['unit_type_ids']);
            }

            $template->items()->delete();
            foreach ($tplDef['items'] as $itemSpec) {
                $inv = $findWorkerItem($itemSpec['match'], $itemSpec['type']);
                if (! $inv) {
                    continue;
                }

                $isTool = strtolower((string) $inv->item_type) === 'tool';
                $category = ! $isTool
                    ? 'material'
                    : (str_contains(strtolower((string) ($inv->tool_subtype ?? '')), 'power') ? 'power_tool' : 'hand_tool');

                ChecklistTemplateItem::updateOrCreate(
                    [
                        'checklist_template_id' => $template->id,
                        'inventory_item_id' => (int) $inv->item_id,
                    ],
                    [
                        'category' => $category,
                        'default_quantity' => $category === 'power_tool' ? 1 : (int) $itemSpec['qty'],
                    ]
                );
            }
        }
    }
}
