<x-store.auth-card title="Verificación en dos pasos" subtitle="Escribe el código de 6 dígitos de tu app de autenticación." page-title="Verificación">
    <div x-data="{ recovery: false }">
        <form method="post" action="{{ route('store.login.mfa.verify') }}" class="space-y-5" novalidate>
            @csrf
            <div x-show="!recovery">
                <label for="code" class="field-label">Código</label>
                <input id="code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="6" autofocus
                       placeholder="123456" class="field text-center font-mono text-2xl tracking-[0.5em]" x-bind:disabled="recovery">
            </div>
            <div x-cloak x-show="recovery">
                <label for="recovery_code" class="field-label">Código de recuperación</label>
                <input id="recovery_code" name="recovery_code" type="text" autocomplete="off" class="field font-mono" x-bind:disabled="!recovery">
            </div>
            @error('code') <p class="text-sm text-rose-600">{{ $message }}</p> @enderror
            <button type="submit" class="btn-primary w-full py-3.5 text-base">Entrar al panel</button>
        </form>
        <button type="button" class="mt-5 w-full text-center text-sm font-medium text-volt-600 hover:text-volt-700" @click="recovery = !recovery"
                x-text="recovery ? 'Usar el código de la app' : '¿No tienes el celular? Usa un código de recuperación'"></button>
    </div>
</x-store.auth-card>
