@php
    $workspace = request()->routeIs('leads');
@endphp
<!DOCTYPE html>
<html lang="pt-BR" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? ($productName ?? 'Garimpo') }} · {{ $companyName ?? 'HC Tecnologia' }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="{{ $workspace ? 'h-full lg:overflow-hidden' : 'min-h-full' }} bg-ink text-stone-200 antialiased">
    <div class="{{ $workspace ? 'h-full' : 'min-h-screen' }} lg:grid lg:grid-cols-[200px_1fr]">
        <aside class="border-b border-white/5 bg-[#0e1219] lg:h-full lg:overflow-y-auto lg:border-b-0 lg:border-r">
            <div class="flex items-center gap-2.5 px-4 py-3">
                <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-gold/15 text-sm text-gold ring-1 ring-gold/30">◆</span>
                <div>
                    <p class="font-display text-base leading-none text-stone-50">{{ $productName ?? 'Garimpo' }}</p>
                    <p class="mt-0.5 text-[10px] uppercase tracking-[0.16em] text-gold/80">{{ $companyName ?? 'HC Tecnologia' }}</p>
                </div>
            </div>
            <nav class="space-y-0.5 px-2 pb-4">
                @php
                    $links = [
                        ['dashboard', 'Painel', '/'],
                        ['instances', 'Chips WhatsApp', '/instances'],
                        ['campaigns', 'Campanhas', '/campaigns'],
                        ['leads', 'Leads / CRM', '/leads'],
                        ['settings', 'Configurações', '/settings'],
                    ];
                @endphp
                @foreach ($links as [$name, $label, $href])
                    <a href="{{ $href }}"
                       class="flex items-center justify-between rounded-lg px-3 py-2 text-sm transition
                       {{ request()->routeIs($name) ? 'bg-gold/12 text-gold ring-1 ring-gold/20' : 'text-stone-400 hover:bg-white/5 hover:text-stone-100' }}">
                        <span>{{ $label }}</span>
                    </a>
                @endforeach
                <a href="/horizon" target="_blank" class="flex items-center rounded-lg px-3 py-2 text-sm text-stone-500 hover:bg-white/5 hover:text-stone-200">
                    Horizon
                </a>
            </nav>
            <div class="hidden px-4 pb-4 lg:block">
                <p class="text-[11px] uppercase tracking-widest text-stone-600">Sessão</p>
                <p class="mt-1 truncate text-sm text-stone-300">{{ auth()->user()?->name }}</p>
                <form method="POST" action="{{ route('logout') }}" class="mt-3">
                    @csrf
                    <button class="text-xs text-stone-500 underline-offset-2 hover:text-gold hover:underline">Sair</button>
                </form>
            </div>
        </aside>

        <div class="flex min-h-0 min-w-0 flex-col {{ $workspace ? 'h-full' : '' }}">
            <header class="flex shrink-0 items-center justify-between gap-4 border-b border-white/5 {{ $workspace ? 'px-4 py-2 sm:px-4' : 'px-4 py-4 sm:px-8' }}">
                <div>
                    @unless ($workspace)
                        <p class="text-[11px] uppercase tracking-[0.2em] text-gold/70">Prospecção ativa · Brasil</p>
                    @endunless
                    <h1 class="font-display {{ $workspace ? 'text-lg' : 'text-2xl' }} text-stone-50">{{ $title ?? 'Painel' }}</h1>
                </div>
                <form method="POST" action="{{ route('logout') }}" class="lg:hidden">
                    @csrf
                    <button class="rounded-lg border border-white/10 px-3 py-1.5 text-xs text-stone-400">Sair</button>
                </form>
            </header>
            <main class="{{ $workspace ? 'flex min-h-0 flex-1 flex-col overflow-hidden p-3 sm:px-4' : 'px-4 py-6 sm:px-8' }}">
                {{ $slot }}
            </main>
        </div>
    </div>
    @livewireScripts
</body>
</html>
