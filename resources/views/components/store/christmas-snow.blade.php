{{--
    Nieve del estilo «Navidad» (D-48). Un solo lienzo fijo, detrás del encabezado y sin recibir
    toques: copos suaves en tres profundidades, algunos cristales blancos y dorados que giran y
    destellos de oro. El viento cambia solo y sigue un poco al cursor. Se pausa con la pestaña
    oculta, respeta «reducir movimiento» (nieve quieta) y el cliente la apaga desde la cinta.
    Persiste entre páginas (wire:navigate), así la nieve no se reinicia al navegar.
--}}
@persist('xmas-snow')
    <canvas id="xm-snow" class="xm-snow" aria-hidden="true"></canvas>
@endpersist
<script data-navigate-once>
    (() => {
        const canvas = document.getElementById('xm-snow');
        if (!canvas || canvas.dataset.ready) return;
        canvas.dataset.ready = '1';

        const ctx = canvas.getContext('2d');
        const moving = !window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        const gold = getComputedStyle(document.documentElement).getPropertyValue('--xm-gold').trim() || '#e2bd6b';
        let on = localStorage.getItem('icomez-snow') !== 'off';
        let w = 0, h = 0, raf = 0, last = 0, pointer = 0, flakes = [];

        const sprite = (size, paint) => {
            const c = document.createElement('canvas');
            c.width = c.height = size;
            paint(c.getContext('2d'), size);
            return c;
        };
        const soft = sprite(64, (g, s) => {
            const r = g.createRadialGradient(s / 2, s / 2, 0, s / 2, s / 2, s / 2);
            r.addColorStop(0, 'rgba(255,255,255,1)');
            r.addColorStop(0.32, 'rgba(255,255,255,0.9)');
            r.addColorStop(1, 'rgba(255,255,255,0)');
            g.fillStyle = r;
            g.fillRect(0, 0, s, s);
        });
        const crystal = (color) => sprite(112, (g, s) => {
            g.translate(s / 2, s / 2);
            g.strokeStyle = color;
            g.lineCap = 'round';
            g.lineWidth = s * 0.04;
            g.shadowColor = color;
            g.shadowBlur = s * 0.07;
            for (let i = 0; i < 6; i++) {
                g.rotate(Math.PI / 3);
                g.beginPath();
                g.moveTo(0, 0); g.lineTo(0, -s * 0.42);
                g.moveTo(0, -s * 0.15); g.lineTo(-s * 0.11, -s * 0.25);
                g.moveTo(0, -s * 0.15); g.lineTo(s * 0.11, -s * 0.25);
                g.moveTo(0, -s * 0.28); g.lineTo(-s * 0.07, -s * 0.35);
                g.moveTo(0, -s * 0.28); g.lineTo(s * 0.07, -s * 0.35);
                g.stroke();
            }
        });
        const whiteCrystal = crystal('rgba(255,255,255,0.95)');
        const goldCrystal = crystal(gold);
        const glint = sprite(56, (g, s) => {
            g.translate(s / 2, s / 2);
            g.fillStyle = gold;
            g.shadowColor = gold;
            g.shadowBlur = s * 0.25;
            g.beginPath();
            for (let i = 0; i < 8; i++) {
                const r = i % 2 === 0 ? s * 0.46 : s * 0.07;
                const a = (Math.PI / 4) * i;
                g.lineTo(Math.sin(a) * r, -Math.cos(a) * r);
            }
            g.closePath();
            g.fill();
        });

        const make = (anywhere) => {
            const z = 0.25 + Math.random() * 0.75;
            const roll = Math.random();
            const kind = roll < 0.9 ? 'soft' : roll < 0.965 ? 'crystal' : 'glint';
            return {
                kind, z,
                x: Math.random() * w,
                y: anywhere ? Math.random() * h : -24,
                size: kind === 'soft' ? 1.4 + z * 4.2 : kind === 'crystal' ? 10 + z * 16 : 7 + z * 9,
                fall: 16 + z * 46,
                phase: Math.random() * Math.PI * 2,
                sway: 6 + z * 20,
                freq: 0.35 + Math.random() * 0.8,
                rot: Math.random() * Math.PI * 2,
                spin: (Math.random() - 0.5) * 0.9,
                gold: Math.random() < 0.45,
                alpha: 0.3 + z * 0.65,
                twinkle: Math.random() * Math.PI * 2,
            };
        };

        const resize = () => {
            const dpr = Math.min(window.devicePixelRatio || 1, 2);
            w = window.innerWidth;
            h = window.innerHeight;
            canvas.width = Math.round(w * dpr);
            canvas.height = Math.round(h * dpr);
            ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
            const target = Math.round(Math.min(170, Math.max(55, (w * h) / 9500)));
            while (flakes.length < target) flakes.push(make(true));
            flakes.length = target;
        };

        const draw = (t, dt) => {
            const wind = Math.sin(t / 7000) * 14 + Math.sin(t / 2300) * 5 + pointer;
            ctx.clearRect(0, 0, w, h);
            for (const f of flakes) {
                f.phase += dt * f.freq;
                f.twinkle += dt * 3;
                f.rot += f.spin * dt;
                f.y += f.fall * dt;
                f.x += (Math.sin(f.phase) * f.sway * 0.6 + wind * f.z) * dt;
                if (f.y > h + 24) Object.assign(f, make(false));
                if (f.x > w + 24) f.x = -24; else if (f.x < -24) f.x = w + 24;

                ctx.globalAlpha = f.kind === 'glint' ? f.alpha * (0.35 + 0.65 * Math.abs(Math.sin(f.twinkle))) : f.alpha;
                if (f.kind === 'soft') {
                    ctx.drawImage(soft, f.x - f.size, f.y - f.size, f.size * 2, f.size * 2);
                } else {
                    ctx.save();
                    ctx.translate(f.x, f.y);
                    ctx.rotate(f.rot);
                    const image = f.kind === 'glint' ? glint : (f.gold ? goldCrystal : whiteCrystal);
                    ctx.drawImage(image, -f.size / 2, -f.size / 2, f.size, f.size);
                    ctx.restore();
                }
            }
            ctx.globalAlpha = 1;
        };

        const frame = (t) => {
            raf = requestAnimationFrame(frame);
            const dt = Math.min(0.05, (t - last) / 1000 || 0.016);
            last = t;
            draw(t, dt);
        };
        const start = () => {
            canvas.hidden = ! on;
            if (! on || raf || document.hidden) return;
            if (! moving) { draw(0, 0); return; }
            last = performance.now();
            raf = requestAnimationFrame(frame);
        };
        const stop = () => { cancelAnimationFrame(raf); raf = 0; };

        let resizeTimer = 0;
        window.addEventListener('resize', () => { clearTimeout(resizeTimer); resizeTimer = setTimeout(() => { resize(); if (! moving) draw(0, 0); }, 150); });
        window.addEventListener('pointermove', (event) => { pointer = (event.clientX / Math.max(w, 1) - 0.5) * 28; }, { passive: true });
        document.addEventListener('visibilitychange', () => (document.hidden ? stop() : start()));
        window.addEventListener('xmas-snow', (event) => {
            on = !! event.detail?.on;
            localStorage.setItem('icomez-snow', on ? 'on' : 'off');
            if (on) { start(); } else { stop(); ctx.clearRect(0, 0, w, h); canvas.hidden = true; }
        });

        resize();
        start();
    })();
</script>
