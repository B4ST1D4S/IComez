{{--
    Barra lateral que se contrae sola en escritorio y se despliega al pasar el cursor.
    Se abre encima del contenido (no lo empuja), con una animación suave.
    En celular no cambia nada: sigue el menú normal de Filament.
--}}
<style>
    @media (min-width: 64rem) {
        .fi-body-has-sidebar-collapsible-on-desktop .fi-main-ctn {
            padding-inline-start: var(--sidebar-collapsed-width);
        }

        .fi-body-has-sidebar-collapsible-on-desktop .fi-sidebar {
            position: fixed !important;
            overflow-x: hidden;
            transition:
                width 340ms cubic-bezier(0.22, 1, 0.36, 1),
                box-shadow 340ms ease,
                background-color 340ms ease;
            will-change: width;
        }

        .fi-body-has-sidebar-collapsible-on-desktop .fi-sidebar.fi-sidebar-open {
            box-shadow:
                0 24px 60px -12px rgb(2 6 23 / 0.28),
                0 0 0 1px color-mix(in oklab, var(--gray-950) 6%, transparent);
            background-color: color-mix(in oklab, var(--gray-50) 92%, transparent);
        }

        .dark .fi-body-has-sidebar-collapsible-on-desktop .fi-sidebar.fi-sidebar-open {
            box-shadow:
                0 24px 60px -12px rgb(0 0 0 / 0.6),
                0 0 0 1px rgb(255 255 255 / 0.06);
            background-color: color-mix(in oklab, var(--gray-950) 92%, transparent);
        }

        /* Los textos aparecen con un leve desvanecido en lugar de saltar. */
        .fi-body-has-sidebar-collapsible-on-desktop .fi-sidebar .fi-sidebar-item-label,
        .fi-body-has-sidebar-collapsible-on-desktop .fi-sidebar .fi-sidebar-group-label,
        .fi-body-has-sidebar-collapsible-on-desktop .fi-sidebar .fi-sidebar-item-badge-ctn {
            white-space: nowrap;
        }

        .fi-body-has-sidebar-collapsible-on-desktop .fi-sidebar.fi-sidebar-open .fi-sidebar-item-label,
        .fi-body-has-sidebar-collapsible-on-desktop .fi-sidebar.fi-sidebar-open .fi-sidebar-group-label,
        .fi-body-has-sidebar-collapsible-on-desktop .fi-sidebar.fi-sidebar-open .fi-sidebar-item-badge-ctn,
        .fi-body-has-sidebar-collapsible-on-desktop .fi-sidebar.fi-sidebar-open .fi-sidebar-group-collapse-btn {
            animation: icz-sidebar-label-in 300ms cubic-bezier(0.22, 1, 0.36, 1) 70ms both;
        }

        /* El botón de abrir/cerrar sobra: ahora se abre con el cursor. */
        .fi-body-has-sidebar-collapsible-on-desktop .fi-topbar .fi-topbar-open-collapse-sidebar-btn,
        .fi-body-has-sidebar-collapsible-on-desktop .fi-topbar .fi-topbar-close-collapse-sidebar-btn,
        .fi-body-has-sidebar-collapsible-on-desktop .fi-sidebar-open-collapse-sidebar-btn,
        .fi-body-has-sidebar-collapsible-on-desktop .fi-sidebar-close-collapse-sidebar-btn {
            display: none !important;
        }

        /* Sin globos de ayuda mientras el cursor está en la barra: los nombres ya se ven. */
        body.icz-sidebar-hovering [data-tippy-root]:has(.tippy-box[data-placement^="right"]) {
            display: none !important;
        }
    }

    @keyframes icz-sidebar-label-in {
        from { opacity: 0; transform: translateX(-6px); }
        to { opacity: 1; transform: translateX(0); }
    }

    @media (prefers-reduced-motion: reduce) {
        .fi-body-has-sidebar-collapsible-on-desktop .fi-sidebar,
        .fi-body-has-sidebar-collapsible-on-desktop .fi-sidebar * {
            transition: none !important;
            animation: none !important;
        }
    }
</style>

<script data-navigate-once>
    (() => {
        if (window.iczSidebarPeek) {
            return;
        }

        window.iczSidebarPeek = true;

        const desktop = window.matchMedia('(min-width: 64rem)');
        const OPEN_DELAY = 110;
        const CLOSE_DELAY = 280;
        let openTimer = null;
        let closeTimer = null;
        let hovering = false;

        const store = () => window.Alpine?.store('sidebar');
        const sidebar = () => document.getElementById('fi-main-sidebar');
        const enabled = () => desktop.matches && document.body.classList.contains('fi-body-has-sidebar-collapsible-on-desktop');

        const collapse = () => {
            if (enabled() && ! hovering && store()?.isOpen) {
                store().close();
            }
        };

        document.addEventListener('pointerover', (event) => {
            if (! enabled() || hovering || ! sidebar()?.contains(event.target)) {
                return;
            }

            hovering = true;
            document.body.classList.add('icz-sidebar-hovering');
            clearTimeout(closeTimer);
            openTimer = setTimeout(() => store()?.isOpen || store()?.open(), OPEN_DELAY);
        });

        document.addEventListener('pointerout', (event) => {
            const bar = sidebar();

            if (! enabled() || ! hovering || ! bar || bar.contains(event.relatedTarget)) {
                return;
            }

            hovering = false;
            document.body.classList.remove('icz-sidebar-hovering');
            clearTimeout(openTimer);
            closeTimer = setTimeout(collapse, CLOSE_DELAY);
        });

        /* Al entrar o cambiar de página arranca contraída, salvo que el cursor siga encima. */
        const start = () => {
            hovering = sidebar()?.matches(':hover') ?? false;
            document.body.classList.toggle('icz-sidebar-hovering', hovering);
            collapse();
        };

        if (store()) {
            start();
        } else {
            document.addEventListener('alpine:initialized', start);
        }

        document.addEventListener('livewire:navigated', start);
        desktop.addEventListener('change', start);
    })();
</script>
