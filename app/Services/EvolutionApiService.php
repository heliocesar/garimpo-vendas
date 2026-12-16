<?php

namespace App\Services;

use App\Models\WhatsappInstance;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class EvolutionApiService
{
    public function __construct(
        private readonly SettingService $settings,
    ) {}

    public function client()
    {
        return Http::baseUrl($this->settings->evolutionUrl())
            ->timeout(45)
            ->acceptJson()
            ->withHeaders([
                'apikey' => $this->settings->evolutionKey(),
            ]);
    }

    public function createInstance(WhatsappInstance $instance): array
    {
        $response = $this->client()->post('/instance/create', [
            'instanceName' => $instance->instance_key,
            'qrcode' => true,
            'integration' => 'WHATSAPP-BAILEYS',
        ]);

        $json = $this->jsonOrError($response);
        $this->setInstanceWebhook($instance->instance_key);

        return $json;
    }

    /**
     * @return array<string, mixed>
     */
    public function setInstanceWebhook(string $instanceKey): array
    {
        $url = (string) config('garimpo.evolution.webhook_url', 'http://nginx/api/webhooks/evolution');

        $payload = [
            'enabled' => true,
            'url' => $url,
            'webhookByEvents' => false,
            'webhookBase64' => false,
            'events' => [
                'MESSAGES_UPSERT',
                'MESSAGES_UPDATE',
                'CONNECTION_UPDATE',
            ],
        ];

        $response = $this->client()->post('/webhook/set/'.$instanceKey, $payload);

        if ($response->failed()) {
            $response = $this->client()->post('/webhook/instance/'.$instanceKey, [
                'url' => $url,
                'enabled' => true,
                'events' => $payload['events'],
            ]);
        }

        Log::info('Webhook Evolution configurado', [
            'instance' => $instanceKey,
            'url' => $url,
            'status' => $response->status(),
        ]);

        return $this->jsonOrError($response);
    }

    public function connect(string $instanceKey): array
    {
        $response = $this->client()->get('/instance/connect/'.$instanceKey);

        return $this->jsonOrError($response);
    }

    public function connectionState(string $instanceKey): array
    {
        $response = $this->client()->get('/instance/connectionState/'.$instanceKey);

        return $this->jsonOrError($response);
    }

    public function logout(string $instanceKey): array
    {
        $response = $this->client()->delete('/instance/logout/'.$instanceKey);

        return $this->jsonOrError($response);
    }

    /**
     * @param  list<string>  $numbers
     * @return array<int, array<string, mixed>>
     */
    public function checkWhatsappNumbers(string $instanceKey, array $numbers): array
    {
        $response = $this->client()->post('/chat/whatsappNumbers/'.$instanceKey, [
            'numbers' => array_values($numbers),
        ]);

        $json = $this->jsonOrError($response);

        if (isset($json['error'])) {
            throw new \RuntimeException($json['error']);
        }

        return is_array($json) ? $json : [];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function findMessages(string $instanceKey, string $number, int $limit = 50): array
    {
        $jid = preg_replace('/\D+/', '', $number).'@s.whatsapp.net';
        $response = $this->client()->post('/chat/findMessages/'.$instanceKey, [
            'where' => [
                'key' => [
                    'remoteJid' => $jid,
                ],
            ],
            'limit' => $limit,
        ]);

        $json = $this->jsonOrError($response);
        $records = data_get($json, 'messages.records', data_get($json, 'records', []));

        return is_array($records) ? array_values($records) : [];
    }

    public function sendPresence(string $instanceKey, string $number, string $presence = 'composing', int $delayMs = 4000): array
    {
        $payload = [
            'number' => $number,
            'delay' => $delayMs,
            'presence' => $presence,
        ];

        $response = $this->client()->post('/chat/sendPresence/'.$instanceKey, $payload);

        if ($response->failed()) {
            $response = $this->client()->post('/message/sendPresence/'.$instanceKey, $payload);
        }

        return $this->jsonOrError($response);
    }

    public function sendText(string $instanceKey, string $number, string $text): array
    {
        $response = $this->client()->post('/message/sendText/'.$instanceKey, [
            'number' => $number,
            'text' => $text,
        ]);

        if ($response->failed()) {
            $response = $this->client()->post('/message/sendText/'.$instanceKey, [
                'number' => $number,
                'textMessage' => ['text' => $text],
            ]);
        }

        if (in_array($response->status(), [401, 403], true)) {
            throw new EvolutionAuthException('Evolution API recusou autenticação (HTTP '.$response->status().').', $response->status());
        }

        if ($response->failed()) {
            throw new \RuntimeException('Falha ao enviar mensagem WhatsApp: '.$response->body());
        }

        return $response->json() ?? [];
    }

    public function qrBase64(string $instanceKey): ?string
    {
        try {
            $payload = $this->connect($instanceKey);
        } catch (\Throwable $e) {
            Log::warning('QR Evolution indisponível: '.$e->getMessage());

            return null;
        }

        $base64 = data_get($payload, 'base64')
            ?? data_get($payload, 'qrcode.base64')
            ?? data_get($payload, 'qrcode.base64Qr')
            ?? data_get($payload, 'instance.qrcode.base64');

        if (! is_string($base64) || $base64 === '') {
            return null;
        }

        if (! str_starts_with($base64, 'data:')) {
            $base64 = 'data:image/png;base64,'.$base64;
        }

        return $base64;
    }

    public function isConnected(string $instanceKey): bool
    {
        try {
            $state = $this->connectionState($instanceKey);
            $status = strtolower((string) (data_get($state, 'instance.state') ?? data_get($state, 'state') ?? ''));

            return in_array($status, ['open', 'connected'], true);
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function jsonOrError(Response $response): array
    {
        if (in_array($response->status(), [401, 403], true)) {
            throw new EvolutionAuthException('Evolution API recusou autenticação (HTTP '.$response->status().').', $response->status());
        }

        if ($response->failed()) {
            Log::warning('Evolution API error', [
                'status' => $response->status(),
                'body' => mb_substr($response->body(), 0, 500),
            ]);

            return ['error' => $response->body(), 'status' => $response->status()];
        }

        $json = $response->json();

        return is_array($json) ? $json : [];
    }
}

class EvolutionAuthException extends \RuntimeException
{
    public function __construct(string $message, public readonly int $httpStatus)
    {
        parent::__construct($message);
    }
}
