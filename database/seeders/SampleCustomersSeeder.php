<?php

namespace Database\Seeders;

use App\Models\User;
use App\Services\BusinessVerificationService;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

class SampleCustomersSeeder extends Seeder
{
    /**
     * Seed realistic sample Individual & Business (B2B) customers located within
     * Zamboanga City so every booking, verification, and order workflow can be tested.
     * Existing roles, staff accounts, and user-created accounts are never deleted.
     */
    public function run(): void
    {
        $now = now();
        $passwordHash = Hash::make('password');

        $manager = User::where('email', 'manager.maria@coolingtower.com')->first();
        $managerId = $manager?->user_id ?? 2;

        $hasBusinessCols = Schema::hasColumn('users', 'account_type');
        $hasResubCols = Schema::hasColumn('users', 'resubmission_attempts');
        $hasInvalidFieldsCol = Schema::hasColumn('users', 'verification_invalid_fields');
        $hasGeoAckCol = Schema::hasColumn('users', 'geospatial_alert_acknowledged_at');

        // -------------------------------------------------------------
        // 1. Sample Customers (8 Individual + 4 Business/Corporate)
        // -------------------------------------------------------------
        $customers = [
            // Existing demo individual customer (kept intact with Zamboanga City address)
            [
                'role_id' => 6,
                'account_type' => 'individual',
                'verification_status' => 'approved',
                'given_name' => 'Eduardo',
                'middle_name' => 'Cruz',
                'last_name' => 'Mendoza',
                'birthdate' => '1985-02-14',
                'sex' => 'Male',
                'address' => '14B Mayor Jaldon Street, Brgy. Tetuan, Zamboanga City, Zamboanga del Sur',
                'contact_number' => '09175554321',
                'email' => 'customer@coolingtower.com',
                'created_at' => Carbon::now()->subMonths(4),
                'unit_detail' => ['aircon_brand' => 'Daikin', 'aircon_type' => 'Wall-Mounted Split Type', 'unit_quantity' => 2],
            ],
            [
                'role_id' => 6,
                'account_type' => 'individual',
                'verification_status' => 'approved',
                'given_name' => 'Maricel',
                'middle_name' => 'Delgado',
                'last_name' => 'Santos',
                'birthdate' => '1991-06-19',
                'sex' => 'Female',
                'address' => '28 Governor Ramos Avenue, Brgy. Sta. Maria, Zamboanga City, Zamboanga del Sur',
                'contact_number' => '09178341122',
                'email' => 'maricel.santos@example.com',
                'created_at' => Carbon::now()->subMonths(3),
                'unit_detail' => ['aircon_brand' => 'LG', 'aircon_type' => 'Wall-Mounted Split Type', 'unit_quantity' => 2],
            ],
            [
                'role_id' => 6,
                'account_type' => 'individual',
                'verification_status' => 'approved',
                'given_name' => 'Roberto',
                'middle_name' => 'Lozano',
                'last_name' => 'Alfaro',
                'birthdate' => '1982-11-03',
                'sex' => 'Male',
                'address' => '72 Veterans Avenue Extension, Brgy. Canelar, Zamboanga City, Zamboanga del Sur',
                'contact_number' => '09176123344',
                'email' => 'roberto.alfaro@example.com',
                'created_at' => Carbon::now()->subMonths(2),
                'unit_detail' => ['aircon_brand' => 'Daikin', 'aircon_type' => 'Wall-Mounted Split Type', 'unit_quantity' => 2],
            ],
            [
                'role_id' => 6,
                'account_type' => 'individual',
                'verification_status' => 'approved',
                'given_name' => 'Clarissa',
                'middle_name' => 'Tan',
                'last_name' => 'Lim',
                'birthdate' => '1989-04-27',
                'sex' => 'Female',
                'address' => '105 Maria Clara Lorenzo Lobregat Highway, Brgy. Guiwan, Zamboanga City, Zamboanga del Sur',
                'contact_number' => '09184457788',
                'email' => 'clarissa.lim@example.com',
                'created_at' => Carbon::now()->subMonths(3),
                'unit_detail' => ['aircon_brand' => 'Samsung', 'aircon_type' => 'Wall-Mounted Split Type', 'unit_quantity' => 2],
            ],
            [
                'role_id' => 6,
                'account_type' => 'individual',
                'verification_status' => 'approved',
                'given_name' => 'Dennis',
                'middle_name' => 'Paredes',
                'last_name' => 'Villanueva',
                'birthdate' => '1987-09-12',
                'sex' => 'Male',
                'address' => '41 Pasonanca Park Road, Brgy. Pasonanca, Zamboanga City, Zamboanga del Sur',
                'contact_number' => '09279914402',
                'email' => 'dennis.villanueva@example.com',
                'created_at' => Carbon::now()->subWeeks(6),
                'unit_detail' => ['aircon_brand' => 'Kolin', 'aircon_type' => 'Window Type', 'unit_quantity' => 1],
            ],
            [
                'role_id' => 6,
                'account_type' => 'individual',
                'verification_status' => 'approved',
                'given_name' => 'Angela',
                'middle_name' => 'Reyes',
                'last_name' => 'Bautista',
                'birthdate' => '1994-01-08',
                'sex' => 'Female',
                'address' => '19 Sunshine Village, Brgy. Putik, Zamboanga City, Zamboanga del Sur',
                'contact_number' => '09172238891',
                'email' => 'angela.bautista@example.com',
                'created_at' => Carbon::now()->subMonths(2),
                'unit_detail' => ['aircon_brand' => 'Carrier', 'aircon_type' => 'Wall-Mounted Split Type', 'unit_quantity' => 1],
            ],
            [
                'role_id' => 6,
                'account_type' => 'individual',
                'verification_status' => 'approved',
                'given_name' => 'Farhana',
                'middle_name' => 'Mendoza',
                'last_name' => 'Hassan',
                'birthdate' => '1990-08-22',
                'sex' => 'Female',
                'address' => '54 R.T. Lim Boulevard, Brgy. Baliwasan, Zamboanga City, Zamboanga del Sur',
                'contact_number' => '09195523309',
                'email' => 'farhana.hassan@example.com',
                'created_at' => Carbon::now()->subWeeks(5),
                'unit_detail' => ['aircon_brand' => 'Panasonic', 'aircon_type' => 'Wall-Mounted Split Type', 'unit_quantity' => 1],
            ],
            [
                'role_id' => 6,
                'account_type' => 'individual',
                'verification_status' => 'approved',
                'given_name' => 'Jericho',
                'middle_name' => 'Salazar',
                'last_name' => 'Enriquez',
                'birthdate' => '1986-12-05',
                'sex' => 'Male',
                'address' => '88 Tumaga-Lunzuran Road, Brgy. Tumaga, Zamboanga City, Zamboanga del Sur',
                'contact_number' => '09286612095',
                'email' => 'jericho.enriquez@example.com',
                'created_at' => Carbon::now()->subMonths(2),
                'unit_detail' => ['aircon_brand' => 'Panasonic', 'aircon_type' => 'Wall-Mounted Split Type', 'unit_quantity' => 2],
            ],

            // 4 Business / Corporate (B2B) Customers (2 Approved, 1 Pending, 1 Rejected with Invalid Fields)
            [
                'role_id' => 6,
                'account_type' => 'business',
                'company_name' => 'Zamboanga Grand Bay Hotel Inc.',
                'representative_role' => 'Facilities & Engineering Director',
                'tin' => '214-889-301-000',
                'business_permit_path' => null,
                'verification_status' => 'approved',
                'verified_at' => Carbon::now()->subMonths(4),
                'verified_by' => $managerId,
                'given_name' => 'Victoriano',
                'middle_name' => 'C.',
                'last_name' => 'Enriquez',
                'birthdate' => '1978-05-11',
                'sex' => 'Male',
                'address' => BusinessVerificationService::composeStructuredAddress([
                    'street_house' => '88 Paseo del Mar Drive',
                    'barangay' => 'Zone IV (City Proper)',
                    'city' => 'Zamboanga City',
                    'province' => 'Zamboanga del Sur',
                    'landmark' => 'Across Fort Pilar Shrine',
                ]),
                'contact_number' => '09178015500',
                'email' => 'facilities@zamboangagrandhotel.ph',
                'created_at' => Carbon::now()->subMonths(4),
                'unit_detail' => ['aircon_brand' => 'Carrier', 'aircon_type' => 'Ceiling Cassette', 'unit_quantity' => 6],
            ],
            [
                'role_id' => 6,
                'account_type' => 'business',
                'company_name' => 'Mindanao ColdChain Logistics Corp.',
                'representative_role' => 'Operations Manager',
                'tin' => '405-712-944-000',
                'business_permit_path' => null,
                'verification_status' => 'approved',
                'verified_at' => Carbon::now()->subMonths(3),
                'verified_by' => $managerId,
                'given_name' => 'Lourdes',
                'middle_name' => 'A.',
                'last_name' => 'Navarro',
                'birthdate' => '1983-10-17',
                'sex' => 'Female',
                'address' => BusinessVerificationService::composeStructuredAddress([
                    'street_house' => 'Warehouse 4, San Jose Gusu Port Access Road',
                    'barangay' => 'San Jose Gusu',
                    'city' => 'Zamboanga City',
                    'province' => 'Zamboanga del Sur',
                    'landmark' => 'Near Zamboanga Commercial Warehouse Complex',
                ]),
                'contact_number' => '09189024411',
                'email' => 'ops@mindanaocoldchain.ph',
                'created_at' => Carbon::now()->subMonths(3),
                'unit_detail' => ['aircon_brand' => 'York', 'aircon_type' => 'Ceiling Suspended', 'unit_quantity' => 4],
            ],
            [
                'role_id' => 6,
                'account_type' => 'business',
                'company_name' => 'Pasonanca Garden Café & Roastery',
                'representative_role' => 'Managing Partner',
                'tin' => '612-304-881-000',
                'business_permit_path' => null,
                'verification_status' => 'pending',
                'verified_at' => null,
                'verified_by' => null,
                'given_name' => 'Kristine',
                'middle_name' => 'M.',
                'last_name' => 'Fabian',
                'birthdate' => '1992-03-29',
                'sex' => 'Female',
                'address' => BusinessVerificationService::composeStructuredAddress([
                    'street_house' => 'Unit 2B Upper Pasonanca Commercial Strip',
                    'barangay' => 'Pasonanca',
                    'city' => 'Zamboanga City',
                    'province' => 'Zamboanga del Sur',
                    'landmark' => 'Beside Pasonanca Tree House Entrance',
                ]),
                'contact_number' => '09174409988',
                'email' => 'admin@pasonancacafe.ph',
                'created_at' => Carbon::now()->subDays(2),
                'unit_detail' => null,
            ],
            [
                'role_id' => 6,
                'account_type' => 'business',
                'company_name' => 'Tetuan Diagnostic & Medical Clinic',
                'representative_role' => 'Medical Director',
                'tin' => '309-445-120-000',
                'business_permit_path' => null,
                'verification_status' => 'rejected',
                'verification_rejection_reason' => 'Submitted BIR TIN does not match the attached Mayor\'s Business Permit entity name. Please re-upload an updated 2026 business permit.',
                'verification_invalid_fields' => ['tin', 'business_permit'],
                'resubmission_attempts' => 1,
                'last_resubmitted_at' => Carbon::now()->subDay(),
                'verified_at' => null,
                'verified_by' => $managerId,
                'given_name' => 'Ramon',
                'middle_name' => 'G.',
                'last_name' => 'Climaco',
                'birthdate' => '1975-07-04',
                'sex' => 'Male',
                'address' => BusinessVerificationService::composeStructuredAddress([
                    'street_house' => '210 Don Alfaro Street',
                    'barangay' => 'Tetuan',
                    'city' => 'Zamboanga City',
                    'province' => 'Zamboanga del Sur',
                    'landmark' => 'Near Tetuan Parish Church',
                ]),
                'contact_number' => '09208876655',
                'email' => 'purchasing@tetuanmedclinic.ph',
                'created_at' => Carbon::now()->subDays(5),
                'unit_detail' => null,
            ],
        ];

        foreach ($customers as $c) {
            $unitDetail = $c['unit_detail'] ?? null;

            $payload = [
                'role_id' => 6,
                'given_name' => $c['given_name'],
                'middle_name' => $c['middle_name'] ?? null,
                'last_name' => $c['last_name'],
                'birthdate' => $c['birthdate'],
                'sex' => $c['sex'],
                'address' => $c['address'],
                'contact_number' => $c['contact_number'],
                'password' => $passwordHash,
                'email_verified_at' => $now,
                'is_active' => true,
                'created_at' => $c['created_at'] ?? $now,
                'updated_at' => $now,
            ];

            if ($hasGeoAckCol) {
                $payload['geospatial_alert_acknowledged_at'] = $now;
            }

            if ($hasBusinessCols) {
                $payload['account_type'] = $c['account_type'] ?? 'individual';
                $payload['company_name'] = $c['company_name'] ?? null;
                $payload['representative_role'] = $c['representative_role'] ?? null;
                $payload['tin'] = $c['tin'] ?? null;
                $payload['business_permit_path'] = $c['business_permit_path'] ?? null;
                $payload['verification_status'] = $c['verification_status'] ?? 'approved';
                $payload['verification_rejection_reason'] = $c['verification_rejection_reason'] ?? null;
                $payload['verified_at'] = $c['verified_at'] ?? null;
                $payload['verified_by'] = $c['verified_by'] ?? null;
            }

            if ($hasInvalidFieldsCol) {
                $payload['verification_invalid_fields'] = isset($c['verification_invalid_fields'])
                    ? json_encode($c['verification_invalid_fields'])
                    : null;
            }

            if ($hasResubCols) {
                $payload['resubmission_attempts'] = $c['resubmission_attempts'] ?? 0;
                $payload['last_resubmitted_at'] = $c['last_resubmitted_at'] ?? null;
            }

            DB::table('users')->updateOrInsert(
                ['email' => $c['email']],
                $payload
            );

            if ($unitDetail && Schema::hasTable('customer_unit_details')) {
                $userId = DB::table('users')->where('email', $c['email'])->value('user_id');
                if ($userId) {
                    DB::table('customer_unit_details')->updateOrInsert(
                        ['user_id' => $userId],
                        [
                            'aircon_brand' => substr($unitDetail['aircon_brand'], 0, 30),
                            'aircon_type' => substr($unitDetail['aircon_type'], 0, 30),
                            'unit_quantity' => (int) $unitDetail['unit_quantity'],
                        ]
                    );
                }
            }
        }
    }
}
