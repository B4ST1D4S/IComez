@props(['title' => 'Mis precios'])
{{--
    Diseño de la hoja de precios del proveedor (ADR-010): pantalla de trabajo ancha, tipo Excel,
    sin tienda ni carrito. Sirve igual para el enlace secreto y para el portal de proveedor.
--}}
<!DOCTYPE html>
<html lang="es-CO" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="no-referrer">
    <title>{{ $title }} · IComez</title>
    <link rel="icon" href="{{ app(\App\Support\Brand::class)->faviconUrl() }}">
    <script>
        (() => {
            const saved = localStorage.getItem('icomez-theme');
            const dark = saved ? saved === 'dark' : window.matchMedia('(prefers-color-scheme: dark)').matches;
            document.documentElement.classList.toggle('dark', dark);
        })();
    </script>
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-full bg-ink-50">
    <header class="sticky top-0 z-30 border-b border-ink-100 bg-surface/90 backdrop-blur-xl">
        <div class="mx-auto flex h-14 max-w-6xl items-center justify-between gap-3 px-4">
            <span class="flex items-center gap-2"><x-store.logo/><span class="rounded-full bg-volt-50 px-2 py-0.5 text-xs font-semibold text-volt-700">Proveedores</span></span>
            @auth
                <form method="post" action="{{ route('store.logout') }}">
                    @csrf
                    <button type="submit" class="rounded-full px-3 py-2 text-sm font-medium text-ink-600 hover:bg-ink-100">Salir</button>
                </form>
            @endauth
        </div>
    </header>
    <main class="mx-auto max-w-6xl px-4 pt-5 pb-[calc(2rem+env(safe-area-inset-bottom))]">
        {{ $slot }}
    </main>
</body>
</html>
