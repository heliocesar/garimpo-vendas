<?php

namespace Tests\Unit;

use App\Models\Campaign;
use App\Models\Lead;
use App\Services\AiChatCompletionService;
use App\Services\HandoffService;
use App\Services\NotificationService;
use App\Services\SettingService;
use Tests\TestCase;

class HandoffServiceTest extends TestCase
{
    public function test_prefers_campaign_whatsapp_override_when_valid(): void
    {
        $service = $this->service('5561988887777');
        $lead = $this->lead(['handoff_whatsapp_override' => '5561999887766']);

        $this->assertSame('5561999887766', $service->resolveHandoffWhatsapp($lead));
    }

    public function test_falls_back_to_system_settings_when_override_is_blank(): void
    {
        $service = $this->service('5561988887777');
        $lead = $this->lead(['handoff_whatsapp_override' => null]);

        $this->assertSame('5561988887777', $service->resolveHandoffWhatsapp($lead));
    }

    public function test_falls_back_when_override_is_invalid(): void
    {
        $service = $this->service('5561988887777');
        $lead = $this->lead(['handoff_whatsapp_override' => '123']);

        $this->assertSame('5561988887777', $service->resolveHandoffWhatsapp($lead));
    }

    public function test_normalize_email_accepts_valid_addresses(): void
    {
        $service = $this->service('5561988887777');

        $this->assertSame('contato@clinica.com.br', $service->normalizeEmail(' Contato@Clinica.com.br.'));
        $this->assertNull($service->normalizeEmail('nao-e-email'));
    }

    /**
     * @param  array<string, mixed>  $campaignAttrs
     */
    private function lead(array $campaignAttrs): Lead
    {
        $lead = new Lead;
        $lead->setRelation('campaign', new Campaign($campaignAttrs));

        return $lead;
    }

    private function service(string $manager): HandoffService
    {
        $settings = $this->createMock(SettingService::class);
        $settings->method('managerWhatsapp')->willReturn($manager);

        return new HandoffService(
            $this->createMock(NotificationService::class),
            $settings,
            $this->createMock(AiChatCompletionService::class),
        );
    }
}
