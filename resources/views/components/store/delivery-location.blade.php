@props([
    /** Punto ya compartido: ['lat' => …, 'lng' => …, 'accuracy' => …] o null. */
    'location' => null,
    /** Versión compacta para la barra del pedido vivo. */
    'compact' => false,
])
{{--
    Refuerzo de la dirección (D-37): el cliente comparte, si quiere, el punto exacto con el GPS
    del celular. Llega al mensajero propio, al del proveedor y a la guía. Requiere HTTPS.
--}}
<div {{ $attributes->class('rounded-xl border border-dashed border-ink-200 px-3 py-2.5') }}
     x-data="{ busy: false, error: null,
        locate() {
            if (! navigator.geolocation) { this.error = 'Tu navegador no permite compartir la ubicación.'; return; }
            this.busy = true; this.error = null;
            navigator.geolocation.getCurrentPosition(
                (p) => $wire.setDeliveryLocation({ lat: p.coords.latitude, lng: p.coords.longitude, accuracy: p.coords.accuracy }).finally(() => this.busy = false),
                (e) => { this.busy = false; this.error = e.code === 1 ? 'No diste permiso de ubicación. Puedes seguir solo con la dirección.' : 'No pudimos leer tu ubicación. Revisa que el GPS esté activo.' },
                { enableHighAccuracy: true, timeout: 15000, maximumAge: 60000 },
            );
        } }">
    @if ($location)
        <p class="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm">
            <span class="inline-flex items-center gap-1.5 font-medium text-emerald-700">
                <x-heroicon-s-map-pin class="size-4"/> Ubicación guardada
                @if (! empty($location['accuracy']))<span class="font-normal text-ink-500">(±{{ $location['accuracy'] }} m)</span>@endif
            </span>
            <a href="https://www.google.com/maps?q={{ $location['lat'] }},{{ $location['lng'] }}" target="_blank" rel="noopener" class="text-ink-600 underline">Ver en mapa</a>
            <button type="button" x-on:click="locate()" class="text-ink-500 underline" x-bind:disabled="busy">Actualizar</button>
            <button type="button" wire:click="clearDeliveryLocation" class="text-ink-500 underline">Quitar</button>
        </p>
    @else
        <button type="button" x-on:click="locate()" x-bind:disabled="busy"
                class="flex w-full items-center justify-center gap-2 text-sm font-medium text-volt-600 disabled:opacity-60">
            <x-heroicon-o-map-pin class="size-5"/>
            <span x-text="busy ? 'Leyendo tu ubicación…' : 'Usar mi ubicación actual'">Usar mi ubicación actual</span>
        </button>
        @unless ($compact)
            <p class="mt-1 text-center text-xs text-ink-500">Opcional: si estás donde quieres recibir, el mensajero llega directo. Solo la ve quien entrega tu pedido.</p>
        @endunless
    @endif
    <p class="mt-1 text-xs text-rose-600" x-show="error" x-text="error" x-cloak></p>
    @error('deliveryLocation') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
</div>
