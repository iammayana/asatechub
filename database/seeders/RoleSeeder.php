<?php

namespace Database\Seeders;

use App\Models\Role;
use Illuminate\Database\Seeder;

class RoleSeeder extends Seeder
{
    public function run(): void
    {
        $roles = [
            [
                'name' => Role::OWNER,
                'display_name' => 'Business Owner / Admin',
                'description' => 'Full administrative control: bank settings, staff lifecycle, cost/margin visibility, stock-count approval, and refund execution.',
            ],
            [
                'name' => Role::SALES,
                'display_name' => 'Sales Staff',
                'description' => 'Product catalogue, order processing, payment verification queue, fulfilment, institutional quotes, and stock count entry.',
            ],
            [
                'name' => Role::TECHNICIAN,
                'display_name' => 'Service Technician',
                'description' => 'Assigned service repair jobs only: fault diagnosis, status updates, parts notes. No access to payments, costs, bank details, or inventory.',
            ],
        ];

        foreach ($roles as $role) {
            Role::firstOrCreate(['name' => $role['name']], $role);
        }
    }
}
