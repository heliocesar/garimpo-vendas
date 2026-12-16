<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Models\Lead;
use App\Models\WhatsappInstance;
use App\Services\AiSalesAgentService;
use App\Services\AudioTranscriptionService;
use App\Services\HandoffService;
use App\Services\SettingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class EvolutionWebhookController extends Controller
{
    public function __invoke(
        Request $request,
        SettingService $settings,
        AiSalesAgentService $agent,
        AudioTranscriptionService $transcription,
        HandoffService $handoff,
    ): JsonResponse {
        if (! $this->isAuthorized($request, $settings)) {
            Log::warning('Webhook Evolution recusado (401)', [
                'ua' => $request->userAgent(),
                'event' => $request->input('event'),
            ]);

            return response()->json(['ok' => false], 401);
        }

        $event = strtolower((string) ($request->input('event') ?: $request->input('type') ?: ''));
        $rawData = $request->input('data', $request->all());

        if (! $this->isInboundMessageEvent($event, is_array($rawData) ? $rawData : [])) {
            return response()->json(['ok' => true, 'ignored' => $event !== '' ? $event : 'no_event']);
        }

        $payloads = $this->normalizePayloads(is_array($rawData) ? $rawData : []);
        $processed = 0;

        foreach ($payloads as $data) {
            $result = $this->processMessage($data, $request, $agent, $transcription, $handoff);
            if ($result === 'ok') {
                $processed++;
            }
        }

        return response()->json(['ok' => true, 'processed' => $processed]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function processMessage(
        array $data,
        Request $request,
        AiSalesAgentService $agent,
        AudioTranscriptionService $transcription,
        HandoffService $handoff,
    ): string {
        $key = data_get($data, 'key', []);
        $remoteJid = (string) ($key['remoteJid'] ?? data_get($data, 'remoteJid') ?? '');
        $fromMe = (bool) ($key['fromMe'] ?? data_get($data, 'fromMe') ?? false);
        $messageId = $key['id'] ?? data_get($data, 'id');

        if ($fromMe || $remoteJid === '') {
            return 'ignored';
        }

        if (str_ends_with($remoteJid, '@g.us') || str_contains($remoteJid, 'status@broadcast')) {
            return 'ignored';
        }

        $number = preg_replace('/\D+/', '', explode('@', $remoteJid)[0] ?? '') ?? '';
        if ($number === '') {
            return 'ignored';
        }

        $lead = $this->findLeadByNumber($number);

        if (! $lead) {
            Log::info('Webhook sem lead correspondente', ['jid' => $remoteJid, 'number' => $number]);

            return 'ignored';
        }

        if (is_string($messageId) && $messageId !== '' && $lead->messages()->where('message_id', $messageId)->exists()) {
            return 'duplicate';
        }

        $instanceKey = (string) ($request->input('instance') ?: $request->input('instanceName') ?: '');
        $instance = $instanceKey !== ''
            ? WhatsappInstance::query()->where('instance_key', $instanceKey)->first()
            : $lead->whatsappInstance;

        if ($this->isAudioMessage($data)) {
            return $this->processAudio($data, $lead, $instance, $agent, $transcription, $handoff, is_string($messageId) ? $messageId : null);
        }

        $text = $this->extractText($data);

        if ($text === '') {
            Log::info('Webhook Evolution sem texto', ['jid' => $remoteJid]);

            return 'ignored';
        }

        $agent->ingestInbound($lead, $text, is_string($messageId) ? $messageId : null, $instance);

        return 'ok';
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function processAudio(
        array $data,
        Lead $lead,
        ?WhatsappInstance $instance,
        AiSalesAgentService $agent,
        AudioTranscriptionService $transcription,
        HandoffService $handoff,
        ?string $messageId,
    ): string {
        $chip = $instance ?: $lead->whatsappInstance;
        $text = $chip ? $transcription->transcribeWhatsappAudio($data, $chip) : null;

        if ($text === null || $text === '') {
            $lead->ai_paused = true;
            $lead->save();
            $agent->ingestInbound(
                $lead,
                '[Áudio recebido — transcrição indisponível]',
                $messageId,
                $chip,
                ['is_audio' => true, 'transcription_failed' => true],
            );
            $handoff->trigger($lead, 'Cliente enviou áudio e a transcrição falhou — precisa de atenção humana.', false, 'áudio sem transcrição');

            return 'ok';
        }

        $agent->ingestInbound($lead, $text, $messageId, $chip, ['is_audio' => true]);

        return 'ok';
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function isAudioMessage(array $data): bool
    {
        $type = strtolower((string) (data_get($data, 'messageType') ?? ''));

        return isset($data['message']['audioMessage'])
            || str_contains($type, 'audio');
    }

    private function isAuthorized(Request $request, SettingService $settings): bool
    {
        $provided = array_values(array_filter([
            (string) $request->header('x-webhook-secret', ''),
            (string) $request->header('apikey', ''),
            (string) $request->query('token', ''),
            (string) $request->bearerToken(),
        ], fn (string $value) => $value !== ''));

        $expected = array_values(array_filter([
            $settings->webhookSecret(),
            $settings->evolutionKey(),
        ], fn (string $value) => $value !== ''));

        foreach ($provided as $value) {
            foreach ($expected as $ok) {
                if (hash_equals($ok, $value)) {
                    return true;
                }
            }
        }

        // Evolution 2.x global webhook (axios) frequentemente chega sem header de auth.
        $looksLikeEvolution = $request->filled('event')
            || $request->filled('instance')
            || $request->has('data');

        if ($provided === [] && $looksLikeEvolution) {
            return true;
        }

        return $expected === [];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function isInboundMessageEvent(string $event, array $data): bool
    {
        $normalized = str_replace(['.', '-'], '_', $event);

        if (str_contains($normalized, 'messages_upsert')
            || str_contains($normalized, 'messages_update')
            || str_contains($normalized, 'messages_set')) {
            return true;
        }

        return isset($data['key']) || isset($data[0]['key']);
    }

    /**
     * @param  array<int|string, mixed>  $rawData
     * @return list<array<string, mixed>>
     */
    private function normalizePayloads(array $rawData): array
    {
        if ($rawData === []) {
            return [];
        }

        if (isset($rawData['key']) || isset($rawData['message'])) {
            return [$rawData];
        }

        if (array_is_list($rawData)) {
            return array_values(array_filter($rawData, 'is_array'));
        }

        return [$rawData];
    }

    private function findLeadByNumber(string $number): ?Lead
    {
        $variants = $this->phoneVariants($number);

        return Lead::query()
            ->where(function ($query) use ($variants) {
                $query->whereIn('phone_e164', $variants);
                foreach ($variants as $variant) {
                    $query->orWhere('phone_raw', 'like', '%'.$variant.'%');
                }
            })
            ->first();
    }

    /**
     * @return list<string>
     */
    private function phoneVariants(string $number): array
    {
        $digits = preg_replace('/\D+/', '', $number) ?? '';
        $out = [$digits];

        if (str_starts_with($digits, '55')) {
            $national = substr($digits, 2);
            $out[] = $national;
            $out[] = '55'.$national;

            if (strlen($national) === 10) {
                $withNine = substr($national, 0, 2).'9'.substr($national, 2);
                $out[] = $withNine;
                $out[] = '55'.$withNine;
            }

            if (strlen($national) === 11 && ($national[2] ?? '') === '9') {
                $withoutNine = substr($national, 0, 2).substr($national, 3);
                $out[] = $withoutNine;
                $out[] = '55'.$withoutNine;
            }
        }

        return array_values(array_unique(array_filter($out)));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function extractText(array $data): string
    {
        $message = is_array($data['message'] ?? null) ? $data['message'] : [];

        $candidates = [
            data_get($message, 'conversation'),
            data_get($message, 'extendedTextMessage.text'),
            data_get($message, 'imageMessage.caption'),
            data_get($message, 'videoMessage.caption'),
            data_get($message, 'buttonsResponseMessage.selectedDisplayText'),
            data_get($message, 'listResponseMessage.title'),
            data_get($message, 'listResponseMessage.singleSelectReply.selectedRowId'),
            data_get($data, 'conversation'),
            data_get($data, 'messageType') === 'conversation' ? data_get($data, 'conversation') : null,
            data_get($data, 'text'),
        ];

        foreach ($candidates as $candidate) {
            if (is_string($candidate) && trim($candidate) !== '') {
                return trim($candidate);
            }
        }

        return '';
    }
}
