@props(['product' => null, 'size' => 48, 'alt' => null])
{{--
    Foto del producto en listas de pedidos (D-56): miniatura liviana y, al pasar el cursor
    (o tocarla en el celular), la foto grande flotando al lado. Sirve en el panel y en la tienda:
    sus estilos van aquí mismo, no dependen de Tailwind. Sin foto muestra la inicial.
--}}
@php
    $image = $product?->primaryImage();
    $thumbSrc = $image?->thumbUrl() ?? $product?->thumbnailUrl();
    $largeSrc = $image?->url() ?? $thumbSrc;
    $label = $alt ?? $product?->name ?? 'Producto';
@endphp
@once
    <style>
        .icz-pthumb { position: relative; display: inline-flex; flex: none; border-radius: .6rem; overflow: hidden; background: #f4f4f5; border: 1px solid rgb(0 0 0 / .06); cursor: zoom-in; }
        .dark .icz-pthumb { background: #27272a; border-color: rgb(255 255 255 / .08); }
        .icz-pthumb > img { width: 100%; height: 100%; object-fit: contain; }
        .icz-pthumb-empty { display: grid; place-items: center; width: 100%; height: 100%; font-weight: 600; color: #71717a; cursor: default; }
        .icz-pthumb-pop { position: fixed; z-index: 80; width: min(20rem, calc(100vw - 1.5rem)); aspect-ratio: 1; padding: .5rem; border-radius: 1rem; background: #fff;
            box-shadow: 0 25px 50px -12px rgb(0 0 0 / .35), 0 0 0 1px rgb(0 0 0 / .06); pointer-events: none; }
        .dark .icz-pthumb-pop { background: #18181b; box-shadow: 0 25px 50px -12px rgb(0 0 0 / .6), 0 0 0 1px rgb(255 255 255 / .1); }
        .icz-pthumb-pop img { width: 100%; height: 100%; object-fit: contain; border-radius: .6rem; }
    </style>
@endonce
@if ($thumbSrc)
    <span {{ $attributes->class('icz-pthumb') }} style="width: {{ (int) $size }}px; height: {{ (int) $size }}px;" data-product-thumb
          x-data="{
              open: false, left: 0, top: 0,
              show() {
                  const box = this.$el.getBoundingClientRect();
                  const pop = Math.min(320, window.innerWidth - 24);
                  this.left = box.right + 12 + pop < window.innerWidth ? box.right + 12 : Math.max(12, box.left - 12 - pop);
                  if (window.innerWidth < 640) { this.left = (window.innerWidth - pop) / 2; }
                  this.top = Math.min(Math.max(12, box.top + box.height / 2 - pop / 2), window.innerHeight - pop - 12);
                  this.open = true;
              },
          }"
          x-on:mouseenter="show()" x-on:mouseleave="open = false" x-on:click.prevent.stop="open ? open = false : show()"
          x-on:click.outside="open = false" x-on:scroll.window.passive="open = false">
        <img src="{{ $thumbSrc }}" alt="{{ $label }}" loading="lazy" decoding="async">
        <template x-teleport="body">
            <span x-cloak x-show="open" x-transition.opacity.duration.150ms class="icz-pthumb-pop" x-bind:style="`left: ${left}px; top: ${top}px`" aria-hidden="true">
                <img src="{{ $largeSrc }}" alt="" loading="lazy" decoding="async">
            </span>
        </template>
    </span>
@else
    <span {{ $attributes->class('icz-pthumb') }} style="width: {{ (int) $size }}px; height: {{ (int) $size }}px;" role="img" aria-label="{{ $label }}">
        <span class="icz-pthumb-empty">{{ mb_strtoupper(mb_substr($label, 0, 1)) }}</span>
    </span>
@endif
