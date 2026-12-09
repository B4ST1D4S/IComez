<x-store.auth-card title="Ingresar" subtitle="Clientes, vendedores, proveedores y equipo IComez." page-title="Ingresar">
    <form method="post" action="{{ route('store.login.attempt') }}" class="space-y-5" novalidate>
        @csrf
        <div>
            <label for="email" class="field-label">Correo</label>
            <input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="email" required autofocus class="field">
            @error('email') <p class="mt-1.5 text-sm text-rose-600">{{ $message }}</p> @enderror
        </div>
        <div>
            <div class="flex items-center justify-between">
                <label for="password" class="field-label">Contraseña</label>
                <a href="{{ route('password.request') }}" class="mb-1.5 text-xs font-semibold text-volt-600 hover:text-volt-700">¿La olvidaste?</a>
            </div>
            <input id="password" name="password" type="password" autocomplete="current-password" required class="field">
            @error('password') <p class="mt-1.5 text-sm text-rose-600">{{ $message }}</p> @enderror
        </div>
        <label class="flex items-center gap-2.5 text-sm text-ink-600">
            <input type="checkbox" name="remember" value="1" class="size-4 accent-volt-600"> Mantener la sesión iniciada
        </label>
        <button type="submit" class="btn-primary w-full py-3.5 text-base">Ingresar</button>
    </form>

    <div class="mt-7 space-y-3 border-t border-ink-100 pt-6 text-center text-sm">
        <p class="text-ink-600">¿Aún no tienes cuenta? <a href="{{ route('store.register') }}" class="font-semibold text-volt-600 hover:text-volt-700">Regístrate gratis</a></p>
        <p class="text-ink-600">¿Quieres vender con nosotros? <a href="{{ route('store.seller-application') }}" class="font-semibold text-volt-600 hover:text-volt-700">Envía tu solicitud</a></p>
        <p class="text-xs text-ink-400">¿Eres del equipo IComez? <a href="{{ route('filament.admin.auth.login') }}" class="font-medium underline">Ingresa al panel</a></p>
    </div>
</x-store.auth-card>
