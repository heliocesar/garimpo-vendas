<?php

namespace Tests\Unit;

use App\Exceptions\AiChatException;
use App\Services\AiChatCompletionService;
use App\Services\SettingService;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AiChatCompletionServiceTest extends TestCase
{
    public function test_primary_success_does_not_call_fallback(): void
    {
        Http::fake([
            'https://api.openai.com/v1/chat/completions' => Http::response($this->completionPayload('openai ok'), 200),
        ]);
        Http::preventStrayRequests();

        $result = $this->service('sk-test')->complete($this->messages());

        $this->assertSame('openai ok', $result['content']);
        $this->assertSame('openai', $result['provider']);
        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'api.openai.com'));
        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'api.groq.com'));
    }

    public function test_primary_insufficient_quota_uses_fallback(): void
    {
        Http::fake([
            'https://api.openai.com/v1/chat/completions' => Http::response([
                'error' => [
                    'code' => 'insufficient_quota',
                    'message' => 'You exceeded your current quota',
                ],
            ], 429),
            'https://api.groq.com/openai/v1/chat/completions' => Http::response($this->completionPayload('via groq'), 200),
        ]);
        Http::preventStrayRequests();

        $result = $this->service('sk-test')->complete($this->messages());

        $this->assertSame('via groq', $result['content']);
        $this->assertSame('groq', $result['provider']);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'api.openai.com'));
        Http::assertSent(fn ($request) => str_contains($request->url(), 'api.groq.com'));
    }

    public function test_missing_primary_key_goes_straight_to_fallback(): void
    {
        Http::fake([
            'https://api.groq.com/openai/v1/chat/completions' => Http::response($this->completionPayload('fallback direto'), 200),
        ]);
        Http::preventStrayRequests();

        $result = $this->service(null)->complete($this->messages());

        $this->assertSame('fallback direto', $result['content']);
        $this->assertSame('groq', $result['provider']);
        Http::assertSentCount(1);
        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'api.openai.com'));
    }

    public function test_temperature_zero_is_raised_for_groq_compatibility(): void
    {
        Http::fake([
            'https://api.groq.com/openai/v1/chat/completions' => Http::response($this->completionPayload('ok'), 200),
        ]);
        Http::preventStrayRequests();

        $this->service(null)->complete($this->messages(), [], 0.0);

        Http::assertSent(function ($request) {
            $data = $request->data();

            return (float) ($data['temperature'] ?? 0) === 0.1
                && ! array_key_exists('tools', $data);
        });
    }

    public function test_both_providers_failing_throws(): void
    {
        Http::fake([
            'https://api.openai.com/v1/chat/completions' => Http::response(['error' => ['message' => 'down']], 503),
            'https://api.groq.com/openai/v1/chat/completions' => Http::response(['error' => ['message' => 'down']], 503),
        ]);

        $this->expectException(AiChatException::class);

        $this->service('sk-test')->complete($this->messages());
    }

    private function service(?string $openaiKey, bool $withFallback = true): AiChatCompletionService
    {
        $settings = $this->createMock(SettingService::class);
        $settings->method('openaiKey')->willReturn($openaiKey);
        $settings->method('openaiModel')->willReturn('gpt-4o-mini');
        $settings->method('fallbackConfigured')->willReturn($withFallback);
        $settings->method('fallbackProvider')->willReturn('groq');
        $settings->method('fallbackBaseUrl')->willReturn('https://api.groq.com/openai/v1');
        $settings->method('fallbackApiKey')->willReturn($withFallback ? 'gsk_test' : null);
        $settings->method('fallbackModel')->willReturn('llama-3.3-70b-versatile');

        return new AiChatCompletionService($settings);
    }

    /**
     * @return list<array{role: string, content: string}>
     */
    private function messages(): array
    {
        return [['role' => 'user', 'content' => 'Oi']];
    }

    /**
     * @return array{choices: list<array{message: array{content: string, tool_calls: array<int, mixed>}}>}
     */
    private function completionPayload(string $content): array
    {
        return [
            'choices' => [
                [
                    'message' => [
                        'content' => $content,
                        'tool_calls' => [],
                    ],
                ],
            ],
        ];
    }
}
