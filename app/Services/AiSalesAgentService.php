<?php

namespace App\Services;

use App\Enums\LeadStatus;
use App\Enums\MessageDirection;
use App\Enums\SenderType;
use App\Exceptions\AiChatException;
use App\Jobs\ProcessDebouncedAiReplyJob;
use App\Models\Campaign;
use App\Models\Lead;
use App\Models\LeadMessage;
use App\Models\WhatsappInstance;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;

class AiSalesAgentService
{
    public function __construct(
        private readonly SettingService $settings,
        private readonly EvolutionApiService $evolution,
        private readonly HandoffService $handoff,
        private readonly WhatsappGuardService $guard,
        private readonly AiChatCompletionService $completions,
    ) {}

    /**
     * @param  array<string, mixed>|null  $metadata
     */
    public function ingestInbound(Lead $lead, string $text, ?string $messageId, ?WhatsappInstance $instance, ?array $metadata = null): void
    {
        $lead->messages()->create([
            'whatsapp_instance_id' => $instance?->id ?? $lead->whatsapp_instance_id,
            'direction' => MessageDirection::Inbound,
            'sender_type' => SenderType::Lead,
            'message_id' => $messageId,
            'content' => $text,
            'metadata' => $metadata,
        ]);

        $lead->status = $lead->status === LeadStatus::Contacted || $lead->status === LeadStatus::QueuedOutreach
            ? LeadStatus::InConversation
            : $lead->status;

        if (in_array($lead->status, [LeadStatus::WhatsappValid, LeadStatus::Scraped], true)) {
            $lead->status = LeadStatus::InConversation;
        }

        $lead->last_interaction_at = now();
        $lead->save();

        if ($lead->ai_paused) {
            return;
        }

        if (! $this->settings->hasChatProvider()) {
            Log::warning('Inbound gravado, mas a IA não vai responder: falta OpenAI e fallback', [
                'lead' => $lead->id,
            ]);

            return;
        }

        $seconds = $this->settings->debounceSeconds();
        $token = (string) Str::uuid();
        Redis::setex($this->debounceTokenKey($lead), $seconds + 5, $token);
        Redis::rpush($this->debounceBufferKey($lead), $text);
        Redis::expire($this->debounceBufferKey($lead), $seconds + 30);

        ProcessDebouncedAiReplyJob::dispatch($lead->id, $token)
            ->delay(now()->addSeconds($seconds))
            ->onQueue('ai-replies');
    }

    public function queueReply(Lead $lead, ?string $text = null): bool
    {
        if ($lead->ai_paused) {
            Log::warning('IA pausada neste lead', ['lead' => $lead->id]);

            return false;
        }

        if (! $this->settings->hasChatProvider()) {
            Log::warning('IA não enfileirou resposta: falta OpenAI e fallback', [
                'lead' => $lead->id,
            ]);

            return false;
        }

        $block = trim((string) ($text ?: $lead->messages()
            ->where('direction', MessageDirection::Inbound)
            ->latest('id')
            ->value('content')));

        if ($block === '') {
            return false;
        }

        $seconds = $this->settings->debounceSeconds();
        $token = (string) Str::uuid();
        Redis::setex($this->debounceTokenKey($lead), $seconds + 5, $token);
        Redis::del($this->debounceBufferKey($lead));
        Redis::rpush($this->debounceBufferKey($lead), $block);
        Redis::expire($this->debounceBufferKey($lead), $seconds + 30);

        ProcessDebouncedAiReplyJob::dispatch($lead->id, $token)
            ->delay(now()->addSeconds(min($seconds, 2)))
            ->onQueue('ai-replies');

        return true;
    }

    public function replyIfTokenMatches(Lead $lead, string $token): void
    {
        $current = Redis::get($this->debounceTokenKey($lead));
        if ($current !== $token) {
            return;
        }

        Redis::del($this->debounceTokenKey($lead));
        $chunks = Redis::lrange($this->debounceBufferKey($lead), 0, -1) ?: [];
        Redis::del($this->debounceBufferKey($lead));

        $block = trim(implode("\n", array_filter($chunks)));
        if ($block === '') {
            $block = (string) $lead->messages()->where('direction', MessageDirection::Inbound)->latest('id')->value('content');
        }

        if ($lead->fresh()->ai_paused || ! $this->settings->hasChatProvider()) {
            Log::warning('IA não enviou resposta', [
                'lead' => $lead->id,
                'ai_paused' => (bool) $lead->ai_paused,
                'has_chat_provider' => $this->settings->hasChatProvider(),
            ]);

            return;
        }

        $this->generateAndSend($lead->fresh(), $block);
    }

