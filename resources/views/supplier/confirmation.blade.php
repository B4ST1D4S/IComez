@php
    /** @var \App\Models\SupplierConfirmation $confirmation */
    $answered = $confirmation->responded_at !== null;
    $expired = $confirmation->isExpired();
    $closed = $order->status !== \App\Enums\OrderStatus::Pending;
@endphp
{{-- Confirmación de existencias para el proveedor (ADR-018): un toque por producto, sin cuenta. --}}
<!DOCTYPE html>
<html lang="es-CO" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="no-referrer">
    <title>Confirmar existencias · IComez</title>
    <link rel="icon" href="{{ app(\App\Support\Brand::class)->faviconUrl() }}">
    @fonts
    @vite(['resources/css/app.css'])
</head>
<body class="min-h-full bg-ink-50">
    <main class="mx-auto max-w-lg px-4 py-8">
        <div class="flex items-center gap-2"><x-store.logo/></div>

        <h1 class="mt-6 font-display text-2xl font-semibold tracking-tight">Hola, {{ $confirmation->supplier->name }}</h1>
        <p class="mt-1 text-sm text-ink-500">Pedido {{ $order->code }} · ¿tienes estos productos disponibles para despachar?</p>

        @if (session('status'))
            <div class="mt-5 rounded-2xl bg-emerald-50 p-4 text-sm font-medium text-emerald-800">{{ session('status') }}</div>
        @endif

        @error('items')
            <div class="mt-5 rounded-2xl bg-rose-50 p-4 text-sm font-medium text-rose-700">{{ $message }}</div>
        @enderror

        @if ($closed || ($expired && ! $answered))
            <div class="card mt-6 p-5 text-sm text-ink-600">
                {{ $closed ? 'Este pedido ya se gestionó. ¡Gracias!' : 'Este enlace venció. IComez te enviará uno nuevo si hace falta.' }}
            </div>
        @endif

        <form method="post" action="{{ route('supplier.confirmation.respond', $confirmation->token) }}" class="mt-6 space-y-3">
            @csrf
            @unless ($closed || $expired)
                {{-- Atajo: marcar todos los productos de una vez (luego se puede cambiar uno a uno). --}}
                <div class="grid grid-cols-2 gap-2">
                    <button type="button" data-mark-all="yes" class="flex h-12 items-center justify-center gap-2 rounded-xl bg-emerald-600 text-sm font-semibold text-white transition hover:bg-emerald-700">
                        <x-heroicon-m-check-circle class="size-5"/> Todo disponible
                    </button>
                    <button type="button" data-mark-all="no" class="flex h-12 items-center justify-center gap-2 rounded-xl border-2 border-ink-200 bg-white text-sm font-semibold text-ink-700 transition hover:border-rose-400 hover:text-rose-700">
                        <x-heroicon-m-x-circle class="size-5"/> Nada disponible
                    </button>
                </div>
                <p class="text-center text-xs text-ink-500">O marca producto por producto:</p>
            @endunless
            @foreach ($confirmation->items as $item)
                @php($current = old('items.'.$item['order_item_id'], $item['available'] === null ? null : ($item['available'] ? 'yes' : 'no')))
                <fieldset class="card p-4" @disabled($closed || $expired)>
                    <legend class="sr-only">{{ $item['name'] }}</legend>
                    <p class="font-semibold leading-snug">{{ $item['name'] }}</p>
                    <p class="mt-0.5 text-sm text-ink-500">Cantidad: <strong class="text-ink-800">{{ $item['quantity'] }}</strong>@if ($item['reference']) · Ref. {{ $item['reference'] }}@endif</p>
                    <div class="mt-3 grid grid-cols-2 gap-2">
                        @foreach (['yes' => ['Sí hay', 'peer-checked:border-emerald-500 peer-checked:bg-emerald-50 peer-checked:text-emerald-800'], 'no' => ['No hay', 'peer-checked:border-rose-500 peer-checked:bg-rose-50 peer-checked:text-rose-800']] as $value => [$label, $checked])
                            <label class="block cursor-pointer">
                                <input type="radio" name="items[{{ $item['order_item_id'] }}]" value="{{ $value }}" class="peer sr-only" @checked($current === $value) required>
                                <span class="flex h-12 items-center justify-center rounded-xl border-2 border-ink-200 text-sm font-semibold transition {{ $checked }}">{{ $label }}</span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>
            @endforeach

            @unless ($closed || $expired)
                <label class="block">
                    <span class="field-label">Nota (opcional)</span>
                    <input type="text" name="note" maxlength="250" class="field" value="{{ old('note', $confirmation->response_note) }}" placeholder="Ej. solo hay 1, llega el viernes…">
                </label>
                <button type="submit" class="btn-primary h-12 w-full justify-center text-base">{{ $answered ? 'Actualizar respuesta' : 'Enviar respuesta' }}</button>
                <p class="text-center text-xs text-ink-400">Este enlace vence el {{ $confirmation->expires_at->timezone('America/Bogota')->format('d/m/Y g:i a') }}.</p>
            @endunless
        </form>
    </main>
    <script>
        document.querySelectorAll('[data-mark-all]').forEach((button) => button.addEventListener('click', () => {
            document.querySelectorAll('input[type=radio][value="' + button.dataset.markAll + '"]').forEach((radio) => { radio.checked = true; });
        }));
    </script>
</body>
</html>
