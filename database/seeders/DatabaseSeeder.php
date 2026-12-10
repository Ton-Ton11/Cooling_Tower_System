<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            // 1. Existing roles & staff accounts (preserved as-is)
            RolesAndAccountsSeeder::class,

            // 2. Services (1..4 incl. Ocular Inspection), technician certifications/teams, leaves, disabled dates
            CatalogAndOperationsSeeder::class,

            // 3. Worker's Inventory (Power Tools, Hand Tools, Materials)
            WorkerInventorySeeder::class,

            // 4. For-Sale Inventory (Materials, Hand Tools, Power Tools, On-Hand & Order-Base Spare Parts)
            ForSaleInventorySeeder::class,

            // 5. AC Units Inventory (with multi-tier warranties) & Checklist Templates
            AcUnitsAndTemplatesSeeder::class,

            // 6. Sample Individual & B2B Customers (Zamboanga City)
            SampleCustomersSeeder::class,

            // 7. Sample Bookings across all workflow states, Checklists, Ocular Inspections, Orders, Docs, Receipts & Forecasts
            SampleBookingsAndWorkflowsSeeder::class,
        ]);
    }
}
