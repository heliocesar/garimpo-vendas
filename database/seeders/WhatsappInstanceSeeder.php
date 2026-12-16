<?php

namespace Database\Seeders;

use App\Enums\InstanceStatus;
use App\Models\WhatsappInstance;
use Illuminate\Database\Seeder;

class WhatsappInstanceSeeder extends Seeder
{
    public function run(): void
    {
        WhatsappInstance::query()->updateOrCreate(
            ['instance_key' => 'chip-principal-01'],
            [
                'name' => 'Chip Principal 01 (maturado)',
                'phone_number' => null,
                'status' => InstanceStatus::Disconnected,
                'daily_cold_limit' => 20,
                'daily_total_limit' => 120,
                'cold_sent_today' => 0,
                'total_sent_today' => 0,
                'warmup_day' => 15,
                'is_warming_up' => false,
                'min_delay_seconds' => 600,
                'max_delay_seconds' => 900,
                'consecutive_failures' => 0,
            ],
        );
    }
}
