<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class ExampleDataSeeder extends Seeder
{
    /**
     * Backward-compatible entry point delegating to the modular operational seeders.
     * Existing roles and staff accounts remain managed by RolesAndAccountsSeeder.
     */
    public function run(): void
    {
        $this->call([
            CatalogAndOperationsSeeder::class,
            AcUnitsAndTemplatesSeeder::class,
            SampleCustomersSeeder::class,
            SampleBookingsAndWorkflowsSeeder::class,
        ]);
    }
}
