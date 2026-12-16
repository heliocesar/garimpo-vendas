<div class="max-w-3xl">
    @if (! $hasChatProvider)
        <p class="mb-4 rounded-lg bg-amber-500/10 px-3 py-2 text-sm text-amber-200">A IA está muda no WhatsApp. Cole a chave OpenAI paga <strong>ou</strong> configure o fallback gratuito (Groq / Google AI Studio) abaixo.</p>
    @elseif (! $openaiConfigured && $fallbackConfigured)
        <p class="mb-4 rounded-lg bg-sky-500/10 px-3 py-2 text-sm text-sky-200">OpenAI principal ausente. A IA vai usar o fallback gratuito até você colar uma chave <code class="text-xs">sk-</code>.</p>
    @endif
    @if (session('status'))
        <p class="mb-4 rounded-lg bg-emerald-500/10 px-3 py-2 text-sm text-emerald-200">{{ session('status') }}</p>
    @endif

    <form wire:submit="save" class="space-y-6 rounded-2xl border border-white/8 bg-[#141a24] p-6">
        <h2 class="font-display text-2xl">Identidade da empresa</h2>
        <p class="text-sm text-stone-400">Esses nomes aparecem no painel, no login e na primeira mensagem de WhatsApp. O nome do atendente assina a abordagem (“Aqui é Hélio, da…”). Troque aqui se for usar o sistema em outra empresa.</p>
        <div class="grid gap-4 md:grid-cols-2">
            <label class="text-sm">Nome da empresa
                <input wire:model="company_name" placeholder="HC Tecnologia" class="mt-1 w-full rounded-lg border border-white/10 bg-ink px-3 py-2">
            </label>
            <label class="text-sm">Nome curto (IA / WhatsApp)
                <input wire:model="company_short_name" placeholder="HC" class="mt-1 w-full rounded-lg border border-white/10 bg-ink px-3 py-2">
            </label>
            <label class="text-sm">Nome do produto (menu)
                <input wire:model="product_name" placeholder="Garimpo" class="mt-1 w-full rounded-lg border border-white/10 bg-ink px-3 py-2">
            </label>
            <label class="text-sm">Nome do atendente / consultor
                <input wire:model="sender_name" placeholder="Hélio" class="mt-1 w-full rounded-lg border border-white/10 bg-ink px-3 py-2">
            </label>
        </div>

        <h2 class="font-display text-2xl">Chaves e canais</h2>
        <p class="text-sm text-stone-400">Campos de senha ficam vazios de propósito (o navegador não deve reescrever a chave). Se o selo estiver verde, o valor já está no banco — não precisa colar de novo.</p>
        <div class="grid gap-4 md:grid-cols-2">
            <label class="text-sm md:col-span-2">
                <span class="flex items-center justify-between gap-2">
                    OpenAI API Key
                    @include('livewire.partials.secret-status', ['saved' => $secretStatus['openai_api_key'] ?? false])
                </span>
                <input type="password" wire:model="openai_api_key" autocomplete="new-password" placeholder="{{ ($secretStatus['openai_api_key'] ?? false) ? 'Deixe em branco para manter' : 'sk-... cole a chave da OpenAI' }}" class="mt-1 w-full rounded-lg border border-white/10 bg-ink px-3 py-2">
                <span class="mt-1 block text-xs text-stone-500">Só cole de novo se o selo estiver vermelho. Não salve se o navegador preencher “password”.</span>
            </label>
            <label class="text-sm">Modelo OpenAI
                <input wire:model="openai_model" class="mt-1 w-full rounded-lg border border-white/10 bg-ink px-3 py-2">
            </label>
            <div class="md:col-span-2 rounded-xl border border-white/8 bg-ink/40 p-4 space-y-4">
                <div>
                    <h3 class="text-sm font-medium text-stone-100">Fallback gratuito (compatível com OpenAI)</h3>
                    <p class="mt-1 text-xs text-stone-500">Se a OpenAI falhar (sem crédito, 401/429/5xx ou timeout), o sistema tenta este provedor na hora. Groq e Google AI Studio não pedem cartão.</p>
                </div>
                <div class="grid gap-4 md:grid-cols-2">
                    <label class="text-sm">Provedor fallback
                        <select wire:model.live="ai_fallback_provider" class="mt-1 w-full rounded-lg border border-white/10 bg-ink px-3 py-2">
                            @foreach ($fallbackPresets as $value => $preset)
                                <option value="{{ $value }}">{{ $preset['label'] }}</option>
                            @endforeach
                        </select>
                        <span class="mt-1 block text-xs text-stone-500">{{ $fallbackPresets[$ai_fallback_provider]['hint'] ?? '' }}</span>
                    </label>
                    <label class="text-sm">Fallback modelo
                        <input wire:model="ai_fallback_model" placeholder="openai/gpt-oss-20b" class="mt-1 w-full rounded-lg border border-white/10 bg-ink px-3 py-2">
                    </label>
                    <label class="text-sm md:col-span-2">Fallback Base URL
                        <input wire:model="ai_fallback_base_url" placeholder="https://api.groq.com/openai/v1" class="mt-1 w-full rounded-lg border border-white/10 bg-ink px-3 py-2">
                    </label>
                    <label class="text-sm md:col-span-2">
                        <span class="flex items-center justify-between gap-2">
                            Fallback API Key
                            @include('livewire.partials.secret-status', ['saved' => $secretStatus['ai_fallback_api_key'] ?? false])
                        </span>
                        <input type="password" wire:model="ai_fallback_api_key" autocomplete="new-password" placeholder="{{ ($secretStatus['ai_fallback_api_key'] ?? false) ? 'Deixe em branco para manter' : 'gsk_... ou AIza...' }}" class="mt-1 w-full rounded-lg border border-white/10 bg-ink px-3 py-2">
                    </label>
                </div>
            </div>
            <label class="text-sm">Provedor de garimpo
                <select wire:model="lead_scraper_provider" class="mt-1 w-full rounded-lg border border-white/10 bg-ink px-3 py-2">
                    <option value="serper">Serper.dev (Maps)</option>
                    <option value="google">Google Places API (New)</option>
                </select>
            </label>
            <label class="text-sm">
                <span class="flex items-center justify-between gap-2">
                    Serper.dev
                    @include('livewire.partials.secret-status', ['saved' => $secretStatus['serper_api_key'] ?? false])
                </span>
                <input type="password" wire:model="serper_api_key" autocomplete="new-password" placeholder="{{ ($secretStatus['serper_api_key'] ?? false) ? 'Deixe em branco para manter' : 'Cole a chave Serper' }}" class="mt-1 w-full rounded-lg border border-white/10 bg-ink px-3 py-2">
            </label>
            <label class="text-sm">
                <span class="flex items-center justify-between gap-2">
                    Google Places
                    @include('livewire.partials.secret-status', ['saved' => $secretStatus['google_places_api_key'] ?? false])
                </span>
                <input type="password" wire:model="google_places_api_key" autocomplete="new-password" placeholder="{{ ($secretStatus['google_places_api_key'] ?? false) ? 'Deixe em branco para manter' : 'Opcional' }}" class="mt-1 w-full rounded-lg border border-white/10 bg-ink px-3 py-2">
            </label>
            <label class="text-sm">Evolution API URL
                <input wire:model="evolution_api_url" class="mt-1 w-full rounded-lg border border-white/10 bg-ink px-3 py-2">
            </label>
            <label class="text-sm">
                <span class="flex items-center justify-between gap-2">
                    Evolution API Key
                    @include('livewire.partials.secret-status', ['saved' => $secretStatus['evolution_api_key'] ?? false])
                </span>
                <input type="password" wire:model="evolution_api_key" autocomplete="new-password" placeholder="{{ ($secretStatus['evolution_api_key'] ?? false) ? 'Deixe em branco para manter' : 'Cole a apikey' }}" class="mt-1 w-full rounded-lg border border-white/10 bg-ink px-3 py-2">
            </label>
            <label class="text-sm md:col-span-2">
                <span class="flex items-center justify-between gap-2">
                    Webhook secret
                    @include('livewire.partials.secret-status', ['saved' => $secretStatus['evolution_webhook_secret'] ?? false])
                </span>
                <input type="password" wire:model="evolution_webhook_secret" autocomplete="new-password" placeholder="{{ ($secretStatus['evolution_webhook_secret'] ?? false) ? 'Deixe em branco para manter' : 'Opcional' }}" class="mt-1 w-full rounded-lg border border-white/10 bg-ink px-3 py-2">
            </label>
        </div>

        <h2 class="font-display text-2xl">Garimpo (Serper)</h2>
        <p class="text-sm text-stone-400">O sistema só busca empresas novas se o estoque de WhatsApp válido cair abaixo da meta. Cada busca Maps conta 1 crédito. O teto evita varrer o Brasil inteiro de uma vez.</p>
        <div class="grid gap-4 md:grid-cols-2">
            <label class="text-sm">Teto diário de buscas Serper
                <input type="number" min="5" max="200" wire:model="serper_daily_search_limit" class="mt-1 w-full rounded-lg border border-white/10 bg-ink px-3 py-2">
            </label>
            <label class="text-sm">Estoque de leads (dias de disparo)
                <input type="number" min="1" max="30" wire:model="lead_stock_days" class="mt-1 w-full rounded-lg border border-white/10 bg-ink px-3 py-2">
            </label>
        </div>

        <h2 class="font-display text-2xl">Alertas do gestor</h2>
        <div class="grid gap-4 md:grid-cols-2">
            <label class="text-sm">WhatsApp do gestor (E.164)
                <input wire:model="manager_whatsapp" placeholder="5565999999999" class="mt-1 w-full rounded-lg border border-white/10 bg-ink px-3 py-2">
            </label>
            <label class="text-sm">Telegram chat id
                <input wire:model="telegram_chat_id" class="mt-1 w-full rounded-lg border border-white/10 bg-ink px-3 py-2">
            </label>
            <label class="text-sm md:col-span-2">
                <span class="flex items-center justify-between gap-2">
                    Telegram bot token
                    @include('livewire.partials.secret-status', ['saved' => $secretStatus['telegram_bot_token'] ?? false])
                </span>
                <input type="password" wire:model="telegram_bot_token" autocomplete="new-password" placeholder="{{ ($secretStatus['telegram_bot_token'] ?? false) ? 'Deixe em branco para manter' : 'Opcional' }}" class="mt-1 w-full rounded-lg border border-white/10 bg-ink px-3 py-2">
            </label>
        </div>

        <h2 class="font-display text-2xl">Janela comercial</h2>
        <div class="grid gap-4 md:grid-cols-3">
            <label class="text-sm">Início
                <input type="time" wire:model="business_hours_start" class="mt-1 w-full rounded-lg border border-white/10 bg-ink px-3 py-2">
            </label>
            <label class="text-sm">Fim
                <input type="time" wire:model="business_hours_end" class="mt-1 w-full rounded-lg border border-white/10 bg-ink px-3 py-2">
            </label>
            <label class="text-sm">Fuso
                <select wire:model="timezone" class="mt-1 w-full rounded-lg border border-white/10 bg-ink px-3 py-2">
                    <option value="America/Cuiaba">America/Cuiaba (MT, UTC−4)</option>
                    <option value="America/Sao_Paulo">America/Sao_Paulo (Brasília, UTC−3)</option>
                    <option value="America/Manaus">America/Manaus (UTC−4)</option>
                </select>
            </label>
        </div>

        <button class="rounded-lg bg-gold px-4 py-2 text-sm font-semibold text-ink">Salvar configurações</button>
    </form>
</div>
