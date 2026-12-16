<div class="space-y-6" wire:poll.15s="refreshState">
    @if (session('error'))
        <p class="rounded-lg bg-rose-500/10 px-3 py-2 text-sm text-rose-300">{{ session('error') }}</p>
    @endif

    <section class="rounded-2xl border border-white/8 bg-[#141a24] p-5">
        <h2 class="font-display text-xl">Novo chip (warm-up)</h2>
        <form wire:submit="create" class="mt-4 grid gap-3 md:grid-cols-[1fr_1fr_auto]">
            <input wire:model="newName" placeholder="Nome interno" class="rounded-lg border border-white/10 bg-ink px-3 py-2 text-sm">
            <input wire:model="newKey" placeholder="instance_key (ex: chip-02)" class="rounded-lg border border-white/10 bg-ink px-3 py-2 text-sm">
            <button class="rounded-lg bg-gold px-4 py-2 text-sm font-semibold text-ink">Adicionar</button>
        </form>
        @error('newKey') <p class="mt-2 text-xs text-rose-300">{{ $message }}</p> @enderror
    </section>

    <div class="grid gap-4">
        @foreach ($instances as $instance)
            <article class="rounded-2xl border border-white/8 bg-[#141a24] p-5">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h3 class="font-display text-2xl text-stone-50">{{ $instance->name }}</h3>
                        <p class="text-xs text-stone-500">{{ $instance->instance_key }} · {{ $instance->phone_number ?: 'número ainda não vinculado' }}</p>
                    </div>
                    <span class="rounded-full px-3 py-1 text-xs
                        {{ $instance->status->value === 'active' ? 'bg-emerald-500/15 text-emerald-300' : '' }}
                        {{ $instance->status->value === 'paused_alert' ? 'bg-rose-500/15 text-rose-300' : '' }}
                        {{ $instance->status->value === 'disconnected' ? 'bg-stone-500/15 text-stone-300' : '' }}
                        {{ in_array($instance->status->value, ['paused','warming_up']) ? 'bg-amber-500/15 text-amber-200' : '' }}">
                        {{ $instance->status->label() }}
                    </span>
                </div>

                <dl class="mt-4 grid gap-3 text-sm sm:grid-cols-4">
                    <div>
                        <dt class="text-stone-500">Frios hoje</dt>
                        <dd>{{ $instance->cold_sent_today }} / {{ $instance->effectiveColdLimit() }}</dd>
                    </div>
                    <div>
                        <dt class="text-stone-500">Intervalo</dt>
                        <dd>{{ intdiv($instance->min_delay_seconds, 60) }}–{{ intdiv($instance->max_delay_seconds, 60) }} min</dd>
                    </div>
                    <div>
                        <dt class="text-stone-500">Warm-up</dt>
                        <dd>{{ $instance->is_warming_up ? 'dia '.$instance->warmup_day : 'chip maturado' }}</dd>
                    </div>
                    <div>
                        <dt class="text-stone-500">Falhas seguidas</dt>
                        <dd>{{ $instance->consecutive_failures }}</dd>
                    </div>
                </dl>

                <div class="mt-4 flex flex-wrap gap-2">
                    <button wire:click="showQr({{ $instance->id }})" class="rounded-lg border border-gold/30 px-3 py-1.5 text-xs text-gold">QR Code</button>
                    <button wire:click="edit({{ $instance->id }})" class="rounded-lg border border-white/10 px-3 py-1.5 text-xs">Editar teto</button>
                    <button wire:click="pause({{ $instance->id }})" class="rounded-lg border border-white/10 px-3 py-1.5 text-xs">
                        {{ $instance->status->value === 'paused' ? 'Retomar' : 'Pausar' }}
                    </button>
                    @if ($instance->status->value === 'paused_alert')
                        <button wire:click="resumeAlert({{ $instance->id }})" class="rounded-lg bg-rose-500/20 px-3 py-1.5 text-xs text-rose-200">Limpar alerta</button>
                    @endif
                </div>

                @if ($editingId === $instance->id)
                    <form wire:submit="save" class="mt-4 grid gap-3 rounded-xl bg-black/20 p-4 sm:grid-cols-4">
                        <label class="text-xs">Teto frio/dia
                            <input type="number" wire:model="daily_cold_limit" class="mt-1 w-full rounded-lg border border-white/10 bg-ink px-2 py-1.5 text-sm">
                        </label>
                        <label class="text-xs">Min (minutos)
                            <input type="number" wire:model="min_minutes" class="mt-1 w-full rounded-lg border border-white/10 bg-ink px-2 py-1.5 text-sm">
                        </label>
                        <label class="text-xs">Max (minutos)
                            <input type="number" wire:model="max_minutes" class="mt-1 w-full rounded-lg border border-white/10 bg-ink px-2 py-1.5 text-sm">
                        </label>
                        <label class="flex items-end gap-2 text-xs">
                            <input type="checkbox" wire:model="is_warming_up"> Warm-up
                        </label>
                        <button class="sm:col-span-4 rounded-lg bg-gold px-3 py-2 text-sm font-semibold text-ink">Salvar</button>
                    </form>
                @endif

                @if ($qrFor === $instance->id)
                    <div class="mt-4 rounded-xl bg-white p-4 text-ink">
                        @if ($qrcode)
                            <p class="mb-2 text-sm">Escaneie no WhatsApp para conectar {{ $instance->instance_key }}.</p>
                            <img src="{{ $qrcode }}" alt="QR Code" class="mx-auto h-56 w-56">
                        @else
                            <p class="text-sm">QR indisponível. Confira a Evolution API e tente de novo.</p>
                        @endif
                    </div>
                @endif
            </article>
        @endforeach
    </div>
</div>
