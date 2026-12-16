<?php

namespace App\Services;

use App\Exceptions\AiChatException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class AiChatCompletionService
{
    private const PRIMARY_BASE_URL = 'https://api.openai.com/v1';

    private const TIMEOUT_SECONDS = 15;

    /** @var list<int> */
    private const FALLBACK_STATUSES = [401, 402, 429, 500, 502, 503];

    /** @var list<string> */
    private const FALLBACK_ERROR_CODES = [
        'insufficient_quota',
        'credit_balance_exhausted',
        'invalid_api_key',
        'rate_limit_exceeded',
    ];

    public function __construct(
        private readonly SettingService $settings,
    ) {}

    /**
     * @param  list<array<string, mixed>>  $messages
     * @param  list<array<string, mixed>>  $tools
     * @return array{content: ?string, tool_calls: array<int, mixed>, provider: string}
     */
    public function complete(array $messages, array $tools = [], float $temperature = 0.6): array
    {
        $payload = [
            'temperature' => $this->safeTemperature($temperature),
            'messages' => $messages,
        ];

        if ($tools !== []) {
            $payload['tools'] = $tools;
            $payload['tool_choice'] = 'auto';
        }

        $primaryKey = $this->settings->openaiKey();

        if (is_string($primaryKey) && $primaryKey !== '') {
            try {
                return $this->request(
                    'openai',
                    self::PRIMARY_BASE_URL,
                    $primaryKey,
                    $this->settings->openaiModel(),
                    $payload,
                );
            } catch (AiChatException $e) {
                if (! $this->shouldFallback($e)) {
                    throw $e;
                }

                Log::warning('IA primária (OpenAI) falhou; tentando fallback gratuito', [
                    'reason' => $e->getMessage(),
                    'status' => $e->status,
                    'timeout' => $e->timedOut,
                ]);
            }
        } else {
            Log::warning('IA primária (OpenAI) sem chave válida; indo direto ao fallback gratuito');
        }

        if (! $this->settings->fallbackConfigured()) {
            throw new AiChatException(
                'Nenhum provedor de IA disponível. Configure a chave OpenAI ou o fallback gratuito em Configurações.',
            );
        }

        try {
            return $this->request(
                $this->settings->fallbackProvider(),
                $this->settings->fallbackBaseUrl(),
                (string) $this->settings->fallbackApiKey(),
                $this->settings->fallbackModel(),
                $payload,
            );
        } catch (AiChatException $e) {
            if ($tools !== [] && $this->isClientError($e)) {
                Log::warning('Fallback recusou tools; repetindo só com messages', [
                    'provider' => $e->provider,
                    'status' => $e->status,
                ]);

                unset($payload['tools'], $payload['tool_choice']);

                return $this->request(
                    $this->settings->fallbackProvider(),
                    $this->settings->fallbackBaseUrl(),
                    (string) $this->settings->fallbackApiKey(),
                    $this->settings->fallbackModel(),
                    $payload,
                );
            }

            throw $e;
        }
    }

    public function safeTemperature(float $temperature): float
    {
        return $temperature <= 0.0 ? 0.1 : $temperature;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{content: ?string, tool_calls: array<int, mixed>, provider: string}
     */
    private function request(string $provider, string $baseUrl, string $apiKey, string $model, array $payload): array
    {
        $url = $this->completionsUrl($baseUrl);
        $body = array_merge($payload, ['model' => $model]);

        try {
            $response = Http::timeout(self::TIMEOUT_SECONDS)
                ->acceptJson()
                ->withToken($apiKey)
                ->post($url, $body);
        } catch (ConnectionException $e) {
            throw new AiChatException(
                'Falha de conexão/timeout com '.$provider.': '.$e->getMessage(),
                0,
                true,
                $provider,
            );
        }

        if ($response->failed()) {
            throw $this->toException($provider, $response);
        }

        $message = $response->json('choices.0.message') ?? [];

        Log::info('IA respondeu', [
            'provider' => $provider,
            'model' => $model,
        ]);

        return [
            'content' => isset($message['content']) && is_string($message['content']) ? $message['content'] : null,
            'tool_calls' => is_array($message['tool_calls'] ?? null) ? $message['tool_calls'] : [],
            'provider' => $provider,
        ];
    }

    private function completionsUrl(string $baseUrl): string
    {
        $base = rtrim($baseUrl, '/');

        if (str_ends_with($base, '/chat/completions')) {
            return $base;
        }

        return $base.'/chat/completions';
    }

    private function shouldFallback(AiChatException $e): bool
    {
        return $e->timedOut
            || in_array($e->status, self::FALLBACK_STATUSES, true)
            || in_array($e->errorCode, self::FALLBACK_ERROR_CODES, true);
    }

    private function isClientError(AiChatException $e): bool
    {
        return $e->status >= 400 && $e->status < 500 && ! in_array($e->status, [401, 402, 404, 429], true);
    }

    private function toException(string $provider, Response $response): AiChatException
    {
        $code = (string) $response->json('error.code');
        $error = (string) ($response->json('error.message') ?: $response->body());

        return new AiChatException(
            sprintf('Provedor %s HTTP %d%s: %s', $provider, $response->status(), $code !== '' ? " ({$code})" : '', mb_substr($error, 0, 300)),
            $response->status(),
            false,
            $provider,
            $code,
        );
    }
}