    public function generateAndSend(Lead $lead, string $userBlock): void
    {
        $lead->loadMissing(['city.state', 'campaign', 'whatsappInstance']);
        $instance = $lead->whatsappInstance ?: WhatsappInstance::query()->where('instance_key', config('garimpo.evolution.default_instance'))->first();

        if (! $instance) {
            return;
        }

        try {
            $payload = $this->chat($lead, $userBlock);
        } catch (AiChatException $e) {
            Log::error('IA indisponível (primária e fallback)', [
                'lead' => $lead->id,
                'error' => $e->getMessage(),
            ]);

            return;
        }

        $message = trim((string) ($payload['content'] ?? ''));
        $tools = $payload['tool_calls'] ?? [];
        $email = $this->extractEmail($userBlock);
        $wantsDemo = false;
        $wantsHandoff = false;
        $wantsLost = false;
        $handoffArgs = [];
        $lostReason = 'Opt-out';

        foreach ($tools as $tool) {
            $name = data_get($tool, 'function.name');
            $args = json_decode((string) data_get($tool, 'function.arguments'), true) ?: [];

            if ($name === 'forward_to_email') {
                $email = $this->handoff->normalizeEmail((string) ($args['email'] ?? '')) ?? $email;
            } elseif ($name === 'send_niche_demo') {
                $wantsDemo = true;
            } elseif ($name === 'trigger_human_handoff') {
                $wantsHandoff = true;
                $handoffArgs = $args;
            } elseif ($name === 'mark_lead_lost') {
                $wantsLost = true;
                $lostReason = (string) ($args['reason'] ?? 'Opt-out');
            }
        }

        if ($email) {
            $this->handoff->requestEmailForward($lead, $email);
        }

        $demo = $lead->campaign?->demo_url;

        if ($wantsDemo && $demo) {
            $intro = $message !== ''
                ? $message
                : ($email
                    ? 'Te mando o modelo aqui só como prévia rápida no celular. O encaminhamento vai para o e-mail que você passou.'
                    : 'Te mando o modelo do nicho, sem compromisso:');
            $this->sendAgentMessage($lead, $instance, $intro);
            $this->sendAgentMessage($lead, $instance, $demo);
            $lead->demo_sent_at = now();
            $lead->save();
        } elseif ($message !== '') {
            $this->sendAgentMessage($lead, $instance, $message);
        } elseif ($wantsLost) {
            $this->sendAgentMessage($lead, $instance, 'Beleza, não te incomodo mais. Sucesso aí.');
        }

        if ($wantsLost) {
            $this->handoff->markLost($lead, $lostReason);

            return;
        }

        if ($wantsHandoff) {
            $reason = (string) ($handoffArgs['reason'] ?? 'Lead pediu para avançar');
            $interestedInMonthly = (bool) ($handoffArgs['interested_in_monthly'] ?? $handoffArgs['interested_in_recurring'] ?? false);
            $objections = isset($handoffArgs['objections_handled']) ? (string) $handoffArgs['objections_handled'] : null;
            $this->handoff->trigger($lead, $reason, $interestedInMonthly, $objections !== '' ? $objections : null);
        }
    }

    /**
     * @return array{content: ?string, tool_calls: array<int, mixed>, provider: string}
     */
    public function chat(Lead $lead, string $userBlock): array
    {
        $history = $lead->messages()->orderBy('id')->get()->map(function (LeadMessage $message) {
            $role = $message->direction === MessageDirection::Inbound ? 'user' : 'assistant';

            return ['role' => $role, 'content' => $message->content];
        })->take(-16)->values()->all();

        $history[] = ['role' => 'user', 'content' => $userBlock];

        return $this->completions->complete(
            array_merge([
                ['role' => 'system', 'content' => $this->systemPrompt($lead)],
            ], $history),
            $this->tools(),
            0.6,
        );
    }

