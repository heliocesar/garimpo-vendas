<?php

namespace Tests\Unit;

use App\Models\Campaign;
use App\Models\City;
use App\Models\Lead;
use App\Services\EvolutionApiService;
use App\Services\NotificationService;
use App\Services\SettingService;
use Tests\TestCase;

class NotificationServiceTest extends TestCase
{
    public function test_email_forward_alert_includes_address_and_preview_note(): void
    {
        $evolution = $this->createMock(EvolutionApiService::class);
        $evolution->expects($this->once())->method('sendText')->with(
            'chip-principal-01',
            '5561988887777',
            $this->callback(function (string $text): bool {
                return str_contains($text, 'contato@clinica.com.br')
                    && str_contains($text, 'envio por e-mail')
                    && str_contains($text, 'https://demo.example/contabil')
                    && str_contains($text, 'prévia no celular');
            }),
        );

        $settings = $this->createMock(SettingService::class);
        $settings->method('companyName')->willReturn('HC Tecnologia');
        $settings->method('telegramToken')->willReturn(null);
        $settings->method('telegramChatId')->willReturn(null);

        $service = new NotificationService($settings, $evolution);
        $lead = new Lead([
            'business_name' => 'Clínica Alfa',
            'phone_e164' => '5561999999999',
        ]);
        $lead->setRelation('city', new City(['name' => 'Cuiabá']));
        $lead->setRelation('campaign', new Campaign([
            'niche' => 'clínica',
            'demo_url' => 'https://demo.example/contabil',
        ]));

        $service->notifyEmailForward($lead, 'contato@clinica.com.br', '5561988887777');
    }
}
