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

    /* Barra de desplazamiento fina: invisible en reposo, aparece al desplazarse o al acercar el cursor al borde. */
    .fi-sidebar-nav {
        scrollbar-width: thin;
        scrollbar-color: transparent transparent;
        transition: scrollbar-color 450ms ease;
    }

    .fi-sidebar-nav.icz-scroll-visible {
        scrollbar-color: color-mix(in oklab, var(--primary-500) 55%, transparent) transparent;
    }

    /* La barra de la página también, fina y discreta con el color del tema. */
    html {
        scrollbar-width: thin;
        scrollbar-color: color-mix(in oklab, var(--gray-400) 45%, transparent) transparent;
    }

    html.dark {
        scrollbar-color: color-mix(in oklab, var(--gray-600) 60%, transparent) transparent;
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

        const GROUP = '.fi-sidebar-group.fi-collapsible[data-group-label]:not([data-group-label=""])';
        let lastTarget = null;
        let lastY = 0;
        let hoveredGroup = null;
        let groupTimer = null;

        const groups = () => [...document.querySelectorAll(`#fi-main-sidebar .fi-sidebar-nav ${GROUP}`)];
        const labelOf = (group) => group.dataset.groupLabel;
        const isActive = (group) => group.classList.contains('fi-active');

        /** Deja abierto solo el grupo de la página actual (y el indicado, si lo hay). */
        const keepOnly = (keep = null) => {
            const s = store();

            if (s) {
                s.collapsedGroups = groups().filter((g) => g !== keep && ! isActive(g)).map(labelOf);
            }
        };

        /** Abre el grupo y recoge los de abajo: lo que está bajo el cursor no se mueve. */
        const expandGroup = (group) => {
            const s = store();
            const list = groups();
            const collapsed = new Set(s.collapsedGroups ?? []);

            collapsed.delete(labelOf(group));
            list.slice(list.indexOf(group) + 1).forEach((g) => isActive(g) || collapsed.add(labelOf(g)));
            s.collapsedGroups = [...collapsed];
        };

        /** Barra de desplazamiento visible un momento y luego se desvanece. */
        const showScroll = (nav, ms = 1000) => {
            if (! nav || nav.scrollHeight <= nav.clientHeight) {
                return;
            }

            nav.classList.add('icz-scroll-visible');
            clearTimeout(nav.iczScrollTimer);
            nav.iczScrollTimer = setTimeout(() => nav.classList.remove('icz-scroll-visible'), ms);
        };

        const openSidebar = () => {
            const s = store();

            if (! s || s.isOpen) {
                return;
            }

            /* Al desplegar se recogen los grupos que están debajo del cursor; los de arriba quedan quietos. */
            const below = new Set();
            groups().forEach((g) => {
                const hovered = g.contains(lastTarget);

                if (! hovered && ! isActive(g) && g.getBoundingClientRect().top > lastY) {
                    below.add(labelOf(g));
                }
            });
            s.collapsedGroups = [...below];
            hoveredGroup = lastTarget?.closest?.(GROUP) ?? null;
            s.open();
            setTimeout(() => showScroll(sidebar()?.querySelector('.fi-sidebar-nav'), 1300), 380);
        };

        const collapse = () => {
            if (enabled() && ! hovering && store()?.isOpen) {
                store().close();
                hoveredGroup = null;
            }
        };

        document.addEventListener('pointerover', (event) => {
            if (! enabled() || ! sidebar()?.contains(event.target)) {
                return;
            }

            lastTarget = event.target;
            lastY = event.clientY;

            if (store()?.isOpen) {
                const group = event.target.closest(GROUP);

                if (group !== hoveredGroup) {
                    hoveredGroup = group;
                    clearTimeout(groupTimer);

                    if (group) {
                        groupTimer = setTimeout(() => expandGroup(group), 170);
                    }
                }
            }

            if (hovering) {
                return;
            }

            hovering = true;
            document.body.classList.add('icz-sidebar-hovering');
            clearTimeout(closeTimer);
            openTimer = setTimeout(openSidebar, OPEN_DELAY);
        });

        document.addEventListener('pointerout', (event) => {
            const bar = sidebar();

            if (! enabled() || ! hovering || ! bar || bar.contains(event.relatedTarget)) {
                return;
            }

            hovering = false;
            document.body.classList.remove('icz-sidebar-hovering');
            clearTimeout(openTimer);
            clearTimeout(groupTimer);
            closeTimer = setTimeout(collapse, CLOSE_DELAY);
        });

        document.addEventListener('pointermove', (event) => {
            const nav = event.target.closest?.('.fi-sidebar-nav');

            if (nav && nav.getBoundingClientRect().right - event.clientX < 18) {
                showScroll(nav, 1200);
            }
        }, { passive: true });

        document.addEventListener('scroll', (event) => {
            if (event.target.classList?.contains('fi-sidebar-nav')) {
                showScroll(event.target);
            }
        }, { capture: true, passive: true });

        /* Celular: acordeón. Al tocar un grupo se abre y los demás se recogen. */
        document.addEventListener('click', (event) => {
            const button = event.target.closest?.('#fi-main-sidebar .fi-sidebar-group-btn');

            if (desktop.matches || ! button) {
                return;
            }

            const group = button.closest(GROUP);

            setTimeout(() => {
                if (! group || store()?.groupIsCollapsed(labelOf(group))) {
                    return;
                }

                store().collapsedGroups = groups().filter((g) => g !== group).map(labelOf);
                setTimeout(() => button.scrollIntoView({ block: 'nearest', behavior: 'smooth' }), 230);
            });
        });

        let watching = false;

        /* Celular: al abrir el menú solo queda abierto el grupo de la página actual. */
        const watchMobileMenu = () => {
            if (watching || ! window.Alpine?.effect || ! store()) {
                return;
            }

            watching = true;
            window.Alpine.effect(() => {
                const open = store().isOpen;

                if (open && ! desktop.matches) {
                    keepOnly();
                }
            });
        };

        /* Al entrar o cambiar de página arranca contraída, salvo que el cursor siga encima. */
        const start = () => {
            hovering = sidebar()?.matches(':hover') ?? false;
            document.body.classList.toggle('icz-sidebar-hovering', hovering);
            watchMobileMenu();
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