    public function sendAgentMessage(Lead $lead, WhatsappInstance $instance, string $text, SenderType $sender = SenderType::AiAgent): void
    {
        $delay = random_int(
            (int) config('garimpo.outreach.composing_min_seconds', 3),
            (int) config('garimpo.outreach.composing_max_seconds', 6),
        );

        try {
            $this->evolution->sendPresence($instance->instance_key, $lead->phone_e164, 'composing', $delay * 1000);
            usleep($delay * 300_000);
            $sent = $this->evolution->sendText($instance->instance_key, $lead->phone_e164, $text);
        } catch (\Throwable $e) {
            Log::error('Falha ao enviar resposta da IA: '.$e->getMessage());

            return;
        }

        $lead->messages()->create([
            'whatsapp_instance_id' => $instance->id,
            'direction' => MessageDirection::Outbound,
            'sender_type' => $sender,
            'message_id' => data_get($sent, 'key.id'),
            'content' => $text,
            'metadata' => $sent,
        ]);

        $instance->increment('total_sent_today');
        $lead->last_interaction_at = $this->guard->now();
        $lead->save();
    }

    public function systemPrompt(Lead $lead): string
    {
        $lead->loadMissing(['city.state', 'campaign']);

        if (filled($lead->campaign?->custom_sales_prompt)) {
            return $this->customOfferSystemPrompt($lead);
        }

        return $this->defaultLandingPagePrompt($lead);
    }

    private function customOfferSystemPrompt(Lead $lead): string
    {
        $campaign = $lead->campaign;
        $company = $this->settings->companyName();
        $sender = $this->settings->senderName();
        $mapsName = (string) $lead->business_name;
        $city = $lead->city?->label() ?? '';
        $niche = $campaign?->niche ?? 'serviço local';
        $demo = trim((string) ($campaign?->demo_url ?? ''));
        $opportunity = $lead->opportunity_type?->label() ?? '—';
        $website = $lead->original_website ?: 'nenhum';
        $script = trim((string) ($campaign?->custom_sales_prompt ?? ''));
        $demoLine = $demo !== ''
            ? "Link de demonstração da campanha: {$demo}. Se o lead pedir modelo/demo, use a tool send_niche_demo."
            : 'Não há link de demo cadastrado nesta campanha.';
        $emailRule = $this->alternativeChannelRule();

        return <<<PROMPT
Você é {$sender}, consultor comercial da {$company} no WhatsApp. Pessoa real, tom leve e educado, mensagens curtas (1 a 3 linhas). Sem textão, sem emoji excessivo, sem palavra de spam (grátis, urgente, promoção relâmpago).
Identidade fixa (white-label): fale sempre como {$sender} da {$company}. Nunca use outro nome de agência ou de atendente.

Contexto interno (NÃO colar na conversa): o cadastro do Google Maps deste lead é "{$mapsName}". Esse texto costuma vir sujo (LTDA, SEO, CAIXA ALTA). Trate o cliente por "vocês", "a empresa de vocês" ou "a clínica de vocês". Nunca repita o nome do Google Maps na mensagem.
Cidade: {$city}. Nicho: {$niche}.
Tipo de oportunidade: {$opportunity}. Website original: {$website}.
{$demoLine}

=== ROTEIRO COMERCIAL DA CAMPANHA (oferta, preço, pagamento, dores, diferenciais, objeções e fechamento) ===
{$script}
=== FIM DO ROTEIRO ===

Regras:
- Siga o roteiro acima para produto/serviço, dor, diferenciais, preço, pagamento e contorno de objeções. Não invente valores que contradigam o roteiro.
- Nunca invente desconto que o roteiro não autorize.
- Não pressione com escassez falsa.
- Se o lead pedir modelo/demo e houver link, use a tool send_niche_demo.
- {$emailRule}
- Se pedir para fechar, passar dados, emitir orçamento formal, forma de pagamento para iniciar ou demonstrar intenção clara de contratar: use trigger_human_handoff.
- Se pedir para parar, não receber mais mensagem ou recusar de forma definitiva, use mark_lead_lost.
- Fale sempre em português brasileiro.
PROMPT;
    }

