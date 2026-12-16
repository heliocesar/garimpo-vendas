<div class="space-y-6">
    @if ($cityCount === 0)
        <p class="rounded-xl border border-amber-500/30 bg-amber-500/10 px-4 py-3 text-sm text-amber-100">
            Malha IBGE ainda vazia. Rode <code class="text-gold">make sync-ibge</code> (ou <code>php artisan geo:sync-ibge</code>) antes do garimpo nacional.
        </p>
    @endif

    @if (session('status'))
        <p class="rounded-lg bg-emerald-500/10 px-3 py-2 text-sm text-emerald-200">{{ session('status') }}</p>
    @endif

    <p class="text-sm text-stone-500">Reabastecer fila não varre o país. Só entra cidade do escopo da campanha, se o estoque de leads do dia estiver baixo e se ainda houver crédito Serper hoje.</p>

    <div class="flex justify-end">
        <button wire:click="{{ $showForm ? 'resetForm' : 'openCreate' }}" class="rounded-lg bg-gold px-4 py-2 text-sm font-semibold text-ink">
            {{ $showForm ? 'Fechar' : 'Nova campanha' }}
        </button>
    </div>

    @if ($showForm)
        <form wire:submit="save" class="space-y-4 rounded-2xl border border-white/8 bg-[#141a24] p-5">
            <h2 class="font-display text-xl">{{ $editingId ? 'Editar campanha' : 'Nova campanha' }}</h2>
            <div class="grid gap-4 md:grid-cols-2">
                <label class="text-sm">Nome
                    <input wire:model="name" class="mt-1 w-full rounded-lg border border-white/10 bg-ink px-3 py-2">
                </label>
                <label class="text-sm">Nicho de busca
                    <input wire:model="niche" placeholder="clínica de estética" class="mt-1 w-full rounded-lg border border-white/10 bg-ink px-3 py-2">
                </label>
                <label class="text-sm md:col-span-2">Modo de Garimpo (Filtro)
                    <select wire:model="scraper_filter_mode" class="mt-1 w-full rounded-lg border border-white/10 bg-ink px-3 py-2">
                        @foreach ($scraperFilterModes as $mode)
                            <option value="{{ $mode->value }}">{{ $mode->label() }}</option>
                        @endforeach
                    </select>
                    <span class="mt-1 block text-[11px] text-stone-500">O padrão “sem site próprio” mantém o fluxo atual de Landing Page Expressa.</span>
                    @error('scraper_filter_mode') <span class="mt-1 block text-xs text-rose-300">{{ $message }}</span> @enderror
                </label>
                <label class="text-sm">URL da demo
                    <input wire:model="demo_url" class="mt-1 w-full rounded-lg border border-white/10 bg-ink px-3 py-2">
                </label>
                <label class="text-sm">Preço da criação (R$)
                    <input wire:model="offer_price" class="mt-1 w-full rounded-lg border border-white/10 bg-ink px-3 py-2">
                </label>
                <label class="text-sm">Recorrência mensal (R$)
                    <input wire:model="monthly_recurring_fee" class="mt-1 w-full rounded-lg border border-white/10 bg-ink px-3 py-2">
                </label>
                <label class="flex items-center gap-3 text-sm md:pt-7">
                    <input type="checkbox" wire:model="recurring_is_optional" class="h-4 w-4 rounded border-white/20 bg-ink text-gold">
                    Recorrência opcional (cliente pode optar por hospedagem gratuita sem suporte mensal)
                </label>
                <label class="text-sm">Escopo geográfico
                    <select wire:model.live="target_scope" class="mt-1 w-full rounded-lg border border-white/10 bg-ink px-3 py-2">
                        <option value="brazil">Brasil inteiro</option>
                        <option value="state">Estado</option>
                        <option value="population">Cidades com população mínima</option>
                        <option value="cities">Cidades específicas</option>
                    </select>
                </label>
                @if ($target_scope === 'state')
                    <label class="text-sm">UF
                        <select wire:model="target_uf" class="mt-1 w-full rounded-lg border border-white/10 bg-ink px-3 py-2">
                            <option value="">Selecione</option>
                            @foreach ($states as $state)
                                <option value="{{ $state->uf }}">{{ $state->uf }} — {{ $state->name }}</option>
                            @endforeach
                        </select>
                    </label>
                @endif
                @if ($target_scope === 'population')
                    <label class="text-sm">População mínima
                        <input type="number" wire:model="min_population" class="mt-1 w-full rounded-lg border border-white/10 bg-ink px-3 py-2">
                    </label>
                @endif
            </div>

            @if ($target_scope === 'cities')
                <div>
                    <label class="text-sm">Buscar cidade
                        <input wire:model.live.debounce.300ms="citySearch" class="mt-1 w-full rounded-lg border border-white/10 bg-ink px-3 py-2">
                    </label>
                    <ul class="mt-2 divide-y divide-white/5 rounded-lg bg-black/20">
                        @foreach ($cityResults as $city)
                            <li>
                                <button type="button" wire:click="addCity({{ $city->id }})" class="w-full px-3 py-2 text-left text-sm hover:bg-white/5">
                                    {{ $city->label() }}
                                </button>
                            </li>
                        @endforeach
                    </ul>
                    <div class="mt-2 flex flex-wrap gap-2">
                        @foreach ($selectedCities as $city)
                            <button type="button" wire:click="removeCity({{ $city->id }})" class="rounded-full bg-gold/15 px-3 py-1 text-xs text-gold">
                                {{ $city->label() }} ×
                            </button>
                        @endforeach
                    </div>
                </div>
            @endif

            <div class="rounded-xl border border-white/8 bg-black/20">
                <button type="button" wire:click="toggleMultiNiche" class="flex w-full items-center justify-between gap-3 px-4 py-3 text-left">
                    <div>
                        <p class="text-sm font-medium text-stone-200">Modo Multi-Nicho / Operação para Terceiros (Opcional)</p>
                        <p class="mt-0.5 text-[11px] text-stone-500">Deixe vazio para usar copy, roteiro e WhatsApp padrão da agência.</p>
                    </div>
                    <span class="text-xs text-gold">{{ $showMultiNiche ? 'Recolher' : 'Expandir' }}</span>
                </button>
                @if ($showMultiNiche)
                    <div class="space-y-4 border-t border-white/8 px-4 py-4">
                        <div class="grid gap-4 md:grid-cols-2">
                            <label class="text-sm">Cliente Parceiro (Identificação interna)
                                <input wire:model="partner_client_name" placeholder="Escritório Contábil Silva" class="mt-1 w-full rounded-lg border border-white/10 bg-ink px-3 py-2">
                                <span class="mt-1 block text-[11px] text-stone-500">Opcional. Aparece no alerta de handoff como [Parceiro: …].</span>
                            </label>
                            <label class="text-sm">WhatsApp de destino do Handoff
                                <input wire:model="handoff_whatsapp_override" placeholder="5565…" class="mt-1 w-full rounded-lg border border-white/10 bg-ink px-3 py-2">
                                <span class="mt-1 block text-[11px] text-stone-500">Opcional. Se vazio, envia para o gestor padrão em Configurações.</span>
                                @error('handoff_whatsapp_override') <span class="mt-1 block text-xs text-rose-300">{{ $message }}</span> @enderror
                            </label>
                        </div>
                        <label class="block text-sm">Modelo de 1ª Abordagem Customizado
                            <textarea wire:model="custom_outreach_template" rows="5" placeholder="Olá {greeting}! Sou {sender_name} da {company_name}…" class="mt-1 w-full rounded-lg border border-white/10 bg-ink px-3 py-2"></textarea>
                            <span class="mt-1 block text-[11px] text-stone-500">Variáveis: {company_name}, {sender_name}, {city}, {niche}, {greeting}. Separe variações com --- em uma linha para evitar repetição no WhatsApp. Se vazio, usa os templates atuais de consultor.</span>
                        </label>
                        <label class="block text-sm">Modelo de Follow-up 24h Customizado
                            <textarea wire:model="custom_followup_template" rows="4" class="mt-1 w-full rounded-lg border border-white/10 bg-ink px-3 py-2"></textarea>
                            <span class="mt-1 block text-[11px] text-stone-500">Mesmas variáveis da 1ª abordagem. Se vazio, usa o follow-up padrão.</span>
                        </label>
                        <label class="block text-sm">Roteiro de Oferta e Objeções da IA
                            <textarea wire:model="custom_sales_prompt" rows="8" placeholder="Produto, dor, diferenciais, preço, pagamento, objeções e regra de fechamento…" class="mt-1 w-full rounded-lg border border-white/10 bg-ink px-3 py-2"></textarea>
                            <span class="mt-1 block text-[11px] text-stone-500">Se vazio, a IA continua usando o roteiro padrão de Landing Page Expressa.</span>
                        </label>
                    </div>
                @endif
            </div>

            <label class="block text-sm">Benefícios da recorrência
                <textarea wire:model="recurring_benefits" rows="3" class="mt-1 w-full rounded-lg border border-white/10 bg-ink px-3 py-2"></textarea>
            </label>
            <label class="block text-sm">O que está incluso na Landing Page
                <textarea wire:model="offer_inclusions" rows="3" class="mt-1 w-full rounded-lg border border-white/10 bg-ink px-3 py-2"></textarea>
            </label>
            <label class="block text-sm">Condições de pagamento
                <input wire:model="payment_terms" class="mt-1 w-full rounded-lg border border-white/10 bg-ink px-3 py-2">
            </label>
            <label class="block text-sm">Dados necessários para iniciar (onboarding)
                <textarea wire:model="onboarding_requirements" rows="3" class="mt-1 w-full rounded-lg border border-white/10 bg-ink px-3 py-2"></textarea>
            </label>

            <div class="flex gap-2">
                <button class="rounded-lg bg-gold px-4 py-2 text-sm font-semibold text-ink">Salvar campanha</button>
                <button type="button" wire:click="resetForm" class="rounded-lg border border-white/10 px-4 py-2 text-sm">Cancelar</button>
            </div>
        </form>
    @endif

    <div class="grid gap-4">
        @foreach ($campaigns as $campaign)
            @php
                $total = $campaign->campaign_cities_count;
                $done = $campaign->campaignCities->filter(fn ($row) => $row->status === \App\Enums\CampaignCityStatus::Completed)->count();
                $pct = $total ? (int) round(($done / $total) * 100) : 0;
            @endphp
            <article class="rounded-2xl border border-white/8 bg-[#141a24] p-5">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h3 class="font-display text-2xl">{{ $campaign->name }}</h3>
                        <p class="text-sm text-stone-400">{{ $campaign->niche }} · {{ $campaign->target_scope->label() }}</p>
                        <div class="mt-2 flex flex-wrap items-center gap-1.5">
                            <span class="rounded-full border border-white/10 bg-white/5 px-2.5 py-0.5 text-[11px] text-stone-300">{{ $campaign->scraperFilterMode()->badge() }}</span>
                            @if (filled($campaign->partner_client_name))
                                <span class="rounded-full border border-sky-400/20 bg-sky-500/10 px-2.5 py-0.5 text-[11px] text-sky-200">Parceiro: {{ $campaign->partner_client_name }}</span>
                            @endif
                            <span class="rounded-full border border-gold/25 bg-gold/10 px-2.5 py-0.5 text-xs text-gold">{{ $campaign->priceBadge() }}</span>
                            @if ($campaign->recurring_is_optional)
                                <span class="text-[11px] text-stone-500">recorrência opcional</span>
                            @endif
                        </div>
                    </div>
                    <span class="text-xs text-stone-500">{{ $campaign->status->label() }} · {{ $campaign->leads_count }} leads</span>
                </div>
                <div class="mt-4 h-2 overflow-hidden rounded-full bg-white/5">
                    <div class="h-full bg-gold" style="width: {{ $pct }}%"></div>
                </div>
                <p class="mt-1 text-xs text-stone-500">{{ $done }}/{{ $campaign->campaign_cities_count }} cidades varridas</p>
                <div class="mt-4 flex flex-wrap gap-2">
                    <button wire:click="startScrape({{ $campaign->id }})" class="rounded-lg bg-gold px-3 py-1.5 text-xs font-semibold text-ink">Reabastecer fila</button>
                    <button wire:click="edit({{ $campaign->id }})" class="rounded-lg border border-white/10 px-3 py-1.5 text-xs">Editar oferta</button>
                    <button wire:click="toggle({{ $campaign->id }})" class="rounded-lg border border-white/10 px-3 py-1.5 text-xs">
                        {{ $campaign->status->value === 'active' ? 'Pausar' : 'Ativar' }}
                    </button>
                </div>
            </article>
        @endforeach
    </div>
</div>
