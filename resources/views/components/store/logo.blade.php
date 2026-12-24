@props(['dark' => false, 'size' => 'md'])
{{-- Marca IComez: la «i» inclinada (velocidad) + flecha de avance (inteligencia que te lleva al siguiente paso).
     Si la empresa subió su propio ícono (D-69, p. ej. con gorro de Navidad), se usa ese en lugar del original. --}}
@php
    $customLogo = app(\App\Support\Brand::class)->logoUrl();
@endphp
<span {{ $attributes->class('inline-flex items-center gap-2.5') }}>
    @if ($customLogo)
    <img src="{{ $customLogo }}" alt="" data-brand-logo @class(['shrink-0 w-auto object-contain', 'h-11 max-w-16' => $size === 'lg', 'h-9 max-w-14' => $size !== 'lg'])>
    @else
    <svg @class(['shrink-0', 'size-10' => $size === 'lg', 'size-8' => $size !== 'lg']) viewBox="0 0 32 32" aria-hidden="true">
        <defs>
            <linearGradient id="icz-g-{{ $dark ? 'd' : 'l' }}" x1="0" y1="0" x2="32" y2="32" gradientUnits="userSpaceOnUse">
                <stop offset="0" stop-color="#6a5ff5"/>
                <stop offset=".55" stop-color="#8b5cf6"/>
                <stop offset="1" stop-color="#3dd6ee"/>
            </linearGradient>
        </defs>
        <rect width="32" height="32" rx="9" fill="url(#icz-g-{{ $dark ? 'd' : 'l' }})"/>
        <circle cx="13.6" cy="8.9" r="2.4" fill="#fff"/>
        <path d="M10.6 13.4h4.3l-2 11.2H8.6z" fill="#fff"/>
        <path d="M18.4 12.6l5.2 3.7-5.2 3.7" fill="none" stroke="#fff" stroke-opacity=".9" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round"/>
    </svg>
    @endif
    <span @class([
        'font-display font-semibold tracking-tight',
        'text-xl' => $size !== 'lg',
        'text-2xl' => $size === 'lg',
        'text-white' => $dark,
        'text-ink-900' => ! $dark,
    ])>I<span class="brand-text">Comez</span></span>
</span>