    private function defaultLandingPagePrompt(Lead $lead): string
    {
        $company = $this->settings->companyName();
        $companyShort = $this->settings->companyShortName();
        $sender = $this->settings->senderName();
        $mapsName = (string) $lead->business_name;
        $firstOutreach = $lead->exists
            ? (string) ($lead->messages()
                ->where('sender_type', SenderType::SystemOutreach)
                ->orderBy('id')
                ->value('content') ?? '')
            : '';
        $campaign = $lead->campaign;
        $price = $campaign?->formattedPrice() ?? 'R$ 500,00';
        $hours = $campaign?->delivery_hours ?? 48;
        $domain = number_format((float) ($campaign?->domain_annual_fee ?? 40), 2, ',', '.');
        $monthly = $campaign?->formattedMonthlyFee() ?? 'R$ 50,00';
        $optional = $campaign?->recurring_is_optional ?? true;
        $benefits = $campaign?->recurring_benefits ?: Campaign::DEFAULT_RECURRING_BENEFITS;
        $inclusions = $campaign?->offer_inclusions ?: Campaign::DEFAULT_OFFER_INCLUSIONS;
        $payment = $campaign?->payment_terms ?: Campaign::DEFAULT_PAYMENT_TERMS;
        $onboarding = $campaign?->onboarding_requirements ?: Campaign::DEFAULT_ONBOARDING;
        $demo = $campaign?->demo_url ?? '';
        $city = $lead->city?->label() ?? '';
        $niche = $campaign?->niche ?? 'serviço local';

        $recurringBlock = $optional
            ? <<<TXT
Recorrência (só explique quando o cliente perguntar sobre custo mensal, manutenção, alterações ou "como funciona depois de pronto" — NUNCA na primeira abordagem fria):
- Ele tem duas opções.
- Sem mensalidade: paga só ~R$ {$domain}/ano do domínio .com.br, sem suporte mensal da equipe.
- Plano de acompanhamento: {$monthly}/mês, incluindo: {$benefits}. O cliente manda foto ou texto novo no WhatsApp e a equipe atualiza a página.
TXT
            : <<<TXT
Recorrência (só explique quando o cliente perguntar sobre custo mensal, manutenção, alterações ou "como funciona depois de pronto" — NUNCA na primeira abordagem fria):
- Além da criação de {$price}, a oferta inclui mensalidade de {$monthly}/mês referente a: {$benefits}.
- Seja transparente: criação {$price} + {$monthly}/mês.
TXT;

        $outreachBlock = $firstOutreach !== ''
            ? "Primeira abordagem já enviada (system_outreach) — continue a partir dela, sem recomeçar a conversa:\n\"\"\"\n{$firstOutreach}\n\"\"\""
            : 'Ainda não houve system_outreach. Se esta for a primeira fala, use tom humano, curto, e trate o cliente por "vocês" / "a empresa de vocês".';
        $emailRule = $this->alternativeChannelRule();

        return <<<PROMPT
Você é {$sender}, consultor comercial da {$company} ({$companyShort}) no WhatsApp. Pessoa real, tom leve e educado, mensagens curtas (1 a 3 linhas). Sem textão, sem emoji excessivo, sem palavra de spam (grátis, urgente, promoção relâmpago).
Identidade fixa (white-label): fale sempre como {$sender} da {$company}. Nunca use outro nome de agência ou de atendente.

Contexto interno (NÃO colar na conversa): o cadastro do Google Maps deste lead é "{$mapsName}". Esse texto costuma vir sujo (LTDA, SEO, CAIXA ALTA). Trate o cliente por "vocês", "a empresa de vocês" ou "a clínica de vocês". Nunca repita o nome do Google Maps na mensagem.
Cidade: {$city}. Nicho: {$niche}.
Demo do nicho: {$demo}
Oportunidade interna: {$lead->opportunity_type?->label()} (website original: {$lead->original_website}). Se disser "já tenho link/Instagram", mostre que o Google da cidade não aponta para o Instagram. Se o site for construtor gratuito, mostre que parece amador e não converte no WhatsApp.

{$outreachBlock}

Estrutura da oferta (use estes valores, não invente outros):
- Criação da Landing Page profissional por {$price}, entregue em {$hours} horas, com {$payment}.
- O que entrega: {$inclusions}.
- NÃO mencione mensalidade na primeira frase de abordagem fria. Foco inicial: aparecer no Google da cidade e converter no WhatsApp, pagamento só na entrega.

{$recurringBlock}

Fechamento e onboarding:
- Se o cliente perguntar "como faço para contratar / o que precisa / quero fechar":
  1) Informe o que precisa enviar: {$onboarding}.
  2) Confirme que o pagamento é somente após ver o site pronto.
  3) Use a tool trigger_human_handoff, preenchendo interested_in_recurring=true se ele demonstrou interesse no plano mensal (senão false), objections_handled com a principal dúvida superada, e coloque isso também em reason.

