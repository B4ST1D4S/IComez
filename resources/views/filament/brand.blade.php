{{-- Logo de IComez en el panel: la misma marca de la tienda; el texto sigue el modo claro/oscuro. --}}
@php
    $customLogo = app(\App\Support\Brand::class)->logoUrl();
@endphp
<span style="display:inline-flex;align-items:center;gap:.6rem">
    @if ($customLogo)
    {{-- Ícono propio de la empresa (D-69). --}}
    <img src="{{ $customLogo }}" alt="" data-brand-logo style="height:34px;width:auto;max-width:56px;object-fit:contain">
    @else
    <svg width="30" height="30" viewBox="0 0 32 32" aria-hidden="true">
        <defs>
            <linearGradient id="icz-panel-g" x1="0" y1="0" x2="32" y2="32" gradientUnits="userSpaceOnUse">
                <stop offset="0" stop-color="#6a5ff5"/><stop offset=".55" stop-color="#8b5cf6"/><stop offset="1" stop-color="#3dd6ee"/>
            </linearGradient>
        </defs>
        <rect width="32" height="32" rx="9" fill="url(#icz-panel-g)"/>
        <circle cx="13.6" cy="8.9" r="2.4" fill="#fff"/>
        <path d="M10.6 13.4h4.3l-2 11.2H8.6z" fill="#fff"/>
        <path d="M18.4 12.6l5.2 3.7-5.2 3.7" fill="none" stroke="#fff" stroke-opacity=".9" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round"/>
    </svg>
    @endif
    <span style="font-family:'Sora','Inter',sans-serif;font-weight:600;font-size:1.2rem;letter-spacing:-.02em">I<span class="icz-brand-accent">Comez</span></span>
</span>
