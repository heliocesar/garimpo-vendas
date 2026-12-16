<div wire:poll.8s class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-white/8 bg-[#141a24] p-4">
        <div>
            <p class="text-xs uppercase tracking-widest text-stone-500">Estado operacional</p>
            <p class="mt-1 text-sm">
                @if ($paused)
                    <span class="text-rose-300">Prospecção global pausada</span>
                @elseif ($inWindow)
                    <span class="text-emerald-300">Janela comercial aberta</span>
                    <span class="text-stone-500"> · {{ $now->format('H:i') }} {{ $now->timezoneName }}</span>
                @else
                    <span class="text-amber-300">Fora da janela (seg–sex 08:30–17:45)</span>
                @endif
            </p>
        </div>
        <button wire:click="togglePause"
                class="rounded-xl px-4 py-2 text-sm font-semibold
                {{ $paused ? 'bg-emerald-400 text-ink' : 'bg-rose-500 text-white' }}">
            {{ $paused ? 'Retomar disparos' : 'Pausa de emergência' }}
        </button>
    </div>

    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
        <article class="rounded-2xl border border-gold/20 bg-gradient-to-br from-[#1a160c] to-[#121820] p-5">
            <p class="text-xs uppercase tracking-widest text-gold/80">Cota do chip hoje</p>
            <p class="mt-3 font-display text-4xl text-stone-50">
                {{ $instance?->cold_sent_today ?? 0 }}
                <span class="text-xl text-stone-500">/ {{ $instance?->effectiveColdLimit() ?? 20 }}</span>
            </p>
            <p class="mt-2 text-xs text-stone-500">{{ $instance?->name ?? 'Nenhum chip cadastrado' }}</p>
        </article>
        <article class="rounded-2xl border border-white/8 bg-[#141a24] p-5">
            <p class="text-xs uppercase tracking-widest text-stone-500">Próximo disparo</p>
            <p class="mt-3 font-display text-4xl text-stone-50">
                {{ sprintf('%02d:%02d', intdiv($nextIn, 60), $nextIn % 60) }}
            </p>
            <p class="mt-2 text-xs text-stone-500">intervalo humano 10–15 min</p>
        </article>
        <article class="rounded-2xl border border-white/8 bg-[#141a24] p-5">
            <p class="text-xs uppercase tracking-widest text-stone-500">Leads garimpados</p>
            <p class="mt-3 font-display text-4xl text-stone-50">{{ number_format($scraped, 0, ',', '.') }}</p>
            <p class="mt-2 text-xs text-stone-500">taxa de resposta {{ $responseRate }}%</p>
        </article>
        <article class="rounded-2xl border border-orange-400/20 bg-[#1c1610] p-5">
            <p class="text-xs uppercase tracking-widest text-orange-300/80">Aguardando fechamento</p>
            <p class="mt-3 font-display text-4xl text-orange-200">{{ $handoff }}</p>
            <a href="{{ route('leads', ['status' => 'QUALIFIED_HANDOFF']) }}" class="mt-2 inline-block text-xs text-orange-300 underline">abrir fila</a>
        </article>
    </div>

    <div class="rounded-2xl border border-white/8 bg-[#141a24] px-5 py-4 text-sm text-stone-400">
        Estoque para disparo
        <span class="text-stone-100">{{ number_format($leadStock, 0, ',', '.') }} / {{ number_format($leadStockTarget, 0, ',', '.') }}</span>
        <span class="text-stone-600">·</span>
        Serper hoje
        <span class="text-stone-100">{{ $serperUsed }} / {{ $serperLimit }}</span>
        <span class="text-stone-600">buscas</span>
        <span class="mt-1 block text-xs text-stone-500">O garimpo só roda se o estoque cair abaixo da meta, e para no teto diário do Serper.</span>
    </div>

    <div class="grid gap-6 xl:grid-cols-[1.2fr_0.8fr]">
        <section class="rounded-2xl border border-white/8 bg-[#141a24] p-5">
            <h2 class="font-display text-xl">Funil</h2>
            <ul class="mt-4 space-y-3">
                @foreach ($funnel as $label => $value)
                    <li>
                        <div class="mb-1 flex justify-between text-sm">
                            <span class="text-stone-400">{{ $label }}</span>
                            <span>{{ $value }}</span>
                        </div>
                        <div class="h-1.5 overflow-hidden rounded-full bg-white/5">
                            <div class="h-full rounded-full bg-gold" style="width: {{ min(100, $value > 0 ? max(8, $value) : 0) }}%"></div>
                        </div>
                    </li>
                @endforeach
            </ul>
        </section>
        <section class="rounded-2xl border border-white/8 bg-[#141a24] p-5">
            <h2 class="font-display text-xl">Últimas interações</h2>
            <ul class="mt-4 divide-y divide-white/5">
                @forelse ($recent as $lead)
                    <li class="py-3">
                        <p class="text-sm text-stone-100">{{ $lead->business_name }}</p>
                        <p class="text-xs text-stone-500">{{ $lead->city?->label() }} · {{ $lead->status->label() }}</p>
                    </li>
                @empty
                    <li class="py-6 text-sm text-stone-500">Nenhuma conversa ainda. Sincronize o IBGE, garimpe uma campanha e conecte o chip.</li>
                @endforelse
            </ul>
        </section>
    </div>
</div>
