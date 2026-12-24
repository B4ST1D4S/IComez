<div class="mt-5 sm:mt-8">
    @php($selected = $this->selected)
    @php($sellable = $selected?->isSellable() ?? false)

    <div class="flex items-end gap-3">
        <p class="font-display text-3xl font-semibold sm:text-4xl tracking-tight text-ink-950">{{ \App\Support\Money::format($selected?->price) }}@if ($selected)<x-store.price-note :product="$selected->product" :variant="$selected"/>@endif</p>
        @if ($selected?->compare_at_price && $selected->compare_at_price > $selected->price)
            <p class="pb-1 text-lg text-ink-400 line-through">{{ \App\Support\Money::format($selected->compare_at_price) }}</p>
            <span class="mb-1.5 rounded-full bg-ink-900 px-2.5 py-1 text-xs font-semibold text-ink-50">-{{ (int) round(100 - ($selected->price * 100 / $selected->compare_at_price)) }}% · Ahorras {{ \App\Support\Money::format($selected->compare_at_price - $selected->price) }}</span>
        @endif
    </div>
    @if ($selected?->hasActivePromotion() && $selected->promotion_ends_at)
        <p class="mt-1 text-xs font-medium text-ink-500">Promoción hasta el {{ $selected->promotion_ends_at->timezone('America/Bogota')->translatedFormat('j \d\e F, g:i a') }}</p>
    @endif
    @php($deliveryZone = $this->deliveryZone)
    @if ($deliveryZone && $selected?->price)
        @php($deliveryFee = $deliveryZone->feeFor((int) $selected->price))
        @if ($deliveryFee === 0)
            {{-- Domicilio gratis: se destaca para que el cliente lo vea de una. --}}
            <p class="mt-2 inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-3 py-1 text-sm font-semibold text-emerald-800 ring-1 ring-emerald-200">
                <x-heroicon-s-truck class="size-4"/> ¡Domicilio GRATIS a {{ $deliveryZone->name }}!{{ $deliveryZone->delivery_estimate ? ' · llega en '.$deliveryZone->delivery_estimate : '' }}
            </p>
        @else
            <p class="mt-1 flex items-center gap-1.5 text-sm text-ink-600">
                <x-heroicon-o-truck class="size-4 text-volt-600"/>
                {{-- El valor del domicilio se ve al confirmar el pedido (D-52). --}}
                Entrega a domicilio en {{ $deliveryZone->name }}{{ $deliveryZone->delivery_estimate ? ' · llega en '.$deliveryZone->delivery_estimate : '' }}
            </p>
            @if ($missing = \App\Support\StorePromo::missingForFreeShipping($deliveryZone, (int) $selected->price))
                <p class="mt-1 text-xs font-medium text-emerald-700">Agrega {{ \App\Support\Money::format($missing) }} más a tu pedido y el domicilio es GRATIS.</p>
            @endif
        @endif
    @else
        @php($freeShipping = app(\App\Support\StorePromo::class)->freeShippingHeadline())
        @if ($freeShipping)
            <p class="mt-2 inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-3 py-1 text-sm font-semibold text-emerald-800 ring-1 ring-emerald-200"><x-heroicon-s-truck class="size-4"/> {{ $freeShipping }}</p>
        @endif
        <p class="mt-1 text-sm text-ink-500">IVA incluido · {{ \App\Support\StorePromo::DELIVERY }}{{ app(\App\Support\StorePromo::class)->zones()->isNotEmpty() ? ' Elige «Entregar en» arriba para ver tu envío.' : '' }}</p>
    @endif

    <div class="mt-4">
        <x-store.availability :available="$sellable" :immediate="$selected?->availableOwnStock() > 0" :quantity="$selected?->availableOwnStock()" :limited="$selected !== null && ! $selected->sellsThroughSupplier()"/>
    </div>

    @if ($this->variants->count() > 1)
        <fieldset class="mt-7">
            <legend class="text-sm font-semibold text-ink-900">Elige una opción</legend>
            <div class="mt-3 flex flex-wrap gap-2">
                @foreach ($this->variants as $variant)
                    <button type="button" wire:click="selectVariant({{ $variant->id }})" wire:key="variant-{{ $variant->id }}"
                            @class([
                                'rounded-xl border px-4 py-2.5 text-sm font-medium transition',
                                'border-volt-500 bg-volt-50 text-volt-800 ring-4 ring-volt-500/10' => $variant->id === $variantId,
                                'border-ink-200 bg-surface text-ink-700 hover:border-ink-400' => $variant->id !== $variantId && $variant->isSellable(),
                                'border-dashed border-ink-200 bg-ink-50 text-ink-400 line-through' => $variant->id !== $variantId && ! $variant->isSellable(),
                            ])>
                        {{ $variant->name ?: $variant->sku }}
                    </button>
                @endforeach
            </div>
        </fieldset>
    @endif

    @error('variantId')
        <p class="mt-3 text-sm font-medium text-rose-600">{{ $message }}</p>
    @enderror

    <div class="mt-6 flex flex-wrap items-stretch gap-3 sm:mt-8">
        <div class="flex items-center rounded-xl border border-ink-200 bg-surface">
            <button type="button" wire:click="decrement" class="grid size-12 place-items-center text-ink-600 hover:text-ink-900" aria-label="Quitar uno"><x-heroicon-m-minus class="size-4"/></button>
            <span class="w-8 text-center font-semibold tabular-nums" aria-live="polite">{{ $quantity }}</span>
            <button type="button" wire:click="increment" class="grid size-12 place-items-center text-ink-600 hover:text-ink-900" aria-label="Agregar uno"><x-heroicon-m-plus class="size-4"/></button>
        </div>
        <button type="button" wire:click="add" wire:loading.attr="disabled" @disabled(! $sellable) class="btn-dark flex-1 py-3.5 text-base">
            <x-heroicon-m-plus class="size-5" wire:loading.remove wire:target="add"/>
            <svg wire:loading wire:target="add" class="size-5 animate-spin" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-opacity=".25" stroke-width="3"/><path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="3" stroke-linecap="round"/></svg>
            Sumar al pedido
        </button>
        <button type="button" wire:click="buyNow" wire:loading.attr="disabled" @disabled(! $sellable) class="btn-primary w-full py-3.5 text-base sm:w-auto sm:flex-1">
            <x-heroicon-m-bolt class="size-5"/> Lo quiero
        </button>
    </div>

    @if ($sellable && $selected?->requiresSupplierConfirmation())
        <p class="mt-4 flex gap-2 rounded-xl bg-volt-50/60 px-4 py-3 text-sm text-volt-900">
            <x-heroicon-o-information-circle class="size-5 shrink-0"/>
            Confirmamos la disponibilidad con nuestro aliado y te escribimos por WhatsApp antes de cobrarte.
        </p>
    @endif
</div>
