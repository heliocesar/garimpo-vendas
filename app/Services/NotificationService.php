<?php

namespace App\Services;

use App\Models\Lead;
use App\Models\WhatsappInstance;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class NotificationService
{
    public function __construct(
        private readonly SettingService $settings,
        private readonly EvolutionApiService $evolution,
    ) {}

    public function notifyManager(string $message, ?WhatsappInstance $via = null): void
    {
        $this->notifyWhatsapp($message, $via);
        $this->notifyTelegram($message);
    }

    public function notifyHandoff(Lead $lead, string $summary, ?string $whatsappOverride = null, ?string $partnerClientName = null): void
    {
        $lead->loadMissing(['city.state', 'campaign']);
        $city = $lead->city?->label() ?? '—';
        $niche = $lead->campaign?->niche ?? '—';
        $brand = $this->settings->companyName();
        $rating = $lead->rating !== null ? number_format((float) $lead->rating, 1, ',', '.') : '—';
        $reviews = (int) $lead->reviews_count;
        $opportunity = $lead->opportunity_type?->label() ?? 'Sem site';
        $demo = $lead->demo_sent_at ? 'Sim' : 'Não';
        $recurring = $lead->interested_in_recurring === true ? 'Sim' : 'Não definido';
        $partnerTag = filled($partnerClientName) ? '[Parceiro: '.trim($partnerClientName)."]\n" : '';

        $text = $partnerTag
            ."🔥 Lead qualificado — {$brand}\n"
            ."Empresa: {$lead->business_name}\n"
            ."Cidade/UF: {$city}\n"
            ."Nicho: {$niche}\n"
            ."Nota Google: {$rating} ({$reviews} avaliações)\n"
            ."Oportunidade: {$opportunity}\n"
            ."Demo enviada: {$demo}\n"
            ."Interesse na recorrência mensal: {$recurring}\n"
            ."Resumo:\n{$summary}\n"
            ."Assumir agora: {$lead->waMeUrl()}";

        $this->notifyWhatsapp($text, $lead->whatsappInstance, $whatsappOverride);
        $this->notifyTelegram($text);
    }

    public function notifyEmailForward(Lead $lead, string $email, ?string $whatsappOverride = null): void
    {
        $lead->loadMissing(['city.state', 'campaign']);
        $city = $lead->city?->label() ?? '—';
        $niche = $lead->campaign?->niche ?? '—';
        $brand = $this->settings->companyName();
        $demo = trim((string) ($lead->campaign?->demo_url ?? ''));
        $demoLine = $demo !== '' ? "Link do modelo: {$demo}\n" : '';

        $text = "📧 Lead pediu envio por e-mail — {$brand}\n"
            ."Empresa: {$lead->business_name}\n"
            ."Cidade/UF: {$city}\n"
            ."Nicho: {$niche}\n"
            ."E-mail informado: {$email}\n"
            .$demoLine
            ."Encaminhe o material para este endereço. A IA confirmou o envio no WhatsApp"
            .($demo !== '' ? ' e, se mandou o link lá, avisou que é só prévia no celular' : '')
            .".\n"
            ."Assumir agora: {$lead->waMeUrl()}";

        $this->notifyWhatsapp($text, $lead->whatsappInstance, $whatsappOverride);
        $this->notifyTelegram($text);
    }

    public function notifyCircuitBreaker(WhatsappInstance $instance, string $reason): void
    {
        $this->notifyManager(
            "⚠️ Chip pausado automaticamente ({$instance->name} / {$instance->instance_key}). Motivo: {$reason}. Verifique o painel antes de retomar os disparos.",
            $instance,
        );
    }

    private function notifyWhatsapp(string $message, ?WhatsappInstance $via = null, ?string $destinationOverride = null): void
    {
        $manager = filled($destinationOverride) ? trim($destinationOverride) : $this->settings->managerWhatsapp();
        if (! $manager) {
            return;
        }

        $instanceKey = $via?->instance_key ?: config('garimpo.evolution.default_instance');

        try {
            $this->evolution->sendText($instanceKey, $manager, $message);
        } catch (\Throwable $e) {
            Log::warning('Falha ao notificar gestor no WhatsApp: '.$e->getMessage());
        }
    }

    private function notifyTelegram(string $message): void
    {
        $token = $this->settings->telegramToken();
        $chatId = $this->settings->telegramChatId();

        if (! $token || ! $chatId) {
            return;
        }

        try {
            Http::timeout(15)->post("https://api.telegram.org/bot{$token}/sendMessage", [
                'chat_id' => $chatId,
                'text' => $message,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Falha ao notificar gestor no Telegram: '.$e->getMessage());
        }
    }
}
