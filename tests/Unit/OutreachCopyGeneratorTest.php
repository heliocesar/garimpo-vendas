<?php

namespace Tests\Unit;

use App\Models\Campaign;
use App\Models\City;
use App\Models\Lead;
use App\Services\OutreachCopyGeneratorService;
use App\Services\SettingService;
use Carbon\Carbon;
use Tests\TestCase;

class OutreachCopyGeneratorTest extends TestCase
{
    public function test_spin_picks_one_variant(): void
    {
        $service = new OutreachCopyGeneratorService($this->createMock(SettingService::class));
        $text = $service->spin('{Oi|Olá} {empresa}');

        $this->assertTrue($text === 'Oi {empresa}' || $text === 'Olá {empresa}');
        $this->assertStringNotContainsString('|', $text);
    }

    public function test_never_inserts_google_maps_business_name(): void
    {
        $service = $this->makeService();
        $dirty = 'Instituto Alves - centro clínico e estética E SPA RILASSARSI';

        $text = $service->buildMessage([
            'city' => 'Cuiabá',
            'niche' => 'Clínica de Estética',
        ], Carbon::parse('2026-12-07 09:15:00', 'America/Cuiaba'));

        $this->assertStringContainsString('Cuiabá', $text);
        $this->assertStringContainsString('clínica de estética', $text);
        $this->assertStringContainsString('HC Tecnologia', $text);
        $this->assertStringContainsString('?', $text);
        $this->assertStringNotContainsString($dirty, $text);
        $this->assertStringNotContainsString('Instituto Alves', $text);
        $this->assertStringNotContainsString('RILASSARSI', $text);
        $this->assertStringNotContainsString('LTDA', $text);
        $this->assertTrue(
            str_contains($text, 'a empresa de vocês')
            || str_contains($text, 'o perfil de vocês')
            || str_contains($text, 'perfil da empresa de vocês')
            || str_contains($text, 'posicionamento da empresa de vocês')
        );
    }

    public function test_morning_and_afternoon_greetings(): void
    {
        $service = $this->makeService();

        $morning = $service->buildMessage(
            ['city' => 'Recife', 'niche' => 'estúdio de pilates'],
            Carbon::parse('2026-12-07 09:00:00', 'America/Cuiaba'),
        );
        $afternoon = $service->buildMessage(
            ['city' => 'Recife', 'niche' => 'estúdio de pilates'],
            Carbon::parse('2026-12-07 15:10:00', 'America/Cuiaba'),
        );

        $this->assertTrue(str_contains($morning, 'Bom dia') || str_starts_with($morning, 'Olá'));
        $this->assertTrue(str_contains($afternoon, 'Boa tarde') || str_starts_with($afternoon, 'Olá'));
        $this->assertStringNotContainsString('{city}', $morning);
        $this->assertStringNotContainsString('{company_name}', $afternoon);
    }

    public function test_custom_outreach_template_renders_variables_without_maps_name(): void
    {
        $service = $this->makeService();
        $lead = $this->leadWithCampaign([
            'custom_outreach_template' => '{greeting}! Aqui é {sender_name} da {company_name} em {city}. Posso falar de {niche}?',
        ]);

        $text = $service->generate($lead, Carbon::parse('2026-12-09 09:15:00', 'America/Cuiaba'));

        $this->assertStringContainsString('Bom dia', $text);
        $this->assertStringContainsString('Hélio', $text);
        $this->assertStringContainsString('HC Tecnologia', $text);
        $this->assertStringContainsString('Cuiabá', $text);
        $this->assertStringContainsString('contabilidade', $text);
        $this->assertStringNotContainsString('Instituto Alves', $text);
        $this->assertStringNotContainsString('{city}', $text);
        $this->assertStringNotContainsString('{business_name}', $text);
    }

