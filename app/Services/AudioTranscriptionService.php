<?php

namespace App\Services;

use App\Models\WhatsappInstance;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class AudioTranscriptionService
{
    public function __construct(
        private readonly SettingService $settings,
        private readonly EvolutionApiService $evolution,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public function transcribeWhatsappAudio(array $payload, WhatsappInstance $instance): ?string
    {
        $path = $this->downloadToTemp($payload, $instance);

        if ($path === null) {
            return null;
        }

        try {
            return $this->transcribeFile($path);
        } finally {
            if (is_file($path)) {
                @unlink($path);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function downloadToTemp(array $payload, WhatsappInstance $instance): ?string
    {
        try {
            $response = $this->evolution->client()->timeout(60)->post(
                '/chat/getBase64FromMediaMessage/'.$instance->instance_key,
                [
                    'message' => $payload,
                    'convertToMp3' => true,
                ],
            );
        } catch (\Throwable $e) {
            Log::warning('Falha ao baixar áudio da Evolution: '.$e->getMessage());

            return null;
        }

        $base64 = (string) ($response->json('base64') ?? $response->json('data.base64') ?? '');
        if ($base64 === '') {
            Log::warning('Evolution não devolveu base64 do áudio', ['status' => $response->status()]);

            return null;
        }

        $binary = base64_decode($base64, true);
        if ($binary === false || $binary === '') {
            return null;
        }

        $dir = storage_path('app/temp');
        if (! is_dir($dir) && ! mkdir($dir, 0775, true) && ! is_dir($dir)) {
            return null;
        }

        $path = $dir.'/'.Str::uuid().'.ogg';
        file_put_contents($path, $binary);

        return $path;
    }

    private function transcribeFile(string $path): ?string
    {
        $key = $this->settings->openaiKey();
        if (! $key) {
            Log::warning('Transcrição de áudio sem chave OpenAI');

            return null;
        }

        try {
            $response = Http::timeout(90)
                ->withToken($key)
                ->attach('file', file_get_contents($path), basename($path))
                ->post('https://api.openai.com/v1/audio/transcriptions', [
                    'model' => 'whisper-1',
                    'language' => 'pt',
                ]);
        } catch (\Throwable $e) {
            Log::warning('Whisper falhou: '.$e->getMessage());

            return null;
        }

        if ($response->failed()) {
            Log::warning('Whisper HTTP '.$response->status(), ['body' => mb_substr($response->body(), 0, 300)]);

            return null;
        }

        $text = trim((string) $response->json('text'));

        return $text !== '' ? $text : null;
    }
}
