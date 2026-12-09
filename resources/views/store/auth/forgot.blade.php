<x-store.auth-card title="Recupera tu contraseña" subtitle="Te enviamos un enlace a tu correo para crear una nueva." page-title="Recuperar contraseña">
    <form method="post" action="{{ route('password.email') }}" class="space-y-5" novalidate>
        @csrf
        <div>
            <label for="email" class="field-label">Correo de tu cuenta</label>
            <input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="email" required autofocus class="field">
            @error('email') <p class="mt-1.5 text-sm text-rose-600">{{ $message }}</p> @enderror
        </div>
        <button type="submit" class="btn-primary w-full py-3.5 text-base">Enviar enlace</button>
    </form>
    <p class="mt-6 text-center text-sm"><a href="{{ route('store.login') }}" class="font-semibold text-volt-600 hover:text-volt-700">← Volver a ingresar</a></p>
</x-store.auth-card>
