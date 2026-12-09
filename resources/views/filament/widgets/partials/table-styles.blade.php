@once
    {{-- Estilos de las tablas de los widgets del inicio (el panel no compila clases propias). --}}
    <style>
        .icz-scroll { overflow-x: auto; margin: 0 -.25rem; }
        .icz-table { width: 100%; border-collapse: collapse; font-size: .875rem; }
        .icz-table th { padding: .5rem .5rem; text-align: left; font-size: .72rem; font-weight: 600; letter-spacing: .06em; text-transform: uppercase; color: var(--gray-500); border-bottom: 1px solid color-mix(in oklab, var(--gray-400) 25%, transparent); }
        .icz-table td { padding: .6rem .5rem; border-bottom: 1px solid color-mix(in oklab, var(--gray-400) 14%, transparent); vertical-align: middle; }
        .icz-table tr:last-child td { border-bottom: 0; }
        .icz-end { text-align: right !important; white-space: nowrap; }
        .icz-strong { font-weight: 700; }
        .icz-muted { color: var(--gray-500); }
        .icz-name { font-weight: 600; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; max-width: 14rem; }
        .icz-rank { display: flex; align-items: center; gap: .65rem; }
        .icz-rank-n { flex: none; display: grid; place-items: center; width: 1.7rem; height: 1.7rem; border-radius: 999px; font-size: .78rem; font-weight: 700; background: color-mix(in oklab, var(--primary-500) 14%, transparent); color: var(--primary-600); }
        .dark .icz-rank-n { color: var(--primary-300); }
        .icz-bar { margin-top: .35rem; height: .3rem; border-radius: 999px; background: color-mix(in oklab, var(--gray-400) 18%, transparent); overflow: hidden; }
        .icz-bar span { display: block; height: 100%; border-radius: 999px; background: linear-gradient(90deg, var(--primary-400), var(--primary-600)); }
        .icz-empty { font-size: .875rem; color: var(--gray-500); }
    </style>
@endonce
