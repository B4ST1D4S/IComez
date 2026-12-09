@php
    $progress = \App\Domain\Orders\OrderProgress::for($getRecord());
    $colors = ['done' => 'var(--success-500)', 'current' => 'var(--primary-500)', 'waiting' => 'var(--warning-400)', 'blocked' => 'var(--danger-500)', 'todo' => 'color-mix(in oklab, var(--gray-400) 35%, transparent)'];
    $toneText = ['success' => 'var(--success-600)', 'warning' => 'var(--warning-600)', 'danger' => 'var(--danger-600)', 'info' => 'var(--info-600)', 'gray' => 'var(--gray-500)'];
@endphp
{{-- Progreso del pedido en la lista: un segmento por paso y la frase del momento. --}}
<div style="display:flex; flex-direction:column; gap:.3rem; min-width:9.5rem; padding:.25rem 0"
     title="{{ collect($progress['steps'])->map(fn ($step) => ($step['state'] === 'done' ? '✓ ' : '· ').$step['label'].($step['detail'] ? ' ('.$step['detail'].')' : ''))->implode("\n") }}">
    <span style="font-size:.8rem; font-weight:600; color:{{ $toneText[$progress['tone']] }}">{{ $progress['headline'] }}</span>
    <span style="display:flex; gap:3px" aria-label="{{ $progress['done'] }} de {{ $progress['total'] }} pasos">
        @foreach ($progress['steps'] as $step)
            <span style="flex:1; height:.35rem; border-radius:999px; background:{{ $colors[$step['state']] }}"></span>
        @endforeach
    </span>
</div>
