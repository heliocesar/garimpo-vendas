<?php

namespace App\Services;

use App\Models\Lead;
use Carbon\Carbon;

class OutreachCopyGeneratorService
{
    /**
     * Abordagens frias sem o nome do Google Maps — só cidade, nicho e identidade white-label.
     *
     * @var list<string>
     */
    private array $templates = [
        'Olá! Sou consultor da {company_name}. Achei a empresa de vocês no Google em {city} e a pergunta é simples: vocês querem que quem pesquisa por {niche} agora encontre o WhatsApp de vocês com um clique, ou preferem continuar dependendo só de rede social?',
        '{greeting}! Aqui é {sender_name}, consultor da {company_name}. Estava analisando empresas de {niche} em {city}, achei o perfil de vocês no Google e notei que ainda não têm um site próprio. Posso te mostrar um modelo pronto do segmento de vocês?',
        'Olá, tudo bem? Sou consultor da {company_name}. Encontrei a empresa de vocês nas buscas de {niche} em {city} e vi que o contato hoje vai direto para rede social. Vocês têm interesse em colocar uma página profissional no ar em 48h para captar mais clientes no Google?',
        '{greeting}, tudo bem? Me chamo {sender_name}, sou consultor da {company_name}. Achei a empresa de vocês no Google aqui de {city} e percebi que vocês ainda não aparecem com site próprio nas pesquisas. Faz sentido eu te enviar um exemplo de como estamos fazendo para outras empresas de {niche}?',
        'Olá! Aqui é da equipe de consultoria da {company_name}. Pesquisando por {niche} em {city}, achei a empresa de vocês no Google Maps e vi que ainda estão sem página própria. Posso te mandar um modelo de demonstração sem compromisso?',
        '{greeting}! Sou {sender_name}, consultor na {company_name}. Vi o perfil da empresa de vocês no Google em {city} e notei que quem procura por {niche} na região ainda não encontra um site oficial de vocês. Vocês já pensaram em ter uma página focada em gerar agendamentos no WhatsApp?',
        'Olá! Sou consultor da {company_name}. Analisei o posicionamento da empresa de vocês em {city} e vi que vocês têm boa presença local, mas ainda sem site próprio no Google para {niche}. Posso te mostrar como entregamos uma página profissional em 48 horas?',
        '{greeting}! Aqui é {sender_name}, da {company_name}. Encontrei a empresa de vocês no Google em {city} e queria tirar uma dúvida rápida: hoje vocês captam clientes só pelo Instagram e indicação, ou já estão pensando em ter uma página própria para aparecer nas buscas de {niche}?',
    ];

    public function __construct(
        private readonly SettingService $settings,
    ) {}

    /**
     * @var list<string>
     */
    private array $followUpTemplates = [
        'Olá! Passando só para confirmar se chegou a ver minha mensagem acima — posso te mandar o modelo pronto do segmento de vocês para dar uma olhada sem compromisso?',
        'Oi, tudo bem? Só retomando aqui rapidinho: faz sentido eu te enviar um exemplo de como fica uma página profissional para o segmento de {niche}?',
        '{greeting}! Fica o recado curto: se quiser, te mando o modelo do nicho de {niche} para vocês avaliarem com calma, sem compromisso.',
        'Olá! Não quero insistir — só confirmo se a mensagem anterior chegou. Se fizer sentido, te envio um exemplo pronto de página para {niche} em {city}.',
        'Oi! Retomando só uma vez: posso te mostrar como fica uma página profissional para o segmento de vocês, só para vocês verem o formato?',
    ];

    public function generate(Lead $lead, ?Carbon $at = null): string
    {
        $lead->loadMissing(['city.state', 'campaign']);
        $campaign = $lead->campaign;

        if (filled($campaign?->custom_outreach_template)) {
            return $this->renderCampaignTemplate((string) $campaign->custom_outreach_template, $this->varsFor($lead, $at));
        }

        return $this->buildMessage([
            'city' => (string) ($lead->city?->name ?: 'sua cidade'),
            'niche' => (string) ($lead->campaign?->niche ?? 'seu serviço'),
        ], $at);
    }

    public function generateFollowUp(Lead $lead, ?Carbon $at = null): string
    {
        $lead->loadMissing(['city.state', 'campaign']);
        $vars = $this->varsFor($lead, $at);

        if (filled($lead->campaign?->custom_followup_template)) {
            return $this->renderCampaignTemplate((string) $lead->campaign->custom_followup_template, $vars);
        }

        $index = random_int(0, count($this->followUpTemplates) - 1);
        $text = $this->render($this->followUpTemplates[$index], $vars);

        return trim((string) preg_replace("/[ \t]+/", ' ', $text));
    }

