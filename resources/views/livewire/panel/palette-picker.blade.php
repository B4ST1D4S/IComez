{{-- Paleta de colores del menú de usuario del panel (ADR-015). --}}
<div>
    @if (count($palettes) > 1)
        <style>
            .icz-pal { padding: 0.35rem 0.5rem 0.5rem; border-top: 1px solid var(--gray-200); }
            .dark .icz-pal { border-top-color: rgb(255 255 255 / 0.08); }
            .icz-pal-title { padding: 0.25rem 0.5rem 0.35rem; font-size: 0.72rem; font-weight: 600; color: var(--gray-500); }
            .icz-pal-btn { display: flex; width: 100%; align-items: center; gap: 0.6rem; padding: 0.4rem 0.5rem; border-radius: 0.5rem; font-size: 0.85rem; text-align: left; color: var(--gray-700); }
            .dark .icz-pal-btn { color: var(--gray-200); }
            .icz-pal-btn:hover { background: var(--gray-100); }
            .dark .icz-pal-btn:hover { background: rgb(255 255 255 / 0.05); }
            .icz-pal-btn.is-on { background: color-mix(in oklab, var(--primary-500) 12%, transparent); box-shadow: inset 0 0 0 1px color-mix(in oklab, var(--primary-500) 35%, transparent); }
            .icz-pal-btn[disabled] { opacity: 0.6; cursor: wait; }
            .icz-pal-dots { display: flex; }
            .icz-pal-dots span { width: 1rem; height: 1rem; margin-left: -0.3rem; border-radius: 999px; border: 2px solid var(--gray-50); }
            .dark .icz-pal-dots span { border-color: var(--gray-900); }
            .icz-pal-dots span:first-child { margin-left: 0; }
            .icz-pal-check { margin-left: auto; width: 1rem; height: 1rem; color: var(--primary-600); }
            .dark .icz-pal-check { color: var(--primary-400); }
        </style>
        <div class="icz-pal">
            <p class="icz-pal-title">Paleta de colores</p>
            @foreach ($palettes as $palette)
                <button type="button" @class(['icz-pal-btn', 'is-on' => $palette === $current])
                        wire:click="choose('{{ $palette->value }}')" wire:loading.attr="disabled">
                    <span class="icz-pal-dots" aria-hidden="true">
                        @foreach ($palette->swatches() as $color)<span style="background: {{ $color }}"></span>@endforeach
                    </span>
                    <span>{{ $palette->getLabel() }}</span>
                    @if ($palette === $current)
                        <svg class="icz-pal-check" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M16.7 5.3a1 1 0 0 1 0 1.4l-8 8a1 1 0 0 1-1.4 0l-4-4a1 1 0 1 1 1.4-1.4L8 12.6l7.3-7.3a1 1 0 0 1 1.4 0Z" clip-rule="evenodd"/></svg>
                    @endif
                </button>
            @endforeach
        </div>
    @endif
</div>
