{{-- Franja de beneficios (ADR-015). --}}
<section class="st-benefits mx-auto mt-12 max-w-7xl px-4 sm:mt-16 sm:px-6 lg:px-8">
    <div class="card grid divide-y divide-ink-200/60 sm:grid-cols-2 sm:divide-y-0 lg:grid-cols-4 lg:divide-x">
        @foreach ([
            ['icon' => 'heroicon-o-shield-check', 'title' => 'Pagas al confirmar', 'text' => 'Primero verificamos disponibilidad.'],
            ['icon' => 'heroicon-o-truck', 'title' => 'Entrega local', 'text' => 'Cali y municipios cercanos.'],
            ['icon' => 'heroicon-o-banknotes', 'title' => 'Paga como quieras', 'text' => 'Transferencia, Nequi o contra entrega.'],
            ['icon' => 'heroicon-o-chat-bubble-left-right', 'title' => 'Te acompañamos', 'text' => 'Atención directa por WhatsApp.'],
        ] as $benefit)
            <div class="flex items-start gap-3 p-5">
                <span class="grid size-10 shrink-0 place-items-center rounded-full bg-volt-50 text-volt-600"><x-dynamic-component :component="$benefit['icon']" class="size-5"/></span>
                <div>
                    <p class="text-sm font-semibold text-ink-900">{{ $benefit['title'] }}</p>
                    <p class="text-sm text-ink-500">{{ $benefit['text'] }}</p>
                </div>
            </div>
        @endforeach
    </div>
</section>
