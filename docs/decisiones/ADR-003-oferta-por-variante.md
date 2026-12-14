# ADR-003 — La oferta del proveedor se asocia a la variante

- Estado: Aprobada (2026-11-26) — resuelve D-03b.
- Contexto: un mismo producto (ej. "Audífonos X") puede venderse en varios colores o modelos; cada proveedor puede tener costo y disponibilidad distintos por color.
- Decisión: `supplier_offers.product_variant_id`. Todo producto maestro tiene al menos una variante (la "predeterminada" si no hay colores/tallas). El precio de venta, el stock propio y las reservas también viven en la variante.
- Consecuencias: la carga manual crea producto + variante predeterminada + oferta en un solo paso para que el usuario no perciba la complejidad.

## D-35 — Varios proveedores del mismo producto y prioridad de compra (2026-12-14)

Contexto: el «Termo BSB-544» llegó de dos proveedores y la tienda lo mostraba dos veces.
- **Un producto, varias ofertas.** El cliente ve un solo producto; por dentro cada proveedor es una oferta de la variante.
- **Mejor precio para el cliente primero.** `ProductVariant::costOffer()` elige, entre las ofertas activas que permiten vender, **la de menor costo**, sin importar prioridad ni preferida. Una oferta con costo pendiente nunca le gana a una con costo.
  - **A igual costo** desempata la **prioridad del proveedor** (`suppliers.priority`, 1 = primero; sin prioridad = al final). Se edita en la ficha del proveedor o directo en la tabla de Proveedores.
  - **Si costo y prioridad empatan**, decide la oferta preferida del producto.
  - **Si la elegida se agota**, sigue la siguiente con existencias, y vuelve sola cuando repone. Si ninguna tiene, el mismo orden decide qué costo se muestra.
  - **Efectos de esa elección:** el costo, el precio mínimo, el proveedor del pedido (`order_items.supplier_offer_id`) y la columna «Se compra aquí» usan esa oferta. El aviso del Radar «agotado en el proveedor» solo sale cuando están agotados todos.
  - **Cambio pedido por el usuario el 2026-12-14:** primero se había dejado la prioridad por encima del costo. Se corrigió porque el objetivo es vender al mejor precio.
- **Unir productos repetidos** (`MergeProducts`, acción en lote «Unir productos repetidos», pestaña «Repetidos» y aviso en el Radar). Eliges cuál queda.
  - Pasan al que queda: las ofertas (las variantes con el mismo nombre se juntan; las demás se mueven completas), fotos, «me gusta» y guardados, visitas, novedades, la estadística de ventas y las secciones de la tienda.
  - Lo que le falte al que queda (referencia, descripciones) se toma del repetido.
  - El repetido queda **archivado** con `merged_into_id`, sin borrarse, para conservar el historial de pedidos. Su enlace redirige con 301 al que quedó.
  - No se une si el repetido tiene inventario propio: primero hay que pasarlo.
  - Requiere los permisos `products.update` y `products.delete`.
- **Al importar no se une nada solo.** Cada proveedor crea su propio producto aunque la referencia ya exista, para poder ver las estadísticas de cada uno. Los repetidos aparecen en la pestaña «Repetidos» y en el Radar, y se unen a mano si se quiere.
  - Se probó sumar la oferta automáticamente al producto con la misma referencia y el usuario lo rechazó el 2026-12-14.