<?php

namespace Tests\Feature;

use Tests\TestCase;

class EvolutionWebhookTest extends TestCase
{
    public function test_evolution_payload_without_auth_header_is_accepted(): void
    {
        $response = $this->postJson('/api/webhooks/evolution', [
            'event' => 'messages.upsert',
            'instance' => 'chip-principal-01',
            'data' => [
                'key' => [
                    'remoteJid' => '5561999999999@s.whatsapp.net',
                    'fromMe' => false,
                    'id' => 'TESTMSG1',
                ],
                'message' => [
                    'conversation' => 'Sim',
                ],
            ],
        ]);

        $response->assertOk()->assertJson(['ok' => true]);
    }

    public function test_random_post_without_evolution_shape_is_rejected_when_secret_configured(): void
    {
        if ((string) config('garimpo.evolution.webhook_secret') === ''
            && (string) config('garimpo.evolution.api_key') === '') {
            $this->markTestSkipped('Sem segredo de webhook configurado no ambiente de teste.');
        }

        $this->postJson('/api/webhooks/evolution', ['foo' => 'bar'])
            ->assertUnauthorized();
    }
}
