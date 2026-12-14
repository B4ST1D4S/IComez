@php
    /** @var \App\Enums\StorePalette $palette */
    [$glowLight, $glowDark] = $palette->panelGlow();
@endphp
{{--
    Identidad de la tienda en el panel (ADR-015): títulos en Sora, la paleta del usuario
    (colores vía AdminPanelProvider) y sus difuminados de fondo en claro y oscuro.
--}}
@fonts
<style>
    .fi-body {
        background-image:
            radial-gradient(42rem 32rem at 100% -6rem, {{ $glowLight }}, transparent 70%),
            radial-gradient(36rem 30rem at -8rem 70%, {{ $glowLight }}, transparent 72%);
        background-attachment: fixed;
    }

    .dark .fi-body {
        background-image:
            radial-gradient(42rem 32rem at 100% -6rem, {{ $glowDark }}, transparent 70%),
            radial-gradient(36rem 30rem at -8rem 70%, {{ $glowDark }}, transparent 72%);
    }

    .fi-header-heading, .fi-section-header-heading, .fi-modal-heading, .fi-wi-stats-overview-stat-value, .fi-simple-header-heading {
        font-family: 'Sora', 'Inter', ui-sans-serif, system-ui, sans-serif;
        letter-spacing: -0.02em;
    }

    .icz-brand-accent { color: var(--primary-600); }
    .dark .icz-brand-accent { color: var(--primary-400); }

    /* Tarjetas del inicio que abren un detalle con un clic (por ejemplo, «Visitas a la tienda»). */
    .icz-stat-detail { position: relative; cursor: pointer; transition: transform 220ms cubic-bezier(0.22, 1, 0.36, 1), box-shadow 220ms ease; }
    .icz-stat-detail:hover, .icz-stat-detail:focus-visible { transform: translateY(-2px); box-shadow: 0 0 0 1px color-mix(in oklab, var(--primary-500) 45%, transparent), 0 12px 30px -12px color-mix(in oklab, var(--primary-500) 40%, transparent); outline: none; }
    .icz-stat-detail::after { content: 'Ver detalle →'; position: absolute; top: 1.1rem; inset-inline-end: 1.25rem; font-size: 0.75rem; font-weight: 600; color: var(--primary-600); opacity: 0.85; transition: opacity 200ms ease, transform 200ms ease; }
    .dark .icz-stat-detail::after { color: var(--primary-400); }
    .icz-stat-detail:hover::after { opacity: 1; transform: translateX(2px); }

    /* La barra superior y la lateral dejan ver el fondo, como el encabezado de la tienda. */
    .fi-topbar, .fi-topbar > nav, .fi-sidebar { background-color: color-mix(in oklab, var(--gray-50) 82%, transparent); backdrop-filter: blur(16px); }
    .dark .fi-topbar, .dark .fi-topbar > nav, .dark .fi-sidebar { background-color: color-mix(in oklab, var(--gray-950) 82%, transparent); }
</style>
