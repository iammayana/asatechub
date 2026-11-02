<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database with Phase 0 foundation data.
     */
    public function run(): void
    {
        $this->call([
            RoleSeeder::class,
            CategorySeeder::class,
            LaunchSettingSeeder::class,
            DecisionSignOffSeeder::class,
        ]);

        // Demo accounts & products only provisioned in local development and automated test environments
        if (app()->environment('local', 'testing')) {
            $this->call([
                StaffAndUserSeeder::class,
                ProductSeeder::class,
            ]);
        }
    }
}
