<?php

namespace Database\Seeders;

use App\Models\SlaPolicy;
use Illuminate\Database\Seeder;

class SlaPolicySeeder extends Seeder
{
    public function run(): void
    {
        $defaults = [
            ['name' => 'Urgent Priority SLA', 'priority' => 'urgent', 'response_time_minutes' => 15,  'resolution_time_minutes' => 240,  'warning_threshold_percent' => 75],
            ['name' => 'High Priority SLA',   'priority' => 'high',   'response_time_minutes' => 60,  'resolution_time_minutes' => 480,  'warning_threshold_percent' => 80],
            ['name' => 'Medium Priority SLA', 'priority' => 'medium', 'response_time_minutes' => 240, 'resolution_time_minutes' => 1440, 'warning_threshold_percent' => 80],
            ['name' => 'Low Priority SLA',    'priority' => 'low',    'response_time_minutes' => 480, 'resolution_time_minutes' => 4320, 'warning_threshold_percent' => 85],
        ];

        foreach ($defaults as $policy) {
            SlaPolicy::updateOrCreate(['priority' => $policy['priority']], $policy);
        }
    }
}