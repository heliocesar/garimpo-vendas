<?php

namespace Database\Seeders;

use App\Enums\CampaignStatus;
use App\Enums\TargetScope;
use App\Models\Campaign;
use Illuminate\Database\Seeder;

class CampaignSeeder extends Seeder
{
    public function run(): void
    {
        $commercial = Campaign::commercialDefaults();

        $campaigns = [
            [
                'name' => 'Clínicas de Estética — Landing Page Expressa',
                'niche' => 'clínica de estética',
                'demo_url' => 'https://demo.hctecnologia.com.br/estetica',
            ],
            [
                'name' => 'Estúdios de Pilates — Landing Page Expressa',
                'niche' => 'estúdio de pilates',
                'demo_url' => 'https://demo.hctecnologia.com.br/pilates',
            ],
            [
                'name' => 'Climatização e Ar-Condicionado — Landing Page Expressa',
                'niche' => 'climatização ar-condicionado',
                'demo_url' => 'https://demo.hctecnologia.com.br/climatizacao',
            ],
        ];

        foreach ($campaigns as $campaign) {
            Campaign::query()->updateOrCreate(
                ['name' => $campaign['name']],
                array_merge($commercial, [
                    'niche' => $campaign['niche'],
                    'target_scope' => TargetScope::Brazil,
                    'target_uf' => null,
                    'min_population' => null,
                    'offer_price' => 500.00,
                    'domain_annual_fee' => 40.00,
                    'delivery_hours' => 48,
                    'demo_url' => $campaign['demo_url'],
                    'status' => CampaignStatus::Active,
                ]),
            );
        }
    }
}
