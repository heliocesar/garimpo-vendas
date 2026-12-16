<?php

namespace App\Services;

use App\Enums\LeadStatus;
use App\Enums\MessageDirection;
use App\Models\Lead;
use App\Models\LeadMessage;

class HandoffService
{
    public function __construct(
        private readonly NotificationService $notifications,
        private readonly SettingService $settings,
        private readonly AiChatCompletionService $completions,
    ) {}

    public function trigger(
        Lead $lead,
        string $reason = 'Intenção de fechamento',
        bool $interestedInMonthly = false,
        ?string $objectionsHandled = null,
    ): void {
        $lead->interested_in_recurring = $interestedInMonthly ?: $lead->interested_in_recurring;
        $lead->handoff_reason = $reason;
        $summary = $this->summarize($lead, $interestedInMonthly, $objectionsHandled);

        $lead->status = LeadStatus::QualifiedHandoff;
        $lead->ai_paused = true;
        $lead->handoff_summary = $summary;
        $lead->last_interaction_at = now();
        $lead->save();

        $lead->loadMissing('campaign');
        $this->notifications->notifyHandoff(
            $lead,
            $summary,
            $this->resolveHandoffWhatsapp($lead),
            filled($lead->campaign?->partner_client_name) ? trim((string) $lead->campaign->partner_client_name) : null,
        );
    }

    public function resolveHandoffWhatsapp(Lead $lead): ?string
    {
        $lead->loadMissing('campaign');
        $override = preg_replace('/\D+/', '', (string) ($lead->campaign?->handoff_whatsapp_override ?? '')) ?? '';

        if ($override !== '' && preg_match('/^55\d{10,11}$/', $override)) {
            return $override;
        }

        $manager = preg_replace('/\D+/', '', (string) ($this->settings->managerWhatsapp() ?? '')) ?? '';

        return $manager !== '' ? $manager : $this->settings->managerWhatsapp();
    }

    public function requestEmailForward(Lead $lead, string $email): void
    {
        $normalized = $this->normalizeEmail($email);

        if ($normalized === null) {
            return;
        }

        if (strcasecmp((string) $lead->contact_email, $normalized) === 0) {
            return;
        }

        $lead->contact_email = $normalized;
        $lead->save();

        $this->notifications->notifyEmailForward(
            $lead,
            $normalized,
            $this->resolveHandoffWhatsapp($lead),
        );
    }

    public function normalizeEmail(string $email): ?string
    {
        $candidate = strtolower(rtrim(trim($email), '.,;:'));

        return filter_var($candidate, FILTER_VALIDATE_EMAIL) ?: null;
    }

    public function markLost(Lead $lead, string $reason = 'Recusa explícita'): void
    {
        $lead->status = LeadStatus::Lost;
        $lead->ai_paused = true;
        $lead->handoff_reason = $reason;
        $lead->last_interaction_at = now();
        $lead->save();
    }

    public function summarize(Lead $lead, bool $interestedInMonthly = false, ?string $objectionsHandled = null): string
    {
        $messages = LeadMessage::query()
            ->where('lead_id', $lead->id)
            ->orderBy('created_at')
            ->get();

        $inbound = $messages->where('direction', MessageDirection::Inbound)->pluck('content')->filter();
        $outbound = $messages->where('direction', MessageDirection::Outbound)->pluck('content')->filter();

        $interest = $inbound->take(-4)->implode(' | ');
        $objections = $objectionsHandled ?: $this->detectObjections($inbound->implode(' '));

        $monthly = $interestedInMonthly
            ? 'Demonstrou interesse também no plano mensal ('.$lead->campaign?->formattedMonthlyFee().'/mês).'
            : 'Não ficou explícito interesse no plano mensal; closer deve confirmar.';

        $emailNote = filled($lead->contact_email)
            ? ' E-mail para encaminhamento: '.$lead->contact_email.'.'
            : '';

        $lines = [
            '1) Empresa '.$lead->business_name.' ('.$lead->city?->label().') no nicho '.$lead->campaign?->niche.'.',
            '2) Últimas falas do lead: '.($interest !== '' ? $interest : 'ainda poucas mensagens, mas pediu continuidade comercial.').$emailNote,
            '3) Objeções/contexto: '.($objections ?: 'nenhuma objeção forte; sinal de avanço para fechamento.').' Motivo do transbordo: '.($lead->handoff_reason ?: 'intenção de contratar').' '.$monthly,
        ];

        if ($this->settings->hasChatProvider()) {
            $ai = $this->aiSummary($lead, $messages, $interestedInMonthly);
            if ($ai) {
                return $ai."\nPlano mensal: ".$monthly;
            }
        }

        unset($outbound);

        return implode("\n", $lines);
    }

    private function detectObjections(string $text): string
    {
        $text = mb_strtolower($text);
        $found = [];

        if (str_contains($text, 'instagram')) {
            $found[] = 'já tem Instagram';
        }
        if (preg_match('/caro|preço|pensar|depois/u', $text)) {
            $found[] = 'preço/adiar';
        }
        if (preg_match('/site|página|pagina/u', $text)) {
            $found[] = 'falou de site';
        }

        return implode(', ', $found);
    }

    private function aiSummary(Lead $lead, $messages, bool $interestedInMonthly = false): ?string
    {
        try {
            $transcript = $messages->map(function (LeadMessage $m) {
                $who = $m->direction === MessageDirection::Inbound ? 'Lead' : 'HC';

                return $who.': '.$m->content;
            })->implode("\n");

            $monthlyFlag = $interestedInMonthly ? 'sim' : 'não explícito';

            $result = $this->completions->complete([
                [
                    'role' => 'system',
                    'content' => 'Resuma a conversa de WhatsApp em exatamente 3 tópicos curtos (1, 2, 3) para um closer humano da '.$this->settings->companyName().'. Sem enrolação. Inclua se houve interesse no plano mensal.',
                ],
                [
                    'role' => 'user',
                    'content' => "Empresa: {$lead->business_name}\nCidade: {$lead->city?->label()}\nInteresse no plano mensal: {$monthlyFlag}\n\n{$transcript}",
                ],
            ], [], 0.2);

            return $result['content'];
        } catch (\Throwable) {
            return null;
        }
    }
}
