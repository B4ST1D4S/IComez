@props(['bonusAmount' => null, 'hours' => 6])
{{--
    Invitación a registrarse (D-55): aparece unos segundos después de entrar, solo a visitantes
    sin sesión, una vez por visita. Si la cierran no vuelve hasta pasar las horas
    configuradas (Configuración comercial, D-56). Si hay bono de bienvenida
    configurado (Configuración comercial) muestra su valor.
--}}
<div x-data="{
        open: false,
        init() {
            const dismissed = Number(localStorage.getItem('icomez-welcome-dismissed') ?? 0);
            if (Date.now() - dismissed < @js(max(1, (int) $hours)) * 36e5 || sessionStorage.getItem('icomez-welcome-shown')) return;
            setTimeout(() => { this.open = true; sessionStorage.setItem('icomez-welcome-shown', '1'); }, 3500);
        },
        close() {
            this.open = false;
            localStorage.setItem('icomez-welcome-dismissed', String(Date.now()));
        },
     }"
     x-cloak x-show="open" x-transition.opacity.duration.200ms @keydown.escape.window="close()"
     class="fixed inset-0 z-[70] flex items-end justify-center bg-black/40 p-3 sm:items-center" data-welcome-invite
     role="dialog" aria-modal="true" aria-labelledby="welcome-invite-title">
    <div @click.outside="close()" x-show="open" x-transition:enter="transition duration-300 ease-out" x-transition:enter-start="translate-y-6 opacity-0"
         class="relative w-full max-w-sm overflow-hidden rounded-3xl bg-surface p-6 text-center shadow-2xl">
        <button type="button" @click="close()" class="absolute top-3 right-3 grid size-9 place-items-center rounded-full text-ink-500 hover:bg-ink-100" aria-label="Cerrar">
            <x-heroicon-o-x-mark class="size-5"/>
        </button>
        <span class="mx-auto grid size-14 place-items-center rounded-2xl bg-emerald-100 text-emerald-700">
            <x-heroicon-o-gift class="size-7"/>
        </span>
        <h2 id="welcome-invite-title" class="mt-4 font-display text-2xl font-semibold tracking-tight">
            @if ($bonusAmount)
                Regístrate y gana {{ \App\Support\Money::format($bonusAmount) }}
            @else
                Regístrate y gana bonos y promociones
            @endif
        </h2>
        <p class="mt-2 text-sm text-ink-600">
            @if ($bonusAmount)
                Te damos un bono de descuento para tu primera compra. Además recibe bonos y promociones exclusivas.
            @else
                Crea tu cuenta gratis y recibe bonos de descuento y promociones exclusivas.
            @endif
        </p>
        <a href="{{ route('store.register') }}" class="btn-dark mt-5 w-full justify-center" @click="close()">
            <x-heroicon-o-user-plus class="size-5"/> Crear mi cuenta gratis
        </a>
        <a href="{{ route('store.login') }}" class="mt-3 inline-block text-sm font-medium text-ink-600 underline underline-offset-2" @click="close()">Ya tengo cuenta</a>
        <p class="mt-4 text-[11px] leading-snug text-ink-400">Al registrarte puedes elegir si quieres que te avisemos de novedades y promociones. Puedes cambiarlo cuando quieras en «Mi cuenta».</p>
    </div>
</div>
