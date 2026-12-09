@props(['palettes' => [], 'current', 'signedIn' => false, 'offersPalettes' => false, 'previewAll' => false])
{{--
    Selector rápido de apariencia (ADR-015): modo claro, oscuro o automático para todos y,
    para el cliente registrado, las paletas que habilitó el administrador. Se aplica al
    instante; con sesión iniciada también se guarda en la cuenta.
--}}
<div class="relative" x-data="{
        open: false,
        mode: localStorage.getItem('icomez-theme') ?? document.documentElement.dataset.accountMode ?? 'system',
        palette: @js($current->value),
        save(data) {
            if (! @js($signedIn)) return;
            fetch(@js(route('store.appearance')), {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': @js(csrf_token()) },
                body: JSON.stringify(data),
            });
        },
        setMode(mode) {
            this.mode = mode;
            localStorage.setItem('icomez-theme', mode);
            document.documentElement.dataset.accountMode = mode;
            window.icomezApplyTheme();
            this.save({ mode });
        },
        setPalette(palette) {
            this.palette = palette;
            document.documentElement.dataset.palette = palette;
            this.save({ palette });
        },
     }" @click.outside="open = false" @keydown.escape="open = false">
    <button type="button" @click="open = ! open" x-bind:aria-expanded="open" aria-label="Apariencia de la tienda" title="Apariencia"
            class="grid size-10 place-items-center rounded-full text-ink-700 transition hover:bg-ink-100">
        <x-heroicon-o-moon class="size-5 dark:hidden"/>
        <x-heroicon-o-sun class="hidden size-5 dark:block"/>
    </button>

    <div x-cloak x-show="open" x-transition.origin.top.right
         class="absolute top-full right-0 z-50 mt-2 w-72 rounded-2xl border border-ink-200/70 bg-surface p-3 shadow-2xl max-sm:fixed max-sm:inset-x-3 max-sm:top-14 max-sm:w-auto">
        <p class="px-1 text-xs font-semibold tracking-[0.16em] text-ink-500 uppercase">Modo</p>
        <div class="mt-2 grid grid-cols-3 gap-1.5 rounded-xl bg-ink-100 p-1 text-xs font-medium">
            @foreach (['light' => ['Claro', 'heroicon-o-sun'], 'dark' => ['Oscuro', 'heroicon-o-moon'], 'system' => ['Automático', 'heroicon-o-device-phone-mobile']] as $value => [$label, $icon])
                <button type="button" @click="setMode(@js($value))"
                        class="flex flex-col items-center gap-1 rounded-lg py-2 transition"
                        x-bind:class="mode === @js($value) ? 'bg-surface text-ink-900 shadow-sm' : 'text-ink-500 hover:text-ink-800'">
                    <x-dynamic-component :component="$icon" class="size-4"/>{{ $label }}
                </button>
            @endforeach
        </div>

        @if ($palettes !== [])
            <p class="mt-4 px-1 text-xs font-semibold tracking-[0.16em] text-ink-500 uppercase">Paleta</p>
            <div class="mt-2 space-y-1">
                @foreach ($palettes as $palette)
                    @php($colors = $palette->swatches())
                    <button type="button" @click="setPalette(@js($palette->value))"
                            class="flex w-full items-center gap-3 rounded-xl px-2.5 py-2 text-left text-sm transition hover:bg-ink-50"
                            x-bind:class="palette === @js($palette->value) && 'bg-volt-50 ring-1 ring-volt-200'">
                        <span class="flex -space-x-1.5">
                            @foreach ($colors as $color)
                                <span class="size-5 rounded-full border-2 border-surface" style="background: {{ $color }}"></span>
                            @endforeach
                        </span>
                        <span class="flex-1 font-medium">{{ $palette->getLabel() }}</span>
                        <span x-show="palette === @js($palette->value)"><x-heroicon-m-check class="size-4 text-volt-600"/></span>
                    </button>
                @endforeach
            </div>
            <p class="mt-2 px-1 text-[11px] leading-relaxed text-ink-400">
                @if ($previewAll)
                    Vista previa del administrador: solo tú ves este cambio. Los clientes ven la paleta de la tienda o las que habilites en <a href="{{ \App\Filament\Resources\StoreSections\StoreSectionResource::getUrl() }}" class="font-medium text-volt-600 underline">Diseño de la tienda</a>.
                @else
                    La paleta se aplica en el tema claro y queda guardada en tu cuenta.
                @endif
            </p>
        @elseif (! $signedIn && $offersPalettes)
            <p class="mt-3 px-1 text-[11px] leading-relaxed text-ink-400"><a href="{{ route('store.login') }}" class="font-medium text-volt-600 underline">Ingresa</a> para elegir entre más paletas de colores.</p>
        @endif
    </div>
</div>
