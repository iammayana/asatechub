<?php

namespace Database\Seeders;

use App\Models\DecisionSignOff;
use Illuminate\Database\Seeder;

class DecisionSignOffSeeder extends Seeder
{
    public function run(): void
    {
        foreach (DecisionSignOff::EIGHT_DECISIONS as $key => $config) {
            DecisionSignOff::firstOrCreate(
                ['decision_key' => $key],
                [
                    'title' => $config['title'],
                    'description' => $config['description'],
                    'recommended_option' => $config['recommended'],
                    'options' => $config['options'],
                    'selected_option' => null, // Explicitly NULL until signed off by Product Owner
                    'status' => DecisionSignOff::STATUS_UNSIGNED, // Unsigned by default
                    'signed_by' => null,
                    'signed_at' => null,
                    'signoff_notes' => null,
                ]
            );
        }
    }
}
