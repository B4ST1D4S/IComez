@props(['product', 'image' => null, 'sizes' => '(min-width: 1024px) 25vw, 50vw', 'eager' => false])
@php($image ??= $product->primaryImage())
@if ($image)
    {{-- Miniatura liviana (600 px) y, en pantallas que la necesitan, la grande (1400 px) (D-54). --}}
    <img src="{{ $image->thumbUrl() }}" @if ($image->thumb_path) srcset="{{ $image->thumbUrl() }} 600w, {{ $image->url() }} 1400w" @endif alt="{{ $image->alt ?: $product->name }}" sizes="{{ $sizes }}"
         loading="{{ $eager ? 'eager' : 'lazy' }}" decoding="async"
         {{ $attributes->class('h-full w-full object-contain') }}>
@else
    {{-- Sin foto: composición de marca con la inicial del producto, nunca un hueco gris. --}}
    <div {{ $attributes->class('keep-dark relative grid h-full w-full place-items-center overflow-hidden bg-gradient-to-br from-ink-900 via-ink-800 to-volt-900') }} role="img" aria-label="{{ $product->name }}">
        <div class="absolute -top-1/4 -right-1/4 size-3/4 rounded-full bg-volt-500/30 blur-3xl"></div>
        <div class="absolute -bottom-1/4 -left-1/4 size-2/3 rounded-full bg-pulse-400/20 blur-3xl"></div>
        <span class="relative font-display text-5xl font-semibold text-white/90">{{ mb_strtoupper(mb_substr($product->name, 0, 1)) }}</span>
    </div>
@endif
