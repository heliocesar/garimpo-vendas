<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        User::query()->updateOrCreate(
            ['email' => env('ADMIN_EMAIL', 'admin@hctecnologia.com.br')],
            [
                'name' => env('ADMIN_NAME', 'Gestor HC'),
                'password' => Hash::make(env('ADMIN_PASSWORD', 'password')),
                'email_verified_at' => now(),
            ],
        );

        $this->call([
            SystemSettingSeeder::class,
            WhatsappInstanceSeeder::class,
            CampaignSeeder::class,
        ]);
    }
}
