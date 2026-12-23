@php
    /*
     * Navidad Premium (D-48): portada de lujo con copos dorados con brillo que giran, esferas que
     * se mecen, lluvia de luces, una estela mágica y la letra manuscrita en oro. Diseño propio de
     * IComez. Los colores salen de la combinación elegida (borgoña, rojo, verde pino o noche).
     * La cuenta regresiva es real (hora de Colombia) y solo sale en temporada.
     */
    $now = now('America/Bogota');
    $christmas = $now->copy()->setDate($now->year, 12, 25)->startOfDay();
    $countdownTo = $now->lt($christmas) && $now->diffInDays($christmas) <= 60 ? $christmas : null;
    $holidays = ($now->month === 12 && $now->day >= 25) || ($now->month === 1 && $now->day <= 6);
    $gifts = $heroProducts->take(3)->values();
    $lights = [[4, 7.5, 0, 38], [11, 9, 2.4, 26], [17, 6.8, 4.1, 44], [24, 8.6, 1.2, 30], [31, 7.2, 3.3, 22], [38, 10, 0.6, 36], [62, 8.2, 2.8, 28], [69, 6.6, 0.3, 42], [76, 9.4, 3.9, 24], [83, 7.8, 1.7, 34], [90, 8.8, 4.6, 40], [96, 7, 2.1, 26]];
