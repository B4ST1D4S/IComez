@php
    /** Miniatura con vista ampliada, centrada en la pantalla, al pasar el cursor (o tocar en el celular). */
    $url = $getState();
    // La ampliada usa la foto grande (1400 px) cuando el registro tiene producto con fotos propias (D-56).
    $record = $getRecord();
    $product = $record instanceof \App\Models\Product ? $record : ($record instanceof \App\Models\CatalogChange ? $record->product : null);
    $large = ($product instanceof \App\Models\Product && $product->relationLoaded('images') ? $product->primaryImage()?->url() : null) ?? $url;
@endphp
<div class="px-3 py-2" x-data="{ open: false }">
    @if ($url)
        <img src="{{ $url }}" alt="" loading="lazy"
             x-on:mouseenter="open = true" x-on:mouseleave="open = false" x-on:click.stop="open = ! open"
             style="width:48px;height:48px;object-fit:cover;border-radius:10px;cursor:zoom-in;background:var(--gray-100)">
        <template x-teleport="body">
            {{-- Capa fija a toda la pantalla; la tarjeta va centrada y con tamaño limitado. --}}
            <div x-show="open" x-transition.opacity x-on:click="open = false" style="display:none;position:fixed;inset:0;z-index:60;pointer-events:none">
                <div style="position:absolute;top:50%;left:50%;transform:translate(-50%,-50%);width:min(340px,80vw);height:min(340px,80vw);
                            padding:10px;border-radius:20px;background:#fff;box-shadow:0 30px 70px -15px rgb(0 0 0 / .55);border:1px solid rgb(0 0 0 / .08)">
                    <img src="{{ $large }}" alt="" style="display:block;width:100%;height:100%;object-fit:contain;border-radius:12px">
                </div>
            </div>
        </template>
    @else
        <div style="width:48px;height:48px;border-radius:10px;background:var(--gray-100);display:grid;place-items:center;color:var(--gray-400)">
            <x-filament::icon icon="heroicon-o-photo" style="width:1.25rem;height:1.25rem"/>
        </div>
    @endif
</div>
