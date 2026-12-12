# ADR-021 — Promociones por porcentaje, rango de precio y orden en Productos

- Estado: Aprobada (2026-12-12).
- El usuario pidió poner en promoción muchos productos a la vez, con descuento que empiece y termine solo, y que el cliente lo vea en todo el catálogo.
- También pidió, en la lista de Productos:
  - un filtro por rango de precio;
  - ordenar por todas las columnas.
- Todo con los menos clics posibles.
- Antes de empezar se hizo una copia en `c:\proyect\respaldos\IComez-2026-12-12-antes-de-promociones`, con el código y `base-de-datos.dump`.

## Decisión

### 1. Promoción por variante (`product_variants`)
- **Columnas nuevas:**
  - `promotion_percent` (numeric 7,4);
  - `promotion_starts_at` y `promotion_ends_at` (opcionales);
  - `promotion_regular_price`: el precio normal mientras la promoción está activa. Si tiene valor, la promoción está activa; si está vacío y hay %, está programada.
- **Al activarse** (`App\Domain\Catalog\ProductPromotions`):
  - El precio normal pasa a `compare_at_price`. La tienda ya lo mostraba en todos los estilos: precio tachado y «-X %».
  - El precio baja el %, con el redondeo de la tienda.
- **Piso:** el **precio de equilibrio** (`PriceBreakdown::breakEvenPrice`), es decir, costo + gastos + IVA + porcentajes sobre la venta con ganancia cero.
  - Si el % lo deja por debajo, se ajusta al piso («con menos descuento»).
  - Si ni así hay descuento, ese producto no entra en la promoción.
  - Sin costo conocido no hay piso; el precio lo puso una persona.
- **Al terminar o al quitarla:**
  - Vuelve al precio normal. Si mientras tanto el costo subió, vuelve al mínimo.
  - Se borran el «precio antes» y la promoción.
- **Fechas:** se guardan en UTC y se eligen en hora de Colombia. `icomez:automation`, cada 5 minutos, arranca las programadas y termina las vencidas (`syncScheduled`).
- **Historial:** cada cambio queda en el historial de precios con el motivo «Promoción -20 %» o «Fin de la promoción», a nombre de quien la puso o como automático.

### 2. Permisos
- Una promoción vende bajo el precio mínimo a propósito. Por eso exige `prices.update` **y** `prices.below_minimum`; hoy solo los tiene el Administrador.
- No se creó un permiso nuevo: los permisos nuevos no se sincronizan solos en producción (el seeder no corre en cada despliegue).
- `UpdateVariantPrice::promotional()`:
  - permite bajar del mínimo, pero nunca del precio de equilibrio;
  - lo marca `below_minimum` en el historial.
- El piloto automático (ADR-018) no sube el precio de una variante en promoción cuando sube el costo.

### 3. En Productos (todo desde la lista)
- **Acción masiva «Poner en promoción»:**
  - botones de 10 a 50 % u «Otro»;
  - «Empieza» y «Termina» opcionales, ambos en una sola ventana.
- **Selecciones grandes:** más de 50 productos van a segundo plano (`ApplyPromotionJob`).
- **«Quitar promoción»:** vuelve al precio normal y cancela las promociones programadas.
- **Columna Precio:** se ve en rojo con «-20 % · antes $X · hasta 31 dic», o «-20 % desde …» si está programada.
- **Filtros nuevos:**
  - «Rango de precio» (desde / hasta, sobre la variante predeterminada);
  - «En promoción».
- **Ordenar** por Producto, Costo, Ganancia, Precio, Margen, Proveedor, Estado, Marca y Destacado.
  - Costo y Proveedor usan la misma oferta que `costOffer()`: la preferida activa o, si no, la activa con costo real más barata. La disponibilidad no se tiene en cuenta al ordenar.
  - Ganancia ordena por el % propio o heredado; los productos con ganancia fija en pesos van al final.
  - Margen ordena por (precio − costo) / precio, una aproximación sin IVA ni gastos.

### 4. Tienda
- **Tarjetas** (todos los estilos) y «Descubre»: ya mostraban «-X %» y el precio antes.
- **Ficha:**
  - el distintivo muestra «-20 % · Ahorras $X»;
  - si la promoción tiene fin, aparece «Promoción hasta el …».
- **La sección del inicio «Promociones»** se llena sola con lo que tenga «precio antes».

## Pendiente (no pedido aún)
- Cupones de descuento en el pago.
- Promoción por categoría completa sin seleccionar: hoy se filtra por categoría y se seleccionan todos.

## Precio por unidad y costo visible para administradores (2026-12-12)

- Junto a cada precio de venta de la tienda (tarjetas de todos los temas, «Descubre» y ficha) se muestra **«c/u»**: los precios son por unidad.
- El componente `x-store.price-note` muestra además, como marca de agua, el **costo por unidad del proveedor** (`unitCostWithoutTax` de la oferta de costo). Solo se calcula e imprime en el HTML si `User::canSeeCostsInStore()` lo permite: usuario activo con rol **Administrador** o **Super administrador**, con permiso `offers.view_costs`, y de la misma organización del producto (el super administrador ve todas). Otros roles con permiso de costos en el panel (Operaciones, Compras, Inventario) **no** lo ven en la tienda. La tienda no guarda páginas en caché, así que el costo nunca se sirve a otro visitante.
