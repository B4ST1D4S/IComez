@props(['theme'])
{{-- Aviso de vista previa (ADR-019): solo lo ve quien la abrió; la tienda publicada no cambia. --}}
<div class="keep-dark fixed bottom-[calc(1rem+env(safe-area-inset-bottom))] left-1/2 z-[60] flex -translate-x-1/2 items-center gap-2 rounded-full bg-ink-950/95 py-1.5 pr-1.5 pl-4 text-xs text-white shadow-2xl ring-1 ring-white/15 backdrop-blur max-lg:bottom-[calc(10rem+env(safe-area-inset-bottom))]" role="status">
    <x-heroicon-m-eye class="size-4 text-pulse-300"/>
    <span>Vista previa: <strong>{{ $theme->getLabel() }}</strong> · solo tú la ves</span>
    <a href="{{ route('store.theme-preview.stop') }}" class="rounded-full bg-white/15 px-3 py-1.5 font-semibold hover:bg-white/25">Salir</a>
</div>
