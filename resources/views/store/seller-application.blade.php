<x-layouts::store title="Vende con nosotros" description="Únete a la red de vendedores de IComez: vende tecnología y más sin tener inventario.">
    <div class="mx-auto grid max-w-5xl gap-10 px-4 pt-12 sm:px-6 lg:grid-cols-[1fr_28rem] lg:px-8">
        <div>
            <span class="chip bg-volt-50 text-volt-700"><x-heroicon-m-sparkles class="size-3.5"/> Red de vendedores</span>
            <h1 class="mt-4 font-display text-4xl leading-tight font-semibold tracking-tight">Vende con nosotros en IComez <span class="brand-text">sin tener inventario</span>.</h1>
            <p class="mt-4 text-lg text-ink-600">Ofrece nuestro catálogo a tus clientes, nosotros nos encargamos del producto y la entrega.</p>
            <ul class="mt-8 space-y-4 text-ink-700">
                <li class="flex gap-3"><x-heroicon-o-squares-2x2 class="size-6 shrink-0 text-volt-500"/> Cientos de productos listos para compartir.</li>
                <li class="flex gap-3"><x-heroicon-o-truck class="size-6 shrink-0 text-volt-500"/> Sin bodega ni envíos de tu parte.</li>
                <li class="flex gap-3"><x-heroicon-o-banknotes class="size-6 shrink-0 text-volt-500"/> Ganancias por cada venta (te contamos las condiciones al aprobarte).</li>
            </ul>
        </div>

        <div class="card p-7 sm:p-8">
            @if (session('status'))
                <div class="rounded-xl bg-emerald-50 px-4 py-6 text-center text-emerald-800">
                    <x-heroicon-o-check-circle class="mx-auto size-10"/>
                    <p class="mt-3 font-semibold">{{ session('status') }}</p>
                </div>
            @else
                <h2 class="font-display text-xl font-semibold">Envía tu solicitud</h2>
                <form method="post" action="{{ route('store.seller-application.store') }}" class="mt-6 space-y-4" novalidate>
                    @csrf
                    <div>
                        <label for="name" class="field-label">Nombre completo</label>
                        <input id="name" name="name" value="{{ old('name') }}" autocomplete="name" class="field" required>
                        @error('name') <p class="mt-1.5 text-sm text-rose-600">{{ $message }}</p> @enderror
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label for="phone" class="field-label">Celular</label>
                            <input id="phone" name="phone" type="tel" value="{{ old('phone') }}" placeholder="300 123 4567" class="field" required>
                            @error('phone') <p class="mt-1.5 text-sm text-rose-600">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label for="city" class="field-label">Ciudad</label>
                            <input id="city" name="city" value="{{ old('city', 'Cali') }}" class="field">
                        </div>
                    </div>
                    <div>
                        <label for="email" class="field-label">Correo</label>
                        <input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="email" class="field" required>
                        @error('email') <p class="mt-1.5 text-sm text-rose-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="sales_channels" class="field-label">¿Dónde vendes hoy?</label>
                        <input id="sales_channels" name="sales_channels" value="{{ old('sales_channels') }}" placeholder="Instagram, WhatsApp, local, voz a voz…" class="field">
                    </div>
                    <div>
                        <label for="message" class="field-label">Cuéntanos un poco <span class="font-normal text-ink-400">(opcional)</span></label>
                        <textarea id="message" name="message" rows="3" class="field">{{ old('message') }}</textarea>
                    </div>
                    <label class="flex gap-3 text-sm text-ink-600">
                        <input type="checkbox" name="accepts_policy" value="1" @checked(old('accepts_policy')) class="mt-0.5 size-4 shrink-0 accent-volt-600">
                        <span>Autorizo a IComez a tratar mis datos para revisar mi solicitud, según la <a href="{{ route('store.privacy') }}" target="_blank" class="font-medium text-volt-600 underline">política de datos</a>.</span>
                    </label>
                    @error('accepts_policy') <p class="-mt-2 text-sm text-rose-600">{{ $message }}</p> @enderror
                    <div class="hidden" aria-hidden="true"><input type="text" name="website" tabindex="-1" autocomplete="off"></div>
                    <button type="submit" class="btn-primary w-full py-3.5 text-base">Enviar solicitud</button>
                </form>
            @endif
        </div>
    </div>
</x-layouts::store>
