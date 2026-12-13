{{--
    Barra lateral que se contrae sola en escritorio y se despliega al pasar el cursor.
    Se abre encima del contenido (no lo empuja), con una animación suave.
    Los grupos funcionan como acordeón: solo uno abierto. En escritorio se abren al posar
    el cursor en su título; en celular, al tocarlo.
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

    /* Acordeón de grupos: apertura fluida, opciones que entran en cascada y una línea de acento. */
    .fi-sidebar-group-items {
        transition-duration: 420ms !important;
        transition-timing-function: cubic-bezier(0.22, 1, 0.36, 1) !important;
    }

    .fi-sidebar-open .fi-sidebar-group-items {
        position: relative;
    }

    .fi-sidebar-open .fi-sidebar-group:not(.fi-collapsed) > .fi-sidebar-group-items::before {
        content: '';
        position: absolute;
        inset-block: 0.25rem;
        inset-inline-start: 0;
        width: 2px;
        border-radius: 9999px;
        background: linear-gradient(to bottom, var(--primary-500), color-mix(in oklab, var(--primary-500) 0%, transparent));
        transform-origin: top;
        animation: icz-group-rail 520ms cubic-bezier(0.22, 1, 0.36, 1) both;
    }

    .fi-sidebar-open .fi-sidebar-group:not(.fi-collapsed) > .fi-sidebar-group-items > li {
        animation: icz-group-item-in 380ms cubic-bezier(0.22, 1, 0.36, 1) both;
    }

    .fi-sidebar-open .fi-sidebar-group-items > li:nth-child(2) { animation-delay: 35ms; }
    .fi-sidebar-open .fi-sidebar-group-items > li:nth-child(3) { animation-delay: 70ms; }
    .fi-sidebar-open .fi-sidebar-group-items > li:nth-child(4) { animation-delay: 105ms; }
    .fi-sidebar-open .fi-sidebar-group-items > li:nth-child(5) { animation-delay: 140ms; }
    .fi-sidebar-open .fi-sidebar-group-items > li:nth-child(6) { animation-delay: 175ms; }
    .fi-sidebar-open .fi-sidebar-group-items > li:nth-child(n + 7) { animation-delay: 210ms; }

    .fi-sidebar-group-btn .fi-sidebar-group-label,
    .fi-sidebar-group-btn .fi-icon {
        transition: color 300ms ease;
    }

    .fi-sidebar-group-collapse-btn {
        transition: transform 420ms cubic-bezier(0.22, 1, 0.36, 1) !important;
    }

    .fi-sidebar-open .fi-sidebar-group:not(.fi-collapsed) > .fi-sidebar-group-btn .fi-sidebar-group-label {
        color: var(--primary-600);
    }

    .dark .fi-sidebar-open .fi-sidebar-group:not(.fi-collapsed) > .fi-sidebar-group-btn .fi-sidebar-group-label {
        color: var(--primary-400);
    }

    @keyframes icz-group-item-in {
        from { opacity: 0; transform: translateY(-4px); filter: blur(2px); }
        to { opacity: 1; transform: translateY(0); filter: blur(0); }
    }

    @keyframes icz-group-rail {
        from { transform: scaleY(0); opacity: 0; }
        to { transform: scaleY(1); opacity: 1; }
    }

    @keyframes icz-sidebar-label-in {
        from { opacity: 0; transform: translateX(-6px); }
        to { opacity: 1; transform: translateX(0); }
    }

    @media (prefers-reduced-motion: reduce) {
        .fi-sidebar,
        .fi-sidebar * {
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
        const GROUP_DELAY = 140;
        const GROUP = '.fi-sidebar-group.fi-collapsible[data-group-label]:not([data-group-label=""])';

        let openTimer = null;
        let closeTimer = null;
        let groupTimer = null;
        let hovering = false;
        let lastTarget = null;
        let pointer = { x: 0, y: 0 };
        let lock = null;

        const store = () => window.Alpine?.store('sidebar');
        const sidebar = () => document.getElementById('fi-main-sidebar');
        const nav = () => sidebar()?.querySelector('.fi-sidebar-nav');
        const enabled = () => desktop.matches && document.body.classList.contains('fi-body-has-sidebar-collapsible-on-desktop');
        const groups = () => [...document.querySelectorAll(`#fi-main-sidebar .fi-sidebar-nav ${GROUP}`)];
        const labelOf = (group) => group.dataset.groupLabel;
        const activeGroup = () => groups().find((g) => g.classList.contains('fi-active')) ?? null;

        /**
         * Mientras los grupos se abren y cierran, mantiene el elemento bajo el cursor
         * en el mismo lugar desplazando la lista; así nada "salta" debajo del puntero.
         */
        const holdInPlace = (element) => {
            const list = nav();

            if (! list || ! element) {
                return;
            }

            const top = element.getBoundingClientRect().top;
            const until = performance.now() + 560;

            const step = () => {
                const drift = element.getBoundingClientRect().top - top;

                if (Math.abs(drift) > 0.5) {
                    list.scrollTop += drift;
                }

                if (performance.now() < until) {
                    requestAnimationFrame(step);
                }
            };

            requestAnimationFrame(step);
        };

        /** Acordeón: deja abierto solo el grupo indicado y recoge todos los demás. */
        const openOnly = (group, anchor = null) => {
            const s = store();

            if (! s) {
                return;
            }

            holdInPlace(anchor);
            s.collapsedGroups = groups().filter((g) => g !== group).map(labelOf);

            /* Tras un cambio, espera a que el cursor se mueva de verdad antes de abrir otro grupo. */
            lock = { ...pointer, until: performance.now() + 450 };
        };

        const isLocked = () => lock && (performance.now() < lock.until || Math.hypot(pointer.x - lock.x, pointer.y - lock.y) < 10);

        /** Barra de desplazamiento visible un momento y luego se desvanece. */
        const showScroll = (list, ms = 1000) => {
            if (! list || list.scrollHeight <= list.clientHeight) {
                return;
            }

            list.classList.add('icz-scroll-visible');
            clearTimeout(list.iczScrollTimer);
            list.iczScrollTimer = setTimeout(() => list.classList.remove('icz-scroll-visible'), ms);
        };

        const openSidebar = () => {
            const s = store();

            if (! s || s.isOpen) {
                return;
            }

            const hovered = lastTarget?.closest?.(GROUP) ?? null;
            const anchor = lastTarget?.closest?.('li') ?? null;

            openOnly(hovered ?? activeGroup(), anchor);
            s.open();
            setTimeout(() => showScroll(nav(), 1300), 420);
        };

        const collapse = () => {
            if (enabled() && ! hovering && store()?.isOpen) {
                store().close();
            }
        };

        /** Al posar el cursor en el título de un grupo cerrado, se abre y los demás se recogen. */
        const considerGroup = (target) => {
            clearTimeout(groupTimer);

            const header = target.closest?.('.fi-sidebar-group-btn');
            const group = header?.closest(GROUP);

            if (! group || ! store()?.isOpen || ! store().groupIsCollapsed(labelOf(group))) {
                return;
            }

            groupTimer = setTimeout(() => {
                if (isLocked()) {
                    considerGroup(target);

                    return;
                }

                if (header.matches(':hover')) {
                    openOnly(group, header);
                }
            }, GROUP_DELAY);
        };

        document.addEventListener('pointerover', (event) => {
            if (! enabled() || ! sidebar()?.contains(event.target)) {
                return;
            }

            lastTarget = event.target;
            considerGroup(event.target);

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
            pointer = { x: event.clientX, y: event.clientY };

            const list = event.target.closest?.('.fi-sidebar-nav');

            if (list && list.getBoundingClientRect().right - event.clientX < 18) {
                showScroll(list, 1200);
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

                holdInPlace(button);
                store().collapsedGroups = groups().filter((g) => g !== group).map(labelOf);
                setTimeout(() => button.scrollIntoView({ block: 'nearest', behavior: 'smooth' }), 440);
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
                    const active = activeGroup();

                    store().collapsedGroups = groups().filter((g) => g !== active).map(labelOf);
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
