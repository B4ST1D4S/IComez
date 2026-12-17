{{--
    Diseño de formularios del panel (D-50).
    · `ic-follow` en una columna lateral: la columna acompaña
      al bajar (resumen del pedido, cálculo del precio) en vez de quedarse arriba dejando un hueco.
      Solo en computador; en celular todo va en una columna.
--}}
<style>
    @media (min-width: 1024px) {
        .fi-grid:has(.ic-follow) { overflow: visible; }
        .ic-follow { position: sticky; top: 5.5rem; }
    }
</style>
