<x-store.auth-card title="Crea una nueva contraseña" page-title="Nueva contraseña">
    <form method="post" action="{{ route('password.update') }}" class="space-y-5" novalidate>
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <div>
            <label for="email" class="field-label">Correo</label>
            <input id="email" name="email" type="email" value="{{ old('email', $email) }}" autocomplete="email" required class="field">
            @error('email') <p class="mt-1.5 text-sm text-rose-600">{{ $message }}</p> @enderror
        </div>
        <div>
            <label for="password" class="field-label">Nueva contraseña</label>
            <input id="password" name="password" type="password" autocomplete="new-password" required class="field">
            @error('password') <p class="mt-1.5 text-sm text-rose-600">{{ $message }}</p> @enderror
        </div>
        <div>
            <label for="password_confirmation" class="field-label">Repite la contraseña</label>
            <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required class="field">
        </div>
        <button type="submit" class="btn-primary w-full py-3.5 text-base">Guardar contraseña</button>
    </form>
</x-store.auth-card>