    /**
     * @param  array{city: string, niche?: string}  $context
     */
    public function buildMessage(array $context, ?Carbon $at = null): string
    {
        $city = trim($context['city']) !== '' ? trim($context['city']) : 'sua cidade';
        $niche = mb_strtolower(trim((string) ($context['niche'] ?? 'seu serviço')), 'UTF-8');

        $vars = [
            'greeting' => $this->greetingFor($at),
            'city' => $city,
            'niche' => $niche !== '' ? $niche : 'seu serviço',
            'company_name' => $this->resolvedCompanyName(),
            'sender_name' => $this->resolvedSenderName(),
        ];

        $text = $this->pickUniqueCopy($this->templates, $vars);

        return trim((string) preg_replace("/[ \t]+/", ' ', $text));
    }

    public function greetingFor(?Carbon $at = null): string
    {
        $now = $at?->copy()->timezone($this->settings->timezone())
            ?? Carbon::now($this->settings->timezone());
        $hour = (int) $now->format('G');

        if ($hour < 12) {
            return 'Bom dia';
        }

        if ($hour < 18) {
            return 'Boa tarde';
        }

        return 'Boa noite';
    }

    public function spin(string $text): string
    {
        $max = 8;

        while ($max-- > 0 && preg_match('/\{([^{}]+)\}/', $text)) {
            $text = preg_replace_callback('/\{([^{}]+)\}/', function ($m) {
                if (str_contains($m[1], '|')) {
                    $options = explode('|', $m[1]);

                    return $options[array_rand($options)];
                }

                return $m[0];
            }, $text) ?? $text;
        }

        return $text;
    }

    /**
     * @param  array<string, string>  $vars
     */
    private function renderCampaignTemplate(string $template, array $vars): string
    {
        $variations = $this->splitVariations($template);

        $text = count($variations) === 1
            ? $this->render($variations[0], $vars)
            : $this->pickUniqueCopy($variations, $vars);

        $text = $this->stripMapsPlaceholders($text);

        return trim((string) preg_replace("/[ \t]+/", ' ', $text));
    }

    /**
     * @return list<string>
     */
    private function splitVariations(string $template): array
    {
        $parts = preg_split('/^\s*---\s*$/m', $template) ?: [];
        $variations = [];

        foreach ($parts as $part) {
            $trimmed = trim($part);
            if ($trimmed !== '') {
                $variations[] = $trimmed;
            }
        }

        return $variations !== [] ? $variations : [trim($template)];
    }

    /**
     * @param  array<string, string>  $vars
     */
    private function varsFor(Lead $lead, ?Carbon $at = null): array
    {
        $city = trim((string) ($lead->city?->name ?: 'sua cidade'));
        $niche = mb_strtolower(trim((string) ($lead->campaign?->niche ?? 'seu serviço')), 'UTF-8');

        return [
            'greeting' => $this->greetingFor($at),
            'city' => $city !== '' ? $city : 'sua cidade',
            'niche' => $niche !== '' ? $niche : 'seu serviço',
            'company_name' => $this->resolvedCompanyName(),
            'sender_name' => $this->resolvedSenderName(),
        ];
    }

    private function stripMapsPlaceholders(string $text): string
    {
        return str_replace(
            ['{business_name}', '{maps_name}', '{google_name}'],
            'a empresa de vocês',
            $text,
        );
    }

    /**
     * @param  list<string>  $templates
     * @param  array<string, string>  $vars
     */
    private function pickUniqueCopy(array $templates, array $vars): string
    {
        $day = Carbon::now($this->settings->timezone())->toDateString();
        $usedKey = 'garimpo:copy:used:'.$day;
        $hashKey = 'garimpo:copy:hashes:'.$day;
        $used = cache()->get($usedKey, []);
        $hashes = cache()->get($hashKey, []);

        $indices = range(0, count($templates) - 1);
        shuffle($indices);

        $preferred = [];
        $fallback = [];

        foreach ($indices as $index) {
            if (in_array($index, $used, true)) {
                $fallback[] = $index;
            } else {
                $preferred[] = $index;
            }
        }

        $text = '';
        $chosen = $preferred[0] ?? $fallback[0] ?? 0;

        foreach (array_merge($preferred, $fallback) as $index) {
            $candidate = $this->render($templates[$index], $vars);
            $hash = md5($candidate);

            if (! in_array($hash, $hashes, true)) {
                $text = $candidate;
                $chosen = $index;
                $hashes[] = $hash;
                break;
            }

            $text = $candidate;
            $chosen = $index;
        }

        $used[] = $chosen;
        cache()->put($usedKey, array_values(array_unique($used)), now()->endOfDay());
        cache()->put($hashKey, $hashes, now()->endOfDay());

        return $text;
    }

    /**
     * @param  array<string, string>  $vars
     */
    private function render(string $template, array $vars): string
    {
        $text = $this->spin($template);

        foreach ($vars as $key => $value) {
            $text = str_replace('{'.$key.'}', $value, $text);
        }

        return $text;
    }

    private function resolvedCompanyName(): string
    {
        $value = trim($this->settings->companyName());

        if ($value === '' || strcasecmp($value, 'nossa equipe') === 0) {
            return 'HC Tecnologia';
        }

        return $value;
    }

    private function resolvedSenderName(): string
    {
        $value = trim($this->settings->senderName());

        return $value !== '' ? $value : 'Consultor';
    }
}
