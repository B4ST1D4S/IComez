@php
    /*
     * Aviso en todo el panel (ADR-002): la cola de trabajos no está corriendo. Solo para quien
     * puede ver el estado del sistema. Sin la cola no bajan las fotos ni corren las
     * sincronizaciones en segundo plano (Treinta).
     */
    $user = auth()->user();
    $status = app(\App\Support\SystemStatus::class);
    $show = $user?->can('system.view') && $status->queueLooksStalled();
    $pending = $show ? $status->pendingJobs() : null;
@endphp
@if ($show)
    <div role="alert" style="margin: 0 0 1rem; display: flex; align-items: flex-start; gap: .75rem; padding: .85rem 1rem; border-radius: .75rem; border: 1px solid rgb(245 158 11 / .45); background: rgb(245 158 11 / .12); font-size: .875rem; line-height: 1.45">
        <x-filament::icon icon="heroicon-o-exclamation-triangle" style="width: 1.25rem; height: 1.25rem; flex: none; color: rgb(217 119 6)"/>
        <div>
            <strong>La cola de trabajos no está corriendo:</strong>
            hay {{ $pending ?? 'varias' }} {{ $pending === 1 ? 'tarea esperando' : 'tareas esperando' }} (fotos de productos, sincronizaciones).
            Abre la ventana de la cola ejecutando <code>c:\proyect\tools\iniciar-icomez.ps1</code> desde tu PowerShell y déjala abierta.
            <a href="{{ \App\Filament\Pages\SystemStatusPage::getUrl() }}" style="text-decoration: underline">Ver estado del sistema</a>
        </div>
    </div>
@endif
