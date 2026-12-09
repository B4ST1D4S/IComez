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

    /* La barra superior y la lateral dejan ver el fondo, como el encabezado de la tienda. */
    .fi-topbar, .fi-topbar > nav, .fi-sidebar { background-color: color-mix(in oklab, var(--gray-50) 82%, transparent); backdrop-filter: blur(16px); }
    .dark .fi-topbar, .dark .fi-topbar > nav, .dark .fi-sidebar { background-color: color-mix(in oklab, var(--gray-950) 82%, transparent); }
</style>
