<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Entrar · {{ $productName ?? 'Garimpo' }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-ink text-stone-200">
    <div class="relative flex min-h-screen items-center justify-center px-4">
        <div class="pointer-events-none absolute inset-0 overflow-hidden">
            <div class="absolute -left-24 top-10 h-72 w-72 rounded-full bg-gold/10 blur-3xl"></div>
            <div class="absolute bottom-0 right-0 h-80 w-80 rounded-full bg-amber-900/20 blur-3xl"></div>
        </div>
        <div class="relative w-full max-w-md rounded-2xl border border-white/10 bg-[#121820]/90 p-8 shadow-2xl shadow-black/40">
            <p class="text-[11px] uppercase tracking-[0.28em] text-gold">{{ $companyName ?? 'HC Tecnologia' }}</p>
            <h1 class="mt-2 font-display text-3xl text-stone-50">{{ $productName ?? 'Garimpo' }} Vendas</h1>
            <p class="mt-2 text-sm text-stone-400">Painel de prospecção nacional e qualificação via WhatsApp.</p>

            @if ($errors->any())
                <p class="mt-4 rounded-lg bg-rose-500/10 px-3 py-2 text-sm text-rose-300">{{ $errors->first() }}</p>
            @endif

            <form method="POST" action="{{ route('login') }}" class="mt-8 space-y-4">
                @csrf
                <label class="block text-sm">
                    <span class="text-stone-400">E-mail</span>
                    <input name="email" type="email" value="{{ old('email') }}" required autofocus
                           class="mt-1 w-full rounded-lg border border-white/10 bg-ink px-3 py-2.5 text-stone-100 outline-none ring-gold/40 focus:ring-2">
                </label>
                <label class="block text-sm">
                    <span class="text-stone-400">Senha</span>
                    <input name="password" type="password" required
                           class="mt-1 w-full rounded-lg border border-white/10 bg-ink px-3 py-2.5 text-stone-100 outline-none ring-gold/40 focus:ring-2">
                </label>
                <label class="flex items-center gap-2 text-sm text-stone-400">
                    <input type="checkbox" name="remember" class="rounded border-white/20 bg-ink text-gold">
                    Manter conectado
                </label>
                <button class="w-full rounded-lg bg-gold px-4 py-2.5 text-sm font-semibold text-ink hover:bg-gold-soft">
                    Entrar no painel
                </button>
            </form>
        </div>
    </div>
</body>
</html>
