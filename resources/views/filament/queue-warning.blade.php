@php
    /*
     * Aviso en todo el panel (ADR-002) sobre la cola de trabajos, solo para quien puede ver el estado del sistema.
     * Amarillo si está detenida (sin ella no bajan las fotos ni corren las sincronizaciones);
     * una línea informativa si está trabajando con tareas acumuladas.
     */
    $user = auth()->user();
    $status = app(\App\Support\SystemStatus::class);
    $canView = $user?->can('system.view') ?? false;
    $stalled = $canView && $status->queueLooksStalled();
    $pending = $canView ? $status->pendingJobs() : null;
    $working = $canView && ! $stalled && ($pending ?? 0) > 0 && $status->queueWorkerAlive();
@endphp
@if ($stalled)
    <div role="alert" style="margin: 0 0 1rem; display: flex; align-items: flex-start; gap: .75rem; padding: .85rem 1rem; border-radius: .75rem; border: 1px solid rgb(245 158 11 / .45); background: rgb(245 158 11 / .12); font-size: .875rem; line-height: 1.45">
        <x-filament::icon icon="heroicon-o-exclamation-triangle" style="width: 1.25rem; height: 1.25rem; flex: none; color: rgb(217 119 6)"/>
        <div>
            <strong>La cola de trabajos no está corriendo:</strong>
            hay {{ $pending ?? 'varias' }} {{ $pending === 1 ? 'tarea esperando' : 'tareas esperando' }} (fotos de productos, sincronizaciones).
            {{ \App\Support\SystemStatus::queueFixHint() }}
            <a href="{{ \App\Filament\Pages\SystemStatusPage::getUrl() }}" style="text-decoration: underline">Ver estado del sistema</a>
        </div>
    </div>
@elseif ($working)
    <div role="status" style="margin: 0 0 1rem; display: flex; align-items: center; gap: .6rem; padding: .55rem .9rem; border-radius: .75rem; border: 1px solid rgb(59 130 246 / .35); background: rgb(59 130 246 / .08); font-size: .8125rem">
        <x-filament::icon icon="heroicon-o-arrow-path" style="width: 1rem; height: 1rem; flex: none; color: rgb(59 130 246)"/>
        <span>Procesando en segundo plano: {{ $pending }} {{ $pending === 1 ? 'tarea pendiente' : 'tareas pendientes' }} (fotos de productos, sincronizaciones). No tienes que hacer nada.</span>
    </div>
@endif
