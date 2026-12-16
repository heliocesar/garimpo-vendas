<?php

namespace Tests\Unit;

use App\Enums\OpportunityType;
use App\Models\Campaign;
use App\Models\City;
use App\Models\Lead;
use App\Models\WhatsappInstance;
use App\Services\AiChatCompletionService;
use App\Services\AiSalesAgentService;
use App\Services\EvolutionApiService;
use App\Services\HandoffService;
use App\Services\SettingService;
use App\Services\WhatsappGuardService;
use Tests\TestCase;

class AiSalesAgentServiceTest extends TestCase
{
    public function test_custom_sales_prompt_is_injected_when_filled(): void
    {
        $service = $this->service();
        $lead = $this->lead('Venda BPO contábil por R$ 297/mês. Fecha no Pix.');
        $prompt = $service->systemPrompt($lead);

        $this->assertStringContainsString('Venda BPO contábil por R$ 297/mês', $prompt);
        $this->assertStringContainsString('Hélio', $prompt);
        $this->assertStringContainsString('HC Tecnologia', $prompt);
        $this->assertStringContainsString('contabilidade', $prompt);
        $this->assertStringContainsString('https://demo.example/contabil', $prompt);
        $this->assertStringContainsString('NUNCA ignore', $prompt);
        $this->assertStringContainsString('forward_to_email', $prompt);
        $this->assertStringContainsString('prévia rápida para facilitar no celular', $prompt);
        $this->assertStringNotContainsString('Landing Page profissional', $prompt);
    }

    public function test_default_prompt_includes_alternative_channel_rule(): void
    {
        $service = $this->service();
        $lead = $this->lead(null);
        $prompt = $service->systemPrompt($lead);

        $this->assertStringContainsString('Landing Page profissional', $prompt);
        $this->assertStringContainsString('NUNCA ignore', $prompt);
        $this->assertStringContainsString('forward_to_email', $prompt);
        $this->assertStringContainsString('prévia rápida para facilitar no celular', $prompt);
    }

    public function test_extracts_email_from_lead_message(): void
    {
        $service = $this->service();

        $this->assertSame('contato@clinica.com.br', $service->extractEmail('Pode mandar no contato@clinica.com.br, por favor?'));
        $this->assertSame('a@b.co', $service->extractEmail('Meu e-mail é a@b.co.'));
        $this->assertNull($service->extractEmail('Pode mandar no WhatsApp mesmo.'));
    }

    public function test_generate_and_send_forwards_email_from_tool(): void
    {
        $handoff = $this->handoffMock();
        $handoff->expects($this->once())->method('requestEmailForward')->with(
            $this->isInstanceOf(Lead::class),
            'contato@clinica.com.br',
        );

        $service = $this->agentWithChat($handoff, [
            'content' => 'Vou encaminhar para o e-mail. Te mando uma prévia rápida no celular.',
            'tool_calls' => [
                [
                    'function' => [
                        'name' => 'forward_to_email',
                        'arguments' => '{"email":"contato@clinica.com.br"}',
                    ],
                ],
            ],
            'provider' => 'test',
        ]);

        $service->expects($this->once())->method('sendAgentMessage');
        $service->generateAndSend($this->conversationalLead(), 'Pode mandar no e-mail?');
    }

    public function test_generate_and_send_never_ignores_email_in_the_message(): void
    {
        $handoff = $this->handoffMock();
        $handoff->expects($this->once())->method('requestEmailForward')->with(
            $this->isInstanceOf(Lead::class),
            'contato@clinica.com.br',
        );

        $service = $this->agentWithChat($handoff, [
            'content' => 'Confirmado, encaminho para esse e-mail.',
            'tool_calls' => [],
            'provider' => 'test',
        ]);

        $service->generateAndSend($this->conversationalLead(), 'Manda no contato@clinica.com.br');
    }

    private function lead(?string $customPrompt): Lead
    {
        $lead = new Lead([
            'business_name' => 'Instituto Alves LTDA',
            'original_website' => 'https://instagram.com/x',
            'opportunity_type' => OpportunityType::SocialOnly,
        ]);
        $lead->setRelation('city', new City(['name' => 'Cuiabá']));
        $lead->setRelation('campaign', new Campaign([
            'niche' => 'contabilidade',
            'demo_url' => 'https://demo.example/contabil',
            'custom_sales_prompt' => $customPrompt,
            'offer_price' => 500,
            'delivery_hours' => 48,
        ]));

        return $lead;
    }

    private function service(): AiSalesAgentService
    {
        $settings = $this->createMock(SettingService::class);
        $settings->method('companyName')->willReturn('HC Tecnologia');
        $settings->method('companyShortName')->willReturn('HC');
        $settings->method('senderName')->willReturn('Hélio');

        return new AiSalesAgentService(
            $settings,
            $this->createMock(EvolutionApiService::class),
            $this->handoffMock(),
            $this->createMock(WhatsappGuardService::class),
            $this->createMock(AiChatCompletionService::class),
        );
    }

    private function conversationalLead(): Lead
    {
        $lead = $this->lead(null);
        $lead->setRelation('whatsappInstance', new WhatsappInstance(['instance_key' => 'chip-1']));

        return $lead;
    }

    /**
     * @param  array{content: ?string, tool_calls: array<int, mixed>, provider: string}  $payload
     */
    private function agentWithChat(HandoffService $handoff, array $payload): AiSalesAgentService
    {
        $settings = $this->createMock(SettingService::class);
        $settings->method('companyName')->willReturn('HC Tecnologia');
        $settings->method('companyShortName')->willReturn('HC');
        $settings->method('senderName')->willReturn('Hélio');

        $service = $this->getMockBuilder(AiSalesAgentService::class)
            ->setConstructorArgs([
                $settings,
                $this->createMock(EvolutionApiService::class),
                $handoff,
                $this->createMock(WhatsappGuardService::class),
                $this->createMock(AiChatCompletionService::class),
            ])
            ->onlyMethods(['chat', 'sendAgentMessage'])
            ->getMock();

        $service->method('chat')->willReturn($payload);

        return $service;
    }

    private function handoffMock(): HandoffService
    {
        $handoff = $this->createMock(HandoffService::class);
        $handoff->method('normalizeEmail')->willReturnCallback(
            fn (string $email) => filter_var(strtolower(rtrim(trim($email), '.,;:')), FILTER_VALIDATE_EMAIL) ?: null
        );

        return $handoff;
    }
}
