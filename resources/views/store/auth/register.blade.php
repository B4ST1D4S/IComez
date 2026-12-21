<x-store.auth-card title="Crea tu cuenta" subtitle="Gratis. Puedes seguir comprando sin cuenta si lo prefieres." page-title="Registro">
    <form method="post" action="{{ route('store.register.store') }}" class="space-y-5" novalidate>
        @csrf
        @if ($welcomeBonus = app(\App\Support\Storefront::class)->organization()?->welcome_bonus_amount)
            <p class="flex items-center gap-2.5 rounded-xl bg-emerald-50 px-3 py-2.5 text-sm text-emerald-800" data-welcome-bonus>
                <x-heroicon-o-gift class="size-5 shrink-0"/>
                <span>Al crear tu cuenta recibes un <strong>bono de {{ \App\Support\Money::format($welcomeBonus) }}</strong> para tu compra.</span>
            </p>
        @endif
        <div>
            <label for="name" class="field-label">Nombre completo</label>
            <input id="name" name="name" type="text" value="{{ old('name') }}" autocomplete="name" required class="field">
            @error('name') <p class="mt-1.5 text-sm text-rose-600">{{ $message }}</p> @enderror
        </div>
        <div class="grid gap-5 sm:grid-cols-2">
            <div>
                <label for="email" class="field-label">Correo</label>
                <input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="email" required class="field">
                @error('email') <p class="mt-1.5 text-sm text-rose-600">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="phone" class="field-label">Celular (WhatsApp)</label>
                <input id="phone" name="phone" type="tel" inputmode="tel" value="{{ old('phone') }}" autocomplete="tel-national" placeholder="300 123 4567" required class="field">
                @error('phone') <p class="mt-1.5 text-sm text-rose-600">{{ $message }}</p> @enderror
            </div>
        </div>
        <div class="grid gap-5 sm:grid-cols-2">
            <div>
                <label for="password" class="field-label">Contraseña</label>
                <input id="password" name="password" type="password" autocomplete="new-password" required class="field">
                @error('password') <p class="mt-1.5 text-sm text-rose-600">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="password_confirmation" class="field-label">Repite la contraseña</label>
                <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required class="field">
            </div>
        </div>
        <p class="-mt-2 text-xs text-ink-500">Mínimo 8 caracteres, con letras y números.</p>

        <label class="flex gap-3 text-sm text-ink-600">
            <input type="checkbox" name="accepts_marketing" value="1" @checked(old('accepts_marketing')) class="mt-0.5 size-4 shrink-0 accent-volt-600">
            <span>Estoy de acuerdo con que me envíen y notifiquen <strong>novedades, publicidad, promociones y bonos</strong> por WhatsApp o correo. <span class="text-ink-400">(Opcional)</span></span>
        </label>
        <label class="flex gap-3 text-sm text-ink-600">
            <input type="checkbox" name="accepts_policy" value="1" @checked(old('accepts_policy')) class="mt-0.5 size-4 shrink-0 accent-volt-600">
            <span>Autorizo a IComez a tratar mis datos según la <a href="{{ route('store.privacy') }}" target="_blank" class="font-medium text-volt-600 underline">política de tratamiento de datos</a>.</span>
        </label>
        @error('accepts_policy') <p class="-mt-3 text-sm text-rose-600">{{ $message }}</p> @enderror

        <div class="hidden" aria-hidden="true"><input type="text" name="website" tabindex="-1" autocomplete="off"></div>

        <button type="submit" class="btn-primary w-full py-3.5 text-base">Crear mi cuenta</button>
    </form>
    <p class="mt-6 text-center text-sm text-ink-600">¿Ya tienes cuenta? <a href="{{ route('store.login') }}" class="font-semibold text-volt-600 hover:text-volt-700">Ingresa</a></p>
</x-store.auth-card>