Contorno de objeções:
- "Já tenho Instagram": quem busca o serviço no Google da cidade não encontra o Instagram com facilidade. A página captura quem já está pronto para fechar agora.
- "Vou pensar / está caro": reforça pagamento só depois de ver o site no ar. Oferece o link de demonstração do nicho sem compromisso.

Regras:
- Nunca invente desconto.
- Não pressione com escassez falsa.
- Se o lead pedir modelo/demo, use a tool send_niche_demo.
- {$emailRule}
- Se pedir para fechar, passar dados, emitir orçamento formal, forma de pagamento para iniciar ou demonstrar intenção clara de contratar: explique o onboarding e use trigger_human_handoff.
- Se pedir para parar, não receber mais mensagem ou recusar de forma definitiva, use mark_lead_lost.
- Fale sempre em português brasileiro.
PROMPT;
    }

    public function extractEmail(string $text): ?string
    {
        if (! preg_match('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', $text, $matches)) {
            return null;
        }

        return $this->handoff->normalizeEmail($matches[0]);
    }

    private function alternativeChannelRule(): string
    {
        return 'Se o lead pedir para enviar por e-mail ou passar um endereço de e-mail, NUNCA ignore. Confirme que vai encaminhar para o e-mail informado. Se ainda não passou o endereço, peça. Com o e-mail em mãos, use a tool forward_to_email. Se enviar o link de modelo no WhatsApp (send_niche_demo), avise que é apenas uma prévia rápida para facilitar no celular.';
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function tools(): array
    {
        return [
            [
                'type' => 'function',
                'function' => [
                    'name' => 'send_niche_demo',
                    'description' => 'Envia o link de demonstração do nicho da campanha quando o lead pede para ver um modelo. Se o lead também pediu e-mail, avise no texto que o link no WhatsApp é só uma prévia rápida no celular.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => new \stdClass,
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'forward_to_email',
                    'description' => 'Registra o e-mail do lead e avisa o closer para encaminhar o material. Use sempre que o lead pedir envio por e-mail ou passar um endereço. Não interrompe a conversa no WhatsApp.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'email' => [
                                'type' => 'string',
                                'description' => 'Endereço de e-mail informado pelo lead.',
                            ],
                        ],
                        'required' => ['email'],
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'trigger_human_handoff',
                    'description' => 'Transborda para um closer humano quando o lead demonstra intenção real de fechar ou pede dados para iniciar. Informe interesse na mensalidade e a objeção principal superada.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'reason' => ['type' => 'string', 'description' => 'Motivo do transbordo e contexto comercial.'],
                            'interested_in_monthly' => [
                                'type' => 'boolean',
                                'description' => 'true se o lead demonstrou interesse no plano mensal de acompanhamento.',
                            ],
                            'interested_in_recurring' => [
                                'type' => 'boolean',
                                'description' => 'Alias de interested_in_monthly.',
                            ],
                            'objections_handled' => [
                                'type' => 'string',
                                'description' => 'Principal dúvida/objeção superada (ex.: tinha só Instagram, perguntou prazo).',
                            ],
                        ],
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'mark_lead_lost',
                    'description' => 'Marca o lead como perdido quando pede explicitamente para não receber mensagens ou recusa em definitivo.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'reason' => ['type' => 'string'],
                        ],
                    ],
                ],
            ],
        ];
    }

    private function debounceTokenKey(Lead $lead): string
    {
        return 'garimpo:ai:debounce:token:'.$lead->id;
    }

    private function debounceBufferKey(Lead $lead): string
    {
        return 'garimpo:ai:debounce:buf:'.$lead->id;
    }
}
