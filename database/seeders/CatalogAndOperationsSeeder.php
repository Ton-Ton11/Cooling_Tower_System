<?php

namespace Database\Seeders;

use App\Models\TechnicianTeam;
use App\Models\TechnicianTeamMember;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CatalogAndOperationsSeeder extends Seeder
{
    /**
     * Seed core operational catalog, technician profiles/certifications/teams,
     * technician unavailability schedules, and disabled booking dates.
     * Preserves all existing roles and staff accounts from RolesAndAccountsSeeder.
     */
    public function run(): void
    {
        $now = now();
        $tz = config('app.timezone', 'Asia/Manila');
        $today = Carbon::now($tz)->startOfDay();

        // -------------------------------------------------------------
        // 1. Primary Services (IDs 1..4 including Free Ocular Inspection)
        // -------------------------------------------------------------
        $services = [
            [
                'service_id' => 1,
                'service_name' => 'Installation',
                'description' => 'For new air-conditioning unit installation, replacement, or relocation.',
                'base_price' => 0.00,
                'booking_fee' => 50.00,
                'category' => 'Installation',
                'display_order' => 1,
                'is_active' => true,
            ],
            [
                'service_id' => 2,
                'service_name' => 'Repair / Check-up',
                'description' => 'For air-conditioning problems, troubleshooting, inspection, diagnosis, and repair requests.',
                'base_price' => 0.00,
                'booking_fee' => 50.00,
                'category' => 'Repair',
                'display_order' => 2,
                'is_active' => true,
            ],
            [
                'service_id' => 3,
                'service_name' => 'Cleaning / Preventive Maintenance',
                'description' => 'For regular cleaning, deep cleaning, and preventive maintenance of your air-conditioning unit.',
                'base_price' => 0.00,
                'booking_fee' => 50.00,
                'category' => 'Maintenance',
                'display_order' => 3,
                'is_active' => true,
            ],
            [
                'service_id' => 4,
                'service_name' => 'Ocular Inspection',
                'description' => 'Free site and room thermal load inspection with AC unit recommendations for customers planning to buy and install AC units.',
                'base_price' => 0.00,
                'booking_fee' => 0.00,
                'category' => 'Ocular Inspection',
                'display_order' => 4,
                'is_active' => true,
            ],
        ];

        foreach ($services as $srv) {
            $payload = $srv;
            if (! Schema::hasColumn('services', 'booking_fee')) {
                unset($payload['booking_fee']);
            }
            DB::table('services')->updateOrInsert(
                ['service_id' => $srv['service_id']],
                array_merge($payload, ['created_at' => $now, 'updated_at' => $now])
            );
        }

        // Booking settings (reschedule fee = ₱50.00)
        if (Schema::hasTable('booking_settings')) {
            DB::table('booking_settings')->updateOrInsert(
                ['key' => 'reschedule_fee'],
                ['value' => '50.00', 'created_at' => $now, 'updated_at' => $now]
            );
        }

        // -------------------------------------------------------------
        // 2. Specialties, Technician Details & TESDA Certifications
        // -------------------------------------------------------------
        $specialties = [
            ['specialty_id' => 1, 'specialty_name' => 'Installation & Commissioning'],
            ['specialty_id' => 2, 'specialty_name' => 'Troubleshooting & PCB Repair'],
            ['specialty_id' => 3, 'specialty_name' => 'Preventive Maintenance'],
            ['specialty_id' => 4, 'specialty_name' => 'Chemical Deep Cleaning'],
            ['specialty_id' => 5, 'specialty_name' => 'Refrigerant System Leak Test & Recharging'],
            ['specialty_id' => 6, 'specialty_name' => 'Ducting & Cooling Tower Airflow'],
        ];

        foreach ($specialties as $sp) {
            DB::table('specialties')->updateOrInsert(
                ['specialty_id' => $sp['specialty_id']],
                $sp
            );
        }

        $manager    = User::where('email', 'manager.maria@coolingtower.com')->first();
        $superAdmin = User::where('email', 'super.admin@coolingtower.com')->first();
        $headTech   = User::where('email', 'technician.head@coolingtower.com')->first();
        $techDanilo = User::where('email', 'technician.first@coolingtower.com')->first();
        $techArnel  = User::where('email', 'technician.second@coolingtower.com')->first();
        $techMark   = User::where('email', 'technician.third@coolingtower.com')->first();
        $techRodel  = User::where('email', 'technician.fourth@coolingtower.com')->first();
        $techCris   = User::where('email', 'technician.fifth@coolingtower.com')->first();
        $techGil    = User::where('email', 'technician.sixth@coolingtower.com')->first();
        $techEdu    = User::where('email', 'technician.seventh@coolingtower.com')->first();
        $techJomar  = User::where('email', 'technician.eighth@coolingtower.com')->first();
        $techNestor = User::where('email', 'technician.ninth@coolingtower.com')->first();

        $managerId  = $manager?->user_id ?? 2;
        $adminId    = $superAdmin?->user_id ?? 1;
        $headTechId = $headTech?->user_id ?? 5;
        $daniloId   = $techDanilo?->user_id ?? 6;
        $arnelId    = $techArnel?->user_id ?? 7;
        $markId     = $techMark?->user_id ?? 8;
        $rodelId    = $techRodel?->user_id ?? 9;
        $crisantoId = $techCris?->user_id ?? 10;
        $gilbertId  = $techGil?->user_id ?? 11;
        $eduardoId  = $techEdu?->user_id ?? 12;
        $jomarId    = $techJomar?->user_id ?? 13;
        $nestorId   = $techNestor?->user_id ?? 14;

        $technicians = [
            [
                'user_id' => $headTechId,
                'certificate_expiry' => $today->copy()->addMonths(20)->toDateString(),
                'specialties' => [1, 2, 3, 5],
                'cert_name' => 'TESDA National Certificate III - RAC Servicing (Commercial)',
                'cert_no' => 'TESDA-RAC3-2024-0091',
                'status' => 'Active',
                'notes' => 'Verified by Operations Manager. Qualified lead for commercial cooling towers and VRF commissioning.',
            ],
            [
                'user_id' => $daniloId,
                'certificate_expiry' => $today->copy()->addMonths(16)->toDateString(),
                'specialties' => [1, 3, 4, 6],
                'cert_name' => 'TESDA National Certificate II - RAC Servicing (Domestic)',
                'cert_no' => 'TESDA-RAC2-2023-4412',
                'status' => 'Active',
                'notes' => 'Verified by Operations Manager.',
            ],
            [
                'user_id' => $arnelId,
                // Expiring soon (~21 days) so renewal forecasting & alerts trigger cleanly
                'certificate_expiry' => $today->copy()->addDays(21)->toDateString(),
                'specialties' => [2, 3, 4, 5],
                'cert_name' => 'TESDA National Certificate II - Inverter Troubleshooting & PCB',
                'cert_no' => 'TESDA-INV2-2024-8831',
                'status' => 'Expiring Soon',
                'notes' => 'Renewal assessment scheduled with TESDA Zamboanga City Regional Training Center.',
            ],
            [
                'user_id' => $markId,
                'certificate_expiry' => $today->copy()->addMonths(13)->toDateString(),
                'specialties' => [1, 3, 5],
                'cert_name' => 'TESDA National Certificate II - RAC Servicing',
                'cert_no' => 'TESDA-RAC2-2024-5101',
                'status' => 'Active',
                'notes' => 'Verified by Operations Manager.',
            ],
            [
                'user_id' => $rodelId,
                'certificate_expiry' => $today->copy()->addMonths(11)->toDateString(),
                'specialties' => [1, 2, 4],
                'cert_name' => 'TESDA National Certificate III - Commercial HVAC',
                'cert_no' => 'TESDA-RAC3-2023-3392',
                'status' => 'Active',
                'notes' => 'Verified by Operations Manager.',
            ],
            [
                'user_id' => $crisantoId,
                'certificate_expiry' => $today->copy()->addMonths(15)->toDateString(),
                'specialties' => [3, 4, 6],
                'cert_name' => 'TESDA National Certificate II - Aircon Preventive Maintenance',
                'cert_no' => 'TESDA-PM2-2024-1188',
                'status' => 'Active',
                'notes' => 'Verified by Operations Manager.',
            ],
            [
                'user_id' => $gilbertId,
                'certificate_expiry' => $today->copy()->addMonths(9)->toDateString(),
                'specialties' => [1, 5, 6],
                'cert_name' => 'TESDA National Certificate III - Chiller & Duct Systems',
                'cert_no' => 'TESDA-RAC3-2024-7740',
                'status' => 'Active',
                'notes' => 'Verified by Operations Manager.',
            ],
            [
                'user_id' => $eduardoId,
                'certificate_expiry' => $today->copy()->addMonths(17)->toDateString(),
                'specialties' => [2, 3, 5],
                'cert_name' => 'TESDA National Certificate II - Inverter Diagnostics',
                'cert_no' => 'TESDA-INV2-2023-6621',
                'status' => 'Active',
                'notes' => 'Verified by Operations Manager.',
            ],
            [
                'user_id' => $jomarId,
                'certificate_expiry' => $today->copy()->addMonths(12)->toDateString(),
                'specialties' => [1, 2, 3],
                'cert_name' => 'TESDA National Certificate II - RAC Installation',
                'cert_no' => 'TESDA-RAC2-2024-9014',
                'status' => 'Active',
                'notes' => 'Verified by Operations Manager.',
            ],
            [
                'user_id' => $nestorId,
                // Within 45-day renewal lead window
                'certificate_expiry' => $today->copy()->addDays(38)->toDateString(),
                'specialties' => [3, 4, 5],
                'cert_name' => 'TESDA National Certificate II - Chemical Maintenance',
                'cert_no' => 'TESDA-CM2-2024-4482',
                'status' => 'Active',
                'notes' => 'Approaching 45-day renewal reminder window.',
            ],
        ];

        foreach ($technicians as $t) {
            if (! DB::table('users')->where('user_id', $t['user_id'])->exists()) {
                continue;
            }

            DB::table('technician_details')->updateOrInsert(
                ['user_id' => $t['user_id']],
                ['certificate_expiry' => $t['certificate_expiry']]
            );

            foreach ($t['specialties'] as $specId) {
                DB::table('technician_specialty')->updateOrInsert(
                    ['user_id' => $t['user_id'], 'specialty_id' => $specId],
                    ['user_id' => $t['user_id'], 'specialty_id' => $specId]
                );
            }

            if (Schema::hasTable('technician_certifications')) {
                DB::table('technician_certifications')->updateOrInsert(
                    ['certificate_number' => $t['cert_no']],
                    [
                        'user_id' => $t['user_id'],
                        'certification_name' => $t['cert_name'],
                        'issuing_body' => 'TESDA',
                        'certificate_number' => $t['cert_no'],
                        'issued_date' => Carbon::parse($t['certificate_expiry'])->subYears(3)->toDateString(),
                        'expiry_date' => $t['certificate_expiry'],
                        'renewal_lead_days' => 45,
                        'status' => $t['status'],
                        'notes' => $t['notes'],
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]
                );
            }
        }

        // -------------------------------------------------------------
        // 3. Technician Teams (5 Active Squads pairing all 10 Technicians)
        // -------------------------------------------------------------
        $teamsDefinition = [
            [
                'team_name' => 'Team 1',
                'leader_id' => $headTechId,
                'member_id' => $daniloId,
                'description' => 'Specializes in cooling tower motor overhauls, chemical flush, and high-rise commercial HVAC systems.',
            ],
            [
                'team_name' => 'Team 2',
                'leader_id' => $arnelId,
                'member_id' => $markId,
                'description' => 'VRF multi-split diagnostics, precision refrigerant leak repair, and inverter motherboard testing.',
            ],
            [
                'team_name' => 'Team 3',
                'leader_id' => $rodelId,
                'member_id' => $crisantoId,
                'description' => 'Residential and commercial split-type deep chemical wash, preventive maintenance, and thermal efficiency optimization.',
            ],
            [
                'team_name' => 'Team 4',
                'leader_id' => $gilbertId,
                'member_id' => $eduardoId,
                'description' => 'Multi-zone ducting airflow balancing, condenser coil restoration, and chiller maintenance.',
            ],
            [
                'team_name' => 'Team 5',
                'leader_id' => $jomarId,
                'member_id' => $nestorId,
                'description' => 'Emergency rapid-response diagnostics, compressor replacements, and seasonal commissioning.',
            ],
        ];

        foreach ($teamsDefinition as $tDef) {
            $team = TechnicianTeam::updateOrCreate(
                ['team_name' => $tDef['team_name']],
                [
                    'leader_id' => $tDef['leader_id'],
                    'created_by' => $headTechId,
                    'status' => 'Active',
                    'description' => $tDef['description'],
                ]
            );

            TechnicianTeamMember::where('team_id', $team->team_id)->delete();
            TechnicianTeamMember::create([
                'team_id' => $team->team_id,
                'technician_id' => $tDef['leader_id'],
                'role_in_team' => 'Lead',
            ]);
            TechnicianTeamMember::create([
                'team_id' => $team->team_id,
                'technician_id' => $tDef['member_id'],
                'role_in_team' => 'Member',
            ]);
        }

        // -------------------------------------------------------------
        // 4. Technician Status Schedules (Upcoming Leave / Vacation — zero conflict with seeded bookings)
        // -------------------------------------------------------------
        if (Schema::hasTable('technician_status_schedules')) {
            $leaveStart = self::addWorkingDays($today, 9);
            $leaveEnd = self::addWorkingDays($today, 10);
            $vacStart = self::addWorkingDays($today, 11);
            $vacEnd = self::addWorkingDays($today, 13);

            $schedules = [
                [
                    'technician_id' => $gilbertId,
                    'status' => 'Leave',
                    'start_date' => $leaveStart->toDateString(),
                    'end_date' => $leaveEnd->toDateString(),
                    'reason' => 'Approved personal medical follow-up leave.',
                    'set_by' => $managerId,
                    'is_active' => true,
                ],
                [
                    'technician_id' => $nestorId,
                    'status' => 'Vacation',
                    'start_date' => $vacStart->toDateString(),
                    'end_date' => $vacEnd->toDateString(),
                    'reason' => 'Scheduled family vacation leave (pre-approved by Operations Manager).',
                    'set_by' => $managerId,
                    'is_active' => true,
                ],
            ];

            foreach ($schedules as $sched) {
                DB::table('technician_status_schedules')->updateOrInsert(
                    [
                        'technician_id' => $sched['technician_id'],
                        'status' => $sched['status'],
                        'start_date' => $sched['start_date'],
                    ],
                    array_merge($sched, [
                        'created_at' => $now,
                        'updated_at' => $now,
                    ])
                );
            }
        }

        // -------------------------------------------------------------
        // 5. Disabled Booking Dates (Upcoming company audit & non-working holiday)
        // -------------------------------------------------------------
        if (Schema::hasTable('disabled_booking_dates')) {
            $disabledDates = [
                [
                    'disabled_date' => self::addWorkingDays($today, 14)->toDateString(),
                    'reason' => 'Quarterly Warehouse Tool Calibration & Full Inventory Audit',
                    'disabled_by_user_id' => $adminId,
                ],
                [
                    'disabled_date' => self::addWorkingDays($today, 22)->toDateString(),
                    'reason' => 'Company-Wide Safety Refresher & TESDA Skills Seminar',
                    'disabled_by_user_id' => $managerId,
                ],
            ];

            foreach ($disabledDates as $dd) {
                DB::table('disabled_booking_dates')->updateOrInsert(
                    ['disabled_date' => $dd['disabled_date']],
                    array_merge($dd, [
                        'created_at' => $now,
                        'updated_at' => $now,
                    ])
                );
            }
        }
    }

    /**
     * Advance by N working days (Monday–Saturday; skips Sunday rest day).
     */
    public static function addWorkingDays(Carbon $base, int $workingDays): Carbon
    {
        $cursor = $base->copy()->startOfDay();
        $step = $workingDays >= 0 ? 1 : -1;
        $remaining = abs($workingDays);

        while ($remaining > 0) {
            $cursor->addDays($step);
            if (! $cursor->isSunday()) {
                $remaining--;
            }
        }

        if ($cursor->isSunday()) {
            $cursor->addDay();
        }

        return $cursor;
    }
}