@endphp
<section class="xm-hero">
    {{-- Formas compartidas: degradado de oro con brillo y el copo de nieve. --}}
    <svg width="0" height="0" class="absolute" aria-hidden="true" focusable="false">
        <defs>
            <linearGradient id="xm-gold" gradientUnits="userSpaceOnUse" x1="-50" y1="-50" x2="50" y2="50">
                <stop offset="0" style="stop-color: var(--xm-gold-dark)"/>
                <stop offset="0.32" style="stop-color: var(--xm-gold-light)"/>
                <stop offset="0.52" style="stop-color: var(--xm-gold)"/>
                <stop offset="0.7" style="stop-color: #fff6d8"/>
                <stop offset="1" style="stop-color: var(--xm-gold-dark)"/>
            </linearGradient>
            <radialGradient id="xm-ball" cx="0.36" cy="0.32" r="0.75">
                <stop offset="0" style="stop-color: #fff6d8"/>
                <stop offset="0.25" style="stop-color: var(--xm-gold-light)"/>
                <stop offset="0.6" style="stop-color: var(--xm-gold)"/>
                <stop offset="1" style="stop-color: var(--xm-gold-dark)"/>
            </radialGradient>
            <filter id="xm-glitter" x="-15%" y="-15%" width="130%" height="130%">
                <feTurbulence type="fractalNoise" baseFrequency="1.1" numOctaves="2" seed="7" result="noise"/>
                <feColorMatrix in="noise" type="matrix" values="0 0 0 0 1  0 0 0 0 0.97  0 0 0 0 0.86  10 0 0 0 -5.6" result="sparks"/>
                <feComposite in="sparks" in2="SourceGraphic" operator="in" result="sparksIn"/>
                <feMerge><feMergeNode in="SourceGraphic"/><feMergeNode in="sparksIn"/></feMerge>
            </filter>
            <symbol id="xm-flake" viewBox="-50 -50 100 100">
                <g fill="none" stroke="url(#xm-gold)" stroke-linecap="round" stroke-linejoin="round" filter="url(#xm-glitter)">
                    <g id="xm-arm" stroke-width="4.4">
                        <path d="M0 -4V-43M0 -13L-11 -24M0 -13L11 -24M0 -26L-9 -35M0 -26L9 -35M0 -37L-5 -42M0 -37L5 -42"/>
                        <circle cy="-44" r="2.4" fill="url(#xm-gold)" stroke="none"/>
                    </g>
                    <use href="#xm-arm" transform="rotate(60)"/>
                    <use href="#xm-arm" transform="rotate(120)"/>
                    <use href="#xm-arm" transform="rotate(180)"/>
                    <use href="#xm-arm" transform="rotate(240)"/>
                    <use href="#xm-arm" transform="rotate(300)"/>
                    <path d="M0 -8L7 -4V4L0 8L-7 4V-4Z" stroke-width="3"/>
                </g>
            </symbol>
        </defs>
    </svg>

    <div class="xm-hero-bg" aria-hidden="true">
        <span class="xm-bokeh xm-bokeh-1"></span><span class="xm-bokeh xm-bokeh-2"></span><span class="xm-bokeh xm-bokeh-3"></span>
        <div class="xm-rain">
            @foreach ($lights as [$x, $duration, $delay, $height])
                <i style="--x: {{ $x }}%; --d: {{ $duration }}s; --l: -{{ $delay }}s; --h: {{ $height }}%"></i>
            @endforeach
        </div>

        {{-- Estela mágica de brillos. --}}
        <svg class="xm-swirl" viewBox="0 0 800 500" preserveAspectRatio="xMidYMid slice">
            <path class="xm-swirl-dots" pathLength="1000" d="M90 470C170 300 330 250 420 300S520 470 410 455 300 300 430 190 690 90 760 40"/>
            <path class="xm-swirl-head" pathLength="1000" d="M90 470C170 300 330 250 420 300S520 470 410 455 300 300 430 190 690 90 760 40"/>
        </svg>

        <svg class="xm-big-flake xm-big-flake-1"><use href="#xm-flake"/></svg>
        <svg class="xm-big-flake xm-big-flake-2"><use href="#xm-flake"/></svg>
        <svg class="xm-big-flake xm-big-flake-3"><use href="#xm-flake"/></svg>
        <svg class="xm-big-flake xm-big-flake-4"><use href="#xm-flake"/></svg>
        <svg class="xm-big-flake xm-big-flake-5"><use href="#xm-flake"/></svg>

        {{-- Esferas colgantes que se mecen. --}}
        @foreach ([1, 2, 3] as $ornament)
            <div class="xm-ornament xm-ornament-{{ $ornament }}">
                <svg viewBox="0 0 100 260">
                    <line x1="50" y1="0" x2="50" y2="150" stroke="url(#xm-gold)" stroke-width="1.6"/>
                    <rect x="41" y="146" width="18" height="12" rx="2.5" fill="url(#xm-gold)"/>
                    <g filter="url(#xm-glitter)">
                        <circle cx="50" cy="203" r="45" fill="url(#xm-ball)"/>
                        <g fill="none" stroke="#fff4cf" stroke-opacity="0.5" stroke-width="0.9">
                            <ellipse cx="50" cy="203" rx="45" ry="14"/>
                            <ellipse cx="50" cy="203" rx="45" ry="30"/>
                            <ellipse cx="50" cy="203" rx="14" ry="45"/>
                            <ellipse cx="50" cy="203" rx="30" ry="45"/>
                        </g>
                    </g>
                    <ellipse cx="35" cy="186" rx="11" ry="7" fill="#fff" opacity="0.45" transform="rotate(-30 35 186)"/>
                </svg>
            </div>
        @endforeach
    </div>

    <div class="xm-hero-inner">
        <div class="xm-hero-copy">
            <p class="xm-kicker"><span aria-hidden="true">✦</span> {{ $section->displayEyebrow() ?? 'Temporada navideña' }} <span aria-hidden="true">✦</span></p>
            <h1 class="xm-title"><span class="xm-script" data-text="Feliz Navidad">Feliz Navidad</span></h1>
            <p class="xm-sub">{{ $section->subtitle ?: $section->displayTitle() }}</p>

            @if ($countdownTo)
                <div class="xm-countdown" x-data="{
                        end: {{ $countdownTo->getTimestamp() * 1000 }}, d: '00', h: '00', m: '00', s: '00',
                        tick() { const left = Math.max(0, this.end - Date.now()); const pad = (n) => String(Math.floor(n)).padStart(2, '0');
                            this.d = pad(left / 864e5); this.h = pad(left / 36e5 % 24); this.m = pad(left / 6e4 % 60); this.s = pad(left / 1e3 % 60) },
                     }" x-init="tick(); setInterval(() => tick(), 1000)" aria-label="Faltan {{ (int) $now->diffInDays($countdownTo) }} días para Navidad">
                    <p>Faltan para Navidad</p>
                    <div><b x-text="d">{{ str_pad((string) (int) $now->diffInDays($countdownTo), 2, '0', STR_PAD_LEFT) }}</b><small>días</small></div>
                    <div><b x-text="h">00</b><small>horas</small></div>
                    <div><b x-text="m">00</b><small>min</small></div>
                    <div><b x-text="s">00</b><small>seg</small></div>
                </div>
            @elseif ($holidays)
                <p class="xm-greeting">¡Y un próspero Año Nuevo!</p>
            @endif

            <div class="xm-ctas">
                <a href="{{ $buttonUrl }}" class="xm-cta" @if (str_starts_with($buttonUrl, url('/'))) wire:navigate @endif>
                    <x-heroicon-o-gift class="size-5"/> {{ $section->button_label ?: 'Ver regalos' }}
                </a>
                @if ($whatsapp)
                    <a href="{{ $whatsapp }}" target="_blank" rel="noopener" class="xm-cta-ghost"><x-store.whatsapp-icon class="size-5"/> Te ayudamos a elegir</a>
                @endif
            </div>
            <ul class="xm-trust">
                <li><x-heroicon-s-truck class="size-4"/> Entrega a domicilio</li>
                <li><x-heroicon-s-lock-closed class="size-4"/> Pagas al confirmar</li>
                <li><x-heroicon-s-sparkles class="size-4"/> Listo para regalar</li>
            </ul>
        </div>

        @if ($gifts->isNotEmpty())
            {{-- Ideas de regalo: productos reales publicados. --}}
            <div class="xm-gifts">
                @foreach ($gifts as $index => $product)
                    <a href="{{ $product->storeUrl() }}" wire:navigate @class(['xm-gift', 'xm-gift-main' => $index === 0])>
                        <span class="xm-gift-tag"><x-heroicon-s-gift class="size-3.5"/> {{ $index === 0 ? 'Regalo estrella' : 'Idea de regalo' }}</span>
                        <span class="xm-gift-img"><x-store.product-image :product="$product"/></span>
                        <span class="xm-gift-name">{{ $product->name }}</span>
                        <span class="xm-gift-price">{{ \App\Support\Money::format($product->storePrice()) }}</span>
                        <x-store.sold-out-tag :product="$product"/>
                    </a>
                @endforeach
            </div>
        @endif
    </div>
</section>