    public function test_custom_outreach_variations_split_by_dashes(): void
    {
        $service = $this->makeService();
        $lead = $this->leadWithCampaign([
            'custom_outreach_template' => "Opção A para {niche} em {city}.\n---\nOpção B com {sender_name}.",
        ]);

        $seen = [];
        for ($i = 0; $i < 24; $i++) {
            cache()->flush();
            $seen[] = $service->generate($lead, Carbon::parse('2026-12-09 15:00:00', 'America/Cuiaba'));
        }

        $this->assertTrue(collect($seen)->contains(fn ($text) => str_contains($text, 'Opção A')));
        $this->assertTrue(collect($seen)->contains(fn ($text) => str_contains($text, 'Opção B')));
        foreach ($seen as $text) {
            $this->assertStringNotContainsString('Instituto Alves', $text);
        }
    }

    public function test_custom_followup_template_is_used_when_filled(): void
    {
        $service = $this->makeService();
        $lead = $this->leadWithCampaign([
            'custom_followup_template' => 'Retomando {niche} em {city}, {sender_name} aqui.',
        ]);

        $text = $service->generateFollowUp($lead, Carbon::parse('2026-12-09 10:00:00', 'America/Cuiaba'));

        $this->assertStringContainsString('contabilidade', $text);
        $this->assertStringContainsString('Cuiabá', $text);
        $this->assertStringContainsString('Hélio', $text);
        $this->assertStringNotContainsString('Instituto Alves', $text);
    }

    public function test_blank_custom_template_keeps_default_generator(): void
    {
        $service = $this->makeService();
        $lead = $this->leadWithCampaign(['custom_outreach_template' => null]);

        $text = $service->generate($lead, Carbon::parse('2026-12-09 09:15:00', 'America/Cuiaba'));

        $this->assertStringContainsString('Cuiabá', $text);
        $this->assertStringContainsString('contabilidade', $text);
        $this->assertStringNotContainsString('Instituto Alves', $text);
    }

    public function test_follow_up_copy_never_leaks_maps_name(): void
    {
        $service = $this->makeService();
        $lead = new Lead(['business_name' => 'Instituto Alves - centro clínico e estética E SPA RILASSARSI']);
        $city = new City(['name' => 'Planaltina']);
        $campaign = new Campaign(['niche' => 'clínica de estética']);
        $lead->setRelation('city', $city);
        $lead->setRelation('campaign', $campaign);

        $text = $service->generateFollowUp($lead, Carbon::parse('2026-12-08 10:00:00', 'America/Cuiaba'));

        $this->assertNotSame('', $text);
        $this->assertStringNotContainsString('Instituto Alves', $text);
        $this->assertStringNotContainsString('RILASSARSI', $text);
        $this->assertLessThanOrEqual(280, mb_strlen($text));
    }

    public function test_repeated_copies_never_leak_maps_name(): void
    {
        $service = $this->makeService();
        $dirty = 'CLÍNICA SORRISO ODONTOLOGIA LTDA';

        for ($i = 0; $i < 16; $i++) {
            cache()->flush();
            $text = $service->buildMessage([
                'city' => 'Planaltina',
                'niche' => 'odontologia',
            ], Carbon::parse('2026-12-07 11:10:00', 'America/Cuiaba'));

            $this->assertStringNotContainsString($dirty, $text);
            $this->assertStringNotContainsString('SORRISO', $text);
            $this->assertStringContainsString('Planaltina', $text);
            $this->assertStringContainsString('odontologia', $text);
            $this->assertDoesNotMatchRegularExpression('/\{[a-z_]+\}/', $text);
        }
    }

    /**
     * @param  array<string, mixed>  $campaignAttrs
     */
    private function leadWithCampaign(array $campaignAttrs): Lead
    {
        $lead = new Lead(['business_name' => 'Instituto Alves - centro clínico e estética E SPA RILASSARSI']);
        $city = new City(['name' => 'Cuiabá']);
        $campaign = new Campaign(array_merge([
            'niche' => 'contabilidade',
        ], $campaignAttrs));
        $lead->setRelation('city', $city);
        $lead->setRelation('campaign', $campaign);

        return $lead;
    }

    private function makeService(): OutreachCopyGeneratorService
    {
        $settings = $this->createMock(SettingService::class);
        $settings->method('companyName')->willReturn('HC Tecnologia');
        $settings->method('companyShortName')->willReturn('HC');
        $settings->method('senderName')->willReturn('Hélio');
        $settings->method('timezone')->willReturn('America/Cuiaba');

        return new OutreachCopyGeneratorService($settings);
    }
}
