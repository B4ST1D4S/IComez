{{-- Hoja de precios del proveedor (ADR-010): una fila por producto, casillas editables como en Excel. --}}
<div>
    <h1 class="font-display text-2xl font-semibold tracking-tight">Hola, {{ $supplier->name }}</h1>
    <p class="mt-1 text-sm text-ink-500">
        Escribe tu <strong>costo</strong> por unidad y, si quieres, el <strong>precio sugerido al público</strong>, si lo tienes <strong>disponible</strong> y cuántas unidades. Si un producto no tiene <strong>referencia</strong>, puedes escribirla.
        Al terminar toca <strong>Guardar</strong>. IComez revisa antes de publicar.
    </p>

    @if ($expired)
        <div class="card mt-6 p-5 text-sm text-ink-600">Este enlace venció. Pídele a IComez uno nuevo.</div>
    @else
        @if ($status)
            <div class="mt-5 rounded-2xl bg-emerald-50 p-4 text-sm font-medium text-emerald-800">{{ $status }}</div>
        @endif

        @if ($problems !== [])
            <div class="mt-5 rounded-2xl bg-rose-50 p-4 text-sm text-rose-700">
                <p class="font-semibold">Revisa estos productos (no se guardaron):</p>
                <ul class="mt-1 list-disc pl-5">
                    @foreach (array_slice($problems, 0, 10) as $problem)
                        <li>{{ $problem }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @error('sheetFile')
            <div class="mt-5 rounded-2xl bg-rose-50 p-4 text-sm font-medium text-rose-700">{{ $message }}</div>
        @enderror

        <div class="mt-5 flex flex-wrap items-center gap-2">
            <div class="flex rounded-full bg-ink-100 p-1 text-sm font-medium">
                <button type="button" wire:click="$set('onlyPending', true)" @class(['rounded-full px-3 py-1.5', 'bg-surface shadow-sm text-ink-900' => $onlyPending, 'text-ink-500' => ! $onlyPending])>
                    Sin precio @if ($pending > 0)<span class="ml-1 rounded-full bg-rose-100 px-1.5 text-xs text-rose-700">{{ $pending }}</span>@endif
                </button>
                <button type="button" wire:click="$set('onlyPending', false)" @class(['rounded-full px-3 py-1.5', 'bg-surface shadow-sm text-ink-900' => ! $onlyPending, 'text-ink-500' => $onlyPending])>Todos</button>
            </div>
            <input type="search" wire:model.live.debounce.400ms="search" placeholder="Buscar por nombre o referencia" class="field h-10 max-w-xs flex-1">
            <div class="ml-auto flex flex-wrap gap-2">
                <button type="button" wire:click="download" class="btn-ghost h-10">Descargar Excel</button>
                <label class="btn-ghost h-10 cursor-pointer">
                    <span wire:loading.remove wire:target="sheetFile">Subir Excel lleno</span>
                    <span wire:loading wire:target="sheetFile">Subiendo…</span>
                    <input type="file" wire:model="sheetFile" accept=".xlsx,.csv" class="sr-only">
                </label>
            </div>
        </div>

        <form wire:submit="save" class="mt-4">
            <div class="card overflow-x-auto">
                <table class="w-full min-w-[60rem] text-sm">
                    <thead class="border-b border-ink-100 text-left text-xs uppercase tracking-wide text-ink-500">
                        <tr>
                            <th class="px-3 py-3">Producto</th>
                            <th class="px-3 py-3">Referencia</th>
                            <th class="px-3 py-3">Categoría</th>
                            <th class="px-3 py-3 text-right">Tu costo ($)</th>
                            <th class="px-3 py-3 text-right">Precio sugerido al público ($)</th>
                            <th class="px-3 py-3 text-center">Disponible</th>
                            <th class="px-3 py-3 text-right">Cantidad</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-ink-100">
                        @php($currentPriority = null)
                        @forelse ($offers as $offer)
                            @php($product = $offer->variant->product)
                            {{-- Varias solicitudes en el mismo enlace: una sección por prioridad (D-34). --}}
                            @if ($priorities !== [] && ($priorities[$offer->id] ?? 0) !== $currentPriority)
                                @php($currentPriority = $priorities[$offer->id] ?? 0)
                                <tr wire:key="priority-{{ $currentPriority }}-{{ $offer->id }}" class="bg-ink-50">
                                    <td colspan="7" class="px-3 py-2.5">
                                        <span class="inline-flex items-center gap-2 text-sm font-bold">
                                            <span @class(['rounded-full px-2.5 py-0.5 text-xs text-white', 'bg-rose-600' => $currentPriority === 1, 'bg-amber-600' => $currentPriority === 2, 'bg-sky-600' => $currentPriority > 2, 'bg-ink-500' => $currentPriority === 0])>{{ $currentPriority === 0 ? 'Otros' : 'Prioridad '.$currentPriority }}</span>
                                            <span class="font-normal text-ink-500">{{ $currentPriority === 1 ? 'Primera solicitud: empieza por aquí' : ($currentPriority === 0 ? 'Resto de tus productos' : 'Solicitud adicional') }}</span>
                                        </span>
                                    </td>
                                </tr>
                            @endif
                            <tr wire:key="offer-{{ $offer->id }}">
                                <td class="px-3 py-2">
                                    <div class="flex items-center gap-3">
                                        @if ($image = $product?->primaryImage())
                                            {{-- Como en Productos: vista ampliada al pasar el cursor o tocar la foto. --}}
                                            <div class="shrink-0" x-data="{ open: false }">
                                                <img src="{{ $image->thumbUrl() }}" alt="" class="size-12 cursor-zoom-in rounded-lg bg-white object-contain" loading="lazy"
                                                     x-on:mouseenter="open = true" x-on:mouseleave="open = false" x-on:click.stop="open = ! open" x-on:click.outside="open = false">
                                                <template x-teleport="body">
                                                    <div x-show="open" x-transition.opacity style="display: none" class="pointer-events-none fixed inset-0 z-[60]">
                                                        <div class="absolute left-1/2 top-1/2 size-[min(420px,85vw)] -translate-x-1/2 -translate-y-1/2 rounded-3xl border border-black/10 bg-white p-3 shadow-2xl">
                                                            <img src="{{ $image->url() }}" alt="{{ $product->name }}" class="size-full rounded-2xl object-contain">
                                                        </div>
                                                    </div>
                                                </template>
                                            </div>
                                        @else
                                            <span class="size-12 shrink-0 rounded-lg bg-ink-100"></span>
                                        @endif
                                        <div class="min-w-0">
                                            <p class="font-semibold leading-snug">{{ $product?->name ?? $offer->supplier_product_name }}</p>
                                            <p class="text-xs text-ink-500">
                                                {{ $offer->code }}
                                                @if ($offer->cost_pending)<span class="ml-1 rounded-full bg-rose-50 px-1.5 font-medium text-rose-700">sin precio</span>@endif
                                            </p>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-3 py-2 font-medium whitespace-nowrap">@if (filled($product?->reference)){{ $product->reference }}@else<input type="text" wire:model="rows.{{ $offer->id }}.reference" maxlength="60" placeholder="Escríbela" title="Tu catálogo no trae referencia: escríbela si la tienes" aria-label="Referencia" class="field h-10 w-28 text-sm">@endif</td>
                                <td class="px-3 py-2 text-ink-600">{{ $product?->category?->name ?? '—' }}</td>
                                <td class="px-3 py-2"><input type="text" inputmode="numeric" wire:model="rows.{{ $offer->id }}.cost" placeholder="0" aria-label="Costo" class="field h-10 w-32 text-right"></td>
                                <td class="px-3 py-2"><input type="text" inputmode="numeric" wire:model="rows.{{ $offer->id }}.suggested_price" placeholder="Opcional" aria-label="Precio sugerido" class="field h-10 w-36 text-right"></td>
                                <td class="px-3 py-2 text-center"><input type="checkbox" wire:model="rows.{{ $offer->id }}.available" aria-label="Disponible" class="size-5 rounded accent-emerald-600"></td>
                                <td class="px-3 py-2"><input type="text" inputmode="numeric" wire:model="rows.{{ $offer->id }}.quantity" placeholder="Opcional" aria-label="Cantidad" class="field h-10 w-24 text-right"></td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="px-3 py-10 text-center text-ink-500">{{ $onlyPending ? '¡Listo! No tienes productos sin precio.' : 'No encontramos productos.' }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="sticky bottom-0 mt-4 flex flex-wrap items-center justify-between gap-3 bg-ink-50/90 py-3 backdrop-blur">
                <div class="text-sm"><x-load-more :paginator="$offers" noun="productos"/></div>
                <button type="submit" class="btn-primary h-12 px-8 text-base" wire:loading.attr="disabled" wire:target="save">
                    <span wire:loading.remove wire:target="save">Guardar</span>
                    <span wire:loading wire:target="save">Guardando…</span>
                </button>
            </div>
        </form>

        @if ($link)
            <p class="mt-2 text-center text-xs text-ink-400">Este enlace vence el {{ $link->expires_at->timezone('America/Bogota')->format('d/m/Y g:i a') }}. Toca «Guardar» antes de cerrar la página.</p>
        @endif
    @endif
</div>
