<div class="flex min-h-0 flex-1 flex-col gap-2.5">
    @if (! $aiConfigured)
        <p class="shrink-0 rounded-lg bg-amber-500/10 px-3 py-1.5 text-xs text-amber-200">A IA não consegue conversar: configure a OpenAI ou o fallback gratuito em <a href="{{ route('settings') }}" class="underline">Configurações</a>.</p>
    @endif
    @if (session('error'))
        <p class="shrink-0 rounded-lg bg-rose-500/10 px-3 py-1.5 text-xs text-rose-300">{{ session('error') }}</p>
    @endif
    @if (session('status'))
        <p class="shrink-0 rounded-lg bg-emerald-500/10 px-3 py-1.5 text-xs text-emerald-200">{{ session('status') }}</p>
    @endif

    <form class="grid shrink-0 grid-cols-2 gap-1.5 rounded-xl border border-white/8 bg-[#141a24] p-2 sm:grid-cols-3 xl:grid-cols-[minmax(0,1.4fr)_repeat(4,minmax(0,1fr))_auto]" wire:submit.prevent>
        <input wire:model.live.debounce.400ms="q" placeholder="Buscar empresa, telefone, bairro" class="min-w-0 rounded-md border border-white/10 bg-ink px-2.5 py-1.5 text-xs">
        <select wire:model.live="status" class="min-w-0 rounded-md border border-white/10 bg-ink px-2 py-1.5 text-xs">
            <option value="">Todos os status</option>
            @foreach (\App\Enums\LeadStatus::cases() as $st)
                <option value="{{ $st->value }}">{{ $st->label() }}</option>
            @endforeach
        </select>
        <select wire:model.live="campaign_id" class="min-w-0 rounded-md border border-white/10 bg-ink px-2 py-1.5 text-xs">
            <option value="">Todas as campanhas</option>
            @foreach ($campaigns as $campaign)
                <option value="{{ $campaign->id }}">{{ $campaign->name }}</option>
            @endforeach
        </select>
        <select wire:model.live="uf" class="min-w-0 rounded-md border border-white/10 bg-ink px-2 py-1.5 text-xs">
            <option value="">Todas as UFs</option>
            @foreach ($states as $state)
                <option value="{{ $state->uf }}">{{ $state->uf }}</option>
            @endforeach
        </select>
        <select wire:model.live="sort" class="min-w-0 rounded-md border border-white/10 bg-ink px-2 py-1.5 text-xs">
            <option value="recent">Mais recentes</option>
            <option value="score">Score</option>
        </select>
        <div class="col-span-2 flex gap-1 sm:col-span-1 xl:col-span-1">
            <button type="button" wire:click="$set('view', 'kanban')" class="flex-1 rounded-md border px-2 py-1.5 text-[11px] {{ $view === 'kanban' ? 'border-gold text-gold' : 'border-white/10 text-stone-400' }}">Quadro</button>
            <button type="button" wire:click="$set('view', 'list')" class="flex-1 rounded-md border px-2 py-1.5 text-[11px] {{ $view === 'list' ? 'border-gold text-gold' : 'border-white/10 text-stone-400' }}">Lista</button>
        </div>
    </form>

    @if ($view === 'kanban')
        @php
            $attention = [
                'conversa' => $kanbanTotals[\App\Enums\LeadStatus::InConversation->value] ?? 0,
                'fechar' => $kanbanTotals[\App\Enums\LeadStatus::QualifiedHandoff->value] ?? 0,
            ];
        @endphp
        <p class="shrink-0 text-[11px] text-stone-500">
            Olhar agora:
            <span class="text-violet-300">{{ $attention['conversa'] }} em conversa</span>
            ·
            <span class="text-orange-300">{{ $attention['fechar'] }} aguardando fechamento</span>
        </p>
        <div class="flex min-h-0 min-w-0 flex-1 gap-2 overflow-x-auto overflow-y-hidden">
            @foreach ($columns as $column)
                @php
                    $shown = $kanban[$column->value];
                    $total = $kanbanTotals[$column->value] ?? $shown->count();
                    $tone = match ($column) {
                        \App\Enums\LeadStatus::InConversation => 'border-violet-400/45 bg-[#14101c]',
                        \App\Enums\LeadStatus::QualifiedHandoff => 'border-orange-400/50 bg-[#1a140c]',
                        \App\Enums\LeadStatus::Won => 'border-emerald-400/30 bg-[#10151d]',
                        default => 'border-white/8 bg-[#10151d]',
                    };
                @endphp
                <section class="flex h-full min-h-0 w-[210px] shrink-0 flex-col overflow-hidden rounded-xl border lg:w-auto lg:min-w-0 lg:flex-1 {{ $tone }}">
                    <div class="flex shrink-0 items-center justify-between gap-1 px-2.5 py-1.5">
                        <h3 class="truncate text-[11px] font-medium text-stone-300">{{ $column->label() }}</h3>
                        <span class="shrink-0 rounded-full bg-white/5 px-1.5 py-0.5 text-[10px] tabular-nums text-stone-400">{{ $total }}</span>
                    </div>
                    <div class="min-h-0 flex-1 space-y-1 overflow-y-auto px-1.5 pb-1.5">
                        @forelse ($shown as $lead)
                            <button wire:key="kanban-{{ $lead->id }}" wire:click="openChat({{ $lead->id }})"
                                    class="block w-full min-w-0 rounded-lg px-2 py-1.5 text-left hover:bg-white/5 {{ $openLeadId === $lead->id ? 'bg-gold/10 ring-1 ring-gold/35' : 'bg-[#1a2130]/80' }}">
                                <div class="flex items-start justify-between gap-2">
                                    <p class="min-w-0 truncate text-[12px] leading-tight text-stone-100" title="{{ $lead->business_name }}">{{ $lead->business_name }}</p>
                                    <span class="shrink-0 text-[10px] tabular-nums text-stone-500">{{ $lead->priority_score }}</span>
                                </div>
                                <div class="mt-0.5 flex items-center justify-between gap-2">
                                    <p class="min-w-0 truncate text-[10px] text-stone-500">{{ $lead->city?->name }}{{ $lead->city?->state?->uf ? ' · '.$lead->city->state->uf : '' }}</p>
                                    <p class="shrink-0 text-[10px] text-stone-600">{{ $lead->lastSeenLabel() }}</p>
                                </div>
                                @if ($lead->contact_email || $lead->followup_sent_at || $lead->ai_paused)
                                    <div class="mt-1 flex flex-wrap gap-1">
                                        @if ($lead->contact_email)
                                            <span class="rounded bg-sky-500/15 px-1 py-px text-[9px] text-sky-200">e-mail</span>
                                        @endif
                                        @if ($lead->followup_sent_at)
                                            <span class="rounded bg-amber-500/15 px-1 py-px text-[9px] text-amber-200">follow-up</span>
                                        @endif
                                        @if ($lead->ai_paused)
                                            <span class="rounded bg-rose-500/15 px-1 py-px text-[9px] text-rose-200">IA pausada</span>
                                        @endif
                                    </div>
                                @endif
                            </button>
                        @empty
                            <p class="px-1 py-3 text-center text-[11px] text-stone-600">Vazio</p>
                        @endforelse
                        @if ($total > $shown->count())
                            <p class="px-1 py-1 text-center text-[10px] text-stone-600">+{{ $total - $shown->count() }} na lista</p>
                        @endif
                    </div>
                </section>
            @endforeach
        </div>
    @else
        <div class="flex min-h-0 flex-1 flex-col overflow-hidden rounded-xl border border-white/8">
            <div class="min-h-0 flex-1 overflow-auto">
                <table class="w-full text-left text-xs">
                    <thead class="sticky top-0 bg-[#141a24] text-[10px] uppercase tracking-wider text-stone-500">
                        <tr>
                            <th class="px-3 py-2 font-medium">Empresa</th>
                            <th class="px-3 py-2 font-medium">Cidade</th>
                            <th class="px-3 py-2 font-medium">Status</th>
                            <th class="px-3 py-2 font-medium">Quando</th>
                            <th class="px-3 py-2 font-medium">Score</th>
                            <th class="px-3 py-2 font-medium">WhatsApp</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-white/5">
                        @foreach ($leads as $lead)
                            <tr wire:click="openChat({{ $lead->id }})" class="cursor-pointer hover:bg-white/5 {{ $openLeadId === $lead->id ? 'bg-gold/8' : '' }}">
                                <td class="max-w-[280px] px-3 py-1.5">
                                    <p class="truncate text-[13px] text-stone-100">{{ $lead->business_name }}</p>
                                    <p class="truncate text-[10px] text-stone-500">
                                        {{ $lead->opportunity_type?->label() }}
                                        @if ($lead->contact_email) · e-mail @endif
                                        @if ($lead->followup_sent_at) · follow-up @endif
                                    </p>
                                </td>
                                <td class="whitespace-nowrap px-3 py-1.5 text-stone-400">{{ $lead->city?->name }}{{ $lead->city?->state?->uf ? ' · '.$lead->city->state->uf : '' }}</td>
                                <td class="whitespace-nowrap px-3 py-1.5 text-stone-300">{{ $lead->status->label() }}</td>
                                <td class="whitespace-nowrap px-3 py-1.5 text-stone-500">{{ $lead->lastSeenLabel() }}</td>
                                <td class="px-3 py-1.5 tabular-nums text-stone-300">{{ $lead->priority_score }}</td>
                                <td class="whitespace-nowrap px-3 py-1.5 font-mono text-[11px] text-stone-400">{{ $lead->phone_e164 }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="shrink-0 border-t border-white/5 px-3 py-1.5 text-xs">{{ $leads->links() }}</div>
        </div>
    @endif

    @if ($openLead)
        <div class="fixed inset-0 z-40 flex justify-end bg-black/50" wire:click="closeChat">
            <aside wire:click.stop wire:poll.5s class="flex h-full w-full max-w-md flex-col border-l border-white/10 bg-[#0e1219]">
                <header class="shrink-0 border-b border-white/5 px-3 py-2.5">
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <p class="truncate text-sm font-medium text-stone-100" title="{{ $openLead->business_name }}">{{ $openLead->business_name }}</p>
                            <p class="truncate text-[11px] text-stone-500">{{ $openLead->city?->name }}{{ $openLead->city?->state?->uf ? ' · '.$openLead->city->state->uf : '' }} · {{ $openLead->campaign?->niche }}</p>
                            @if ($openLead->contact_email)
                                <p class="mt-0.5 truncate text-[11px] text-sky-200">{{ $openLead->contact_email }}</p>
                            @endif
                        </div>
                        <button type="button" wire:click="closeChat" class="rounded-md px-2 py-1 text-xs text-stone-500 hover:bg-white/5 hover:text-stone-200">Fechar</button>
                    </div>
                    <div class="mt-1.5 flex flex-wrap gap-1">
                        <span class="rounded bg-white/10 px-1.5 py-0.5 text-[10px] text-stone-300">{{ $openLead->status->label() }}</span>
                        <span class="rounded bg-white/10 px-1.5 py-0.5 text-[10px] text-stone-300">Score {{ $openLead->priority_score }}</span>
                        <span class="rounded bg-sky-500/15 px-1.5 py-0.5 text-[10px] text-sky-200">{{ $openLead->opportunity_type?->label() }}</span>
                        @if ($openLead->followup_sent_at)
                            <span class="rounded bg-amber-500/15 px-1.5 py-0.5 text-[10px] text-amber-200">Follow-up</span>
                        @endif
                        @if ($openLead->contact_email)
                            <span class="rounded bg-sky-500/15 px-1.5 py-0.5 text-[10px] text-sky-200">E-mail</span>
                        @endif
                    </div>
                    <div class="mt-2 flex flex-wrap gap-1">
                        <button wire:click="toggleAi({{ $openLead->id }})" class="rounded-md border border-white/10 px-2 py-1 text-[11px]">
                            IA {{ $openLead->ai_paused ? 'pausada' : 'ativa' }}
                        </button>
                        <button type="button" wire:click="requestAiReply({{ $openLead->id }})" class="rounded-md border border-gold/40 px-2 py-1 text-[11px] text-gold">
                            Pedir IA
                        </button>
                        <button wire:click="markWon({{ $openLead->id }})" class="rounded-md bg-emerald-500/20 px-2 py-1 text-[11px] text-emerald-200">Ganho</button>
                        <button wire:click="markLost({{ $openLead->id }})" class="rounded-md bg-rose-500/20 px-2 py-1 text-[11px] text-rose-200">Perdido</button>
                        <a href="{{ $openLead->waMeUrl() }}" target="_blank" class="rounded-md bg-gold/15 px-2 py-1 text-[11px] text-gold">wa.me</a>
                    </div>
                </header>
                <div class="min-h-0 flex-1 space-y-2 overflow-y-auto px-3 py-3">
                    @if (! $aiConfigured)
                        <p class="rounded-lg bg-amber-500/10 px-3 py-2 text-xs text-amber-200">A IA não responde até você configurar a OpenAI ou o fallback gratuito em Configurações.</p>
                    @endif
                    @if (session('error'))
                        <p class="rounded-lg bg-rose-500/10 px-3 py-2 text-xs text-rose-300">{{ session('error') }}</p>
                    @endif
                    @if (session('status'))
                        <p class="rounded-lg bg-emerald-500/10 px-3 py-2 text-xs text-emerald-200">{{ session('status') }}</p>
                    @endif
                    @foreach ($openLead->messages as $message)
                        <div class="max-w-[88%] rounded-xl px-2.5 py-1.5 text-[13px] leading-snug {{ $message->direction === $inbound ? 'bg-white/8' : 'ml-auto bg-gold/15 text-gold-soft' }}">
                            <p class="text-[9px] uppercase tracking-wider opacity-50">{{ $message->sender_type->value }}@if (data_get($message->metadata, 'is_audio')) · áudio @endif</p>
                            <p class="whitespace-pre-wrap">{{ $message->content }}</p>
                        </div>
                    @endforeach
                </div>
                <form wire:submit="sendHuman" class="shrink-0 border-t border-white/5 p-3">
                    <textarea wire:model="humanMessage" rows="2" placeholder="Escrever como humano…"
                              class="w-full rounded-lg border border-white/10 bg-ink px-2.5 py-1.5 text-sm"></textarea>
                    <button class="mt-1.5 w-full rounded-md bg-gold py-1.5 text-sm font-semibold text-ink">Enviar pelo chip</button>
                </form>
            </aside>
        </div>
    @endif
</div>
