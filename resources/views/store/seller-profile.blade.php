@php
    /** @var \App\Models\User $user */
@endphp
<x-layouts::store title="Mis datos" noindex>
    <div class="mx-auto max-w-2xl px-4 pt-6 pb-16 sm:px-6 sm:pt-10">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <p class="text-sm font-medium text-volt-600">Hola, {{ str($user->name)->before(' ') }} 👋</p>
                <h1 class="mt-1 font-display text-2xl font-semibold tracking-tight sm:text-3xl">{{ $isFirstTime ? 'Completa tus datos' : 'Mis datos' }}</h1>
                <p class="mt-1 text-sm text-ink-500">
                    @if ($isFirstTime)
                        ¡Bienvenido a la red de vendedores! Antes de empezar necesitamos estos datos para registrar tus ventas y pagarte tus comisiones.
                    @else
                        Mantén tus datos al día para que podamos contactarte y pagarte tus comisiones.
                    @endif
                </p>
            </div>
            @unless ($isFirstTime)
                <a href="{{ route('store.seller-portal') }}" class="btn-ghost py-2"><x-heroicon-o-arrow-left class="size-5"/> Mi panel</a>
            @endunless
        </div>

        @if (session('status'))
            <div class="mt-5 rounded-2xl bg-emerald-50 p-4 text-sm font-medium text-emerald-800">{{ session('status') }}</div>
        @endif

        <form method="post" action="{{ route('store.seller-portal.profile.update') }}" class="card mt-6 space-y-4 p-6 sm:p-8" novalidate>
            @csrf
            @method('put')

            <div class="grid gap-4 sm:grid-cols-[14rem_1fr]">
                <div>
                    <label for="document_type" class="field-label">Tipo de documento</label>
                    <select id="document_type" name="document_type" class="field" required>
                        <option value="">Elige…</option>
                        @foreach ($documentTypes as $type)
                            <option value="{{ $type->value }}" @selected(old('document_type', $user->document_type?->value) === $type->value)>{{ $type->getLabel() }}</option>
                        @endforeach
                    </select>
                    @error('document_type') <p class="mt-1.5 text-sm text-rose-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="document_number" class="field-label">Número de documento</label>
                    <input id="document_number" name="document_number" value="{{ old('document_number', $user->document_number) }}" inputmode="numeric" placeholder="1144123456" class="field" required>
                    @error('document_number') <p class="mt-1.5 text-sm text-rose-600">{{ $message }}</p> @enderror
                </div>
            </div>

            <div>
                <label for="email" class="field-label">Correo</label>
                <input id="email" name="email" type="email" value="{{ old('email', $user->email) }}" autocomplete="email" class="field" required>
                <p class="mt-1 text-xs text-ink-500">Es tu usuario para ingresar.</p>
                @error('email') <p class="mt-1.5 text-sm text-rose-600">{{ $message }}</p> @enderror
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="phone" class="field-label">Celular (WhatsApp)</label>
                    <input id="phone" name="phone" type="tel" value="{{ old('phone', $user->phone) }}" placeholder="300 123 4567" autocomplete="tel" class="field" required>
                    @error('phone') <p class="mt-1.5 text-sm text-rose-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="phone_secondary" class="field-label">Celular adicional <span class="font-normal text-ink-400">(opcional)</span></label>
                    <input id="phone_secondary" name="phone_secondary" type="tel" value="{{ old('phone_secondary', $user->phone_secondary) }}" placeholder="310 987 6543" class="field">
                    @error('phone_secondary') <p class="mt-1.5 text-sm text-rose-600">{{ $message }}</p> @enderror
                </div>
            </div>

            <div>
                <label for="address" class="field-label">Dirección</label>
                <input id="address" name="address" value="{{ old('address', $user->address) }}" autocomplete="street-address" placeholder="Calle 10 # 5-20, barrio, ciudad" class="field" required>
                @error('address') <p class="mt-1.5 text-sm text-rose-600">{{ $message }}</p> @enderror
            </div>

            <button type="submit" class="btn-primary w-full py-3.5 text-base">{{ $isFirstTime ? 'Guardar y empezar a vender' : 'Guardar cambios' }}</button>
        </form>
    </div>
</x-layouts::store>
