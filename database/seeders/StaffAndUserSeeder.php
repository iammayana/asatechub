<?php

namespace Database\Seeders;

use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class StaffAndUserSeeder extends Seeder
{
    public function run(): void
    {
        // Production Safeguard: Never seed synthetic test accounts in staging or production
        if (! app()->environment('local', 'testing')) {
            return;
        }

        $ownerRole = Role::where('name', Role::OWNER)->firstOrFail();
        $salesRole = Role::where('name', Role::SALES)->firstOrFail();
        $techRole = Role::where('name', Role::TECHNICIAN)->firstOrFail();

        // 1. Business Owner / Admin
        User::firstOrCreate(
            ['email' => 'owner@asatechub.local'],
            [
                'name' => 'Owner ASATECHUB',
                'password' => Hash::make('Password123!'),
                'phone' => '08000000001',
                'role_id' => $ownerRole->id,
                'is_active' => true,
                'email_verified_at' => now(),
            ]
        );

        // 2. Sales Staff
        User::firstOrCreate(
            ['email' => 'sales@asatechub.local'],
            [
                'name' => 'Sales Officer ASATECHUB',
                'password' => Hash::make('Password123!'),
                'phone' => '08000000002',
                'role_id' => $salesRole->id,
                'is_active' => true,
                'email_verified_at' => now(),
            ]
        );

        // 3. Service Technician
        User::firstOrCreate(
            ['email' => 'technician@asatechub.local'],
            [
                'name' => 'Technician ASATECHUB',
                'password' => Hash::make('Password123!'),
                'phone' => '08000000003',
                'role_id' => $techRole->id,
                'is_active' => true,
                'email_verified_at' => now(),
            ]
        );

        // 4. Customer Account (role_id is null)
        $customer = User::firstOrCreate(
            ['email' => 'customer@asatechub.local'],
            [
                'name' => 'Customer ASATECHUB',
                'password' => Hash::make('Password123!'),
                'phone' => '08000000004',
                'role_id' => null, // Customer has NO staff role
                'is_active' => true,
                'email_verified_at' => now(),
            ]
        );

        // Record initial system bootstrap in append-only audit log
        $owner = User::where('email', 'owner@asatechub.local')->first();
        if ($owner && AuditLog::count() === 0) {
            AuditLog::record(
                'system.bootstrap',
                $owner,
                null,
                ['status' => 'Phase 0 foundation accounts provisioned'],
                $owner->id
            );
        }
    }
}
