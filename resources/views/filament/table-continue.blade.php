{{--
    Lista continua en todas las tablas del panel (D-42). Debajo de cada paginador con más
    registros aparece «Continuar con los siguientes ↓»: al verse en pantalla (o al tocarlo)
    sube «por página» a la siguiente opción (100 → 200 → 300…) y las filas nuevas se suman
    debajo sin perder la posición. En la opción más alta pasa a la página siguiente.
--}}
<style>
    .ic-continue { display: flex; flex-direction: column; align-items: center; gap: .35rem; padding: 1rem 0 .5rem; }
    .ic-continue button {
        display: inline-flex; align-items: center; gap: .5rem; border-radius: 9999px; padding: .55rem 1.2rem;
        font-size: .875rem; font-weight: 600; color: var(--primary-600); background: transparent;
        border: 1px solid color-mix(in oklab, var(--primary-500) 35%, transparent); cursor: pointer;
        transition: background-color .2s ease, border-color .2s ease;
    }
    .ic-continue button:hover { background: color-mix(in oklab, var(--primary-500) 10%, transparent); }
    .ic-continue button[disabled] { opacity: .6; cursor: progress; }
    .ic-continue svg { width: 1rem; height: 1rem; animation: ic-bounce 1.4s ease-in-out infinite; }
    .ic-continue small { font-size: .75rem; color: var(--gray-500); }
    @keyframes ic-bounce { 0%, 100% { transform: translateY(0); } 50% { transform: translateY(3px); } }
    @media (prefers-reduced-motion: reduce) { .ic-continue svg { animation: none; } }
</style>
<script>
    (() => {
        const arrow = '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 13.5 12 21m0 0-7.5-7.5M12 21V3"/></svg>';
        const observer = new IntersectionObserver((entries) => {
            entries.forEach((entry) => entry.isIntersecting && advance(entry.target));
        }, { rootMargin: '0px 0px 500px 0px' });

        /** Sube «por página» a la siguiente opción o, en la última, va a la página siguiente. */
        function advance(box) {
            const button = box.querySelector('button');
            if (! button || button.disabled) return;

            const nav = box.previousElementSibling;
            const select = nav?.querySelector('.fi-pagination-records-per-page-select select');
            const next = nav?.querySelector('.fi-pagination-next-btn');
            if (! next) { box.remove(); return; }

            button.disabled = true;
            button.firstChild.textContent = 'Cargando… ';

            const options = select ? [...select.options].map((o) => o.value).filter((v) => /^\d+$/.test(v)).map(Number).sort((a, b) => a - b) : [];
            const current = Number(select?.value);
            const bigger = options.find((value) => value > current);

            if (select && bigger) {
                select.value = String(bigger);
                select.dispatchEvent(new Event('change', { bubbles: true }));
            } else {
                next.click();
                nav.closest('.fi-ta')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
        }

        /** Pone el aviso debajo de cada paginador que tenga más registros. */
        function scan() {
            document.querySelectorAll('.fi-ta .fi-pagination').forEach((nav) => {
                let box = nav.nextElementSibling?.classList.contains('ic-continue') ? nav.nextElementSibling : null;

                if (! nav.querySelector('.fi-pagination-next-btn')) { box?.remove(); return; }

                if (! box) {
                    box = document.createElement('div');
                    box.className = 'ic-continue';
                    box.innerHTML = '<button type="button">Continuar con los siguientes ' + arrow + '</button><small></small>';
                    box.querySelector('button').addEventListener('click', () => advance(box));
                    nav.after(box);
                    observer.observe(box);
                } else {
                    const button = box.querySelector('button');
                    button.disabled = false;
                    button.firstChild.textContent = 'Continuar con los siguientes ';
                }

                box.querySelector('small').textContent = nav.querySelector('.fi-pagination-overview')?.textContent.trim() ?? '';
            });
        }

        document.addEventListener('livewire:navigated', scan);
        document.addEventListener('DOMContentLoaded', scan);
        document.addEventListener('livewire:init', () => {
            Livewire.hook('commit', ({ succeed }) => succeed(() => requestAnimationFrame(() => requestAnimationFrame(scan))));
        });
    })();
</script>
