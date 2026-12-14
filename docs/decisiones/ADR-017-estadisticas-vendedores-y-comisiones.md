# ADR-017 — Estadísticas, enlace del vendedor y comisiones automáticas

- Estado: Aprobada (2026-11-30). El usuario pidió ver ventas concretadas por producto, vendedor y pedido, visitas, clientes y productos más vendidos; que cada vendedor tenga su enlace para medir lo que vende y controlar su comisión; todo fácil de administrar y lo más automatizado posible.

## Decisión
1. **Definiciones:**
   - Venta concretada = pedido «Completado» (entregado y pagado), por su fecha de cierre.
   - Pedido recibido = pedido creado en el periodo, sin contar los cancelados.
   - Visitante = visitante único por día.
   - Conversión = pedidos web por cada 100 visitantes.
   - Utilidad bruta = precio sin IVA − costo guardado en la línea, antes de gastos. Solo la ve quien tiene `offers.view_costs`.
2. **Visitas** (`store_visits`): una por visitante, página y día (inicio, tienda, categoría, producto, checkout). Huella HMAC diaria sin IP ni sesión guardadas. No cuenta robots, ni al personal, ni a vendedores, proveedores o mensajeros con sesión. Se borran a los 2 años.
3. **Inicio del panel** (permiso nuevo `reports.view`, para Ventas, Finanzas, Marketing y Administrador), con un selector de periodo:
   - **Radar:** revisa todo solo y muestra qué atender, cada aviso con su botón: pedidos sin confirmar hace más de 2 h, productos bajo el mínimo tras una subida de costo, publicados agotados en el proveedor, sin categoría, importados sin precio, productos con muchas visitas y sin ventas, comisiones por pagar, mejor vendedor y mejor día y hora para vender.
   - Cifras con comparación frente al periodo anterior, gráfico diario (ventas, pedidos y visitantes), pedidos por canal, productos más vendidos y ranking de vendedores.
   - «Exportar informe» a Excel.
4. **Enlace del vendedor:** `/v/{código}` (de «vendedor»; los enlaces `/r/{código}` compartidos antes siguen funcionando). El código se crea al aprobar al vendedor y se puede cambiar. También sirve `?ref=código` en cualquier producto.
   - Atribución al último enlace usado, en una cookie que dura los días configurados (`organizations.referral_days`, 30 por defecto).
   - Si el vendedor hace el pedido con su sesión iniciada, el pedido es suyo.
   - Nadie se atribuye su propia compra.
   - En el panel se puede asignar o quitar el vendedor de un pedido (por ejemplo, uno de WhatsApp) mientras la comisión no se haya causado.
5. **Comisiones** (`seller_commissions`, máquina de estados `CommissionStatus`):
   - **Pedido en curso → Por pagar → Pagada**, o **Anulada**.
   - Nace con el pedido, guardando el % vigente: el propio del vendedor o, si no tiene, el general (`organizations.default_commission_rate`, sin valor por defecto).
   - Al completarse el pedido pasa sola a «Por pagar», con base = productos − descuentos, sin envío, y redondeo hacia abajo en pesos enteros.
   - Si el pedido se cancela, se anula sola.
   - «Pagada» la marca en lote quien tenga el permiso nuevo `commissions.manage` (Finanzas y Administrador), con la referencia del pago.
6. **Panel → Ventas:**
   - **Vendedores:** enlace para copiar, % de comisión, visitas, pedidos, ventas de 30 días y comisión por pagar.
   - **Comisiones:** pestañas, total, pago en lote y exportación.
7. **Portal del vendedor** (`/portal-vendedor`, pensado para celular):
   - Su enlace con botones para copiar y compartir por WhatsApp.
   - Ventas concretadas, pedidos, visitas, conversión y su puesto en el ranking.
   - Comisiones por cobrar, en camino y pagadas; pedidos por día y lo que más vende.
   - Productos para compartir con su enlace.
   - Sus pedidos, con exportación a Excel.
   - En cada producto de la tienda ve «Compartir con mi enlace».
   - Privacidad (Ley 1581): del cliente solo ve el primer nombre y la zona.

## Consecuencias
- La política de privacidad explica las visitas anónimas y la cookie del vendedor.
- La comisión no se descuenta del precio sugerido (`sellerCommissionPercent` sigue en 0). Si se quiere incluir en el cálculo del precio, es otra decisión.

## Aprobación, datos del vendedor y código del enlace (2026-12-11)
- **Al aprobar** una solicitud se elige cómo entregar el usuario y la contraseña:
  - **WhatsApp:** el aviso trae el botón «Enviar por WhatsApp» con el mensaje listo.
  - **Correo:** se envía solo (`SellerWelcome`, cifrado mientras espera en la cola).
  - La contraseña también se muestra una vez en el panel.
- **Mis datos** (`/portal-vendedor/mis-datos`): al ingresar por primera vez el vendedor completa tipo y número de documento, correo, celular, celular adicional (opcional) y dirección. Hasta entonces el portal lo lleva a esa pantalla. Luego puede actualizarlos cuando quiera. En el panel, «Vendedores» tiene esas columnas (ocultas por defecto).
- **Código del enlace:** corto e impredecible: iniciales de nombres y apellidos + número registrado del vendedor (contador `VEN`, sin ceros) + 3 caracteres al azar sin letras confusas. Ej.: Jhon Paredes Rosso, vendedor 1 → `/v/jpr1k7m`. Los 3 caracteres evitan adivinar el enlace de otro vendedor. Los enlaces ya compartidos conservan su código.

## Comisión sobre la ganancia (D-33, 2026-12-12)

La organización elige en Configuración comercial si la comisión se calcula **sobre la venta** (como hasta ahora: productos − descuentos, sin envío) o **sobre la ganancia**. La base queda fija en cada comisión al crearse el pedido (`seller_commissions.basis`): cambiar la configuración no altera pedidos en curso.

Liquidación sobre la ganancia (`App\Domain\Sellers\CommissionLiquidation`):

    ganancia = productos − IVA − costo del proveedor − gastos fijos por unidad − gastos % − descuentos (sin IVA) − mensajería que asume la tienda

- **Costo del proveedor:** `order_items.unit_cost`, guardado al vender (incluye el IVA del proveedor cuando IComez no es responsable).
- **Gastos fijos por unidad:** `order_items.unit_expenses`, guardado al vender: flete de entrada, empaque, pasarela fija, envío incluido en el precio y otros gastos del producto (los mismos del motor de precios).
- **Gastos %:** `order_items.expense_percent`, guardado al vender (pasarela % + otros %), aplicado sobre el valor de la línea y redondeado hacia arriba.
- **Descuentos:** el valor del descuento sin su parte proporcional de IVA.
- **Mensajería:** `orders.shipping_cost` (acción «Costo de mensajería» en el pedido). Si no se registró y el envío fue gratis, se usa la tarifa de la zona; si el cliente pagó el envío, no afecta. Solo resta lo que la tienda pone de su bolsillo. Al registrarlo, una comisión «Por pagar» se reliquida; una «Pagada» no se toca.
- **Pedidos anteriores** sin los datos guardados usan la configuración actual. Las líneas sin costo conocido quedan por fuera y se avisa en la liquidación.
- **Sin ganancia no hay comisión** (base 0). El detalle queda en `seller_commissions.breakdown`.

Visibilidad:
- La base sobre la ganancia y el botón «Liquidación» solo los ve quien tiene `offers.view_costs`; los demás ven «Reservada».
- El vendedor ve su %, el texto «sobre la ganancia de cada venta» y el valor de su comisión, nunca costos ni el detalle.
- `unit_expenses`, `expense_percent`, `shipping_cost` y `breakdown` están ocultos en las serializaciones.

Límites conocidos: el stock propio usa el costo de la oferta vigente, no el de su lote de inventario; las devoluciones parciales no existen todavía (un pedido cancelado anula la comisión).

## Recalcular comisiones (2026-12-12)

«Recalcular comisiones» (fila del vendedor en Vendedores y acción en lote en Comisiones, permiso `commissions.manage`) aplica el % actual del vendedor, o el general, a sus comisiones **«Pedido en curso» y «Por pagar»**. Las pagadas y anuladas nunca se tocan.
- **Base:** se conserva; opcionalmente se pasa a la base actual de Configuración comercial.
- **Vista previa:** antes de confirmar muestra cuántas cambian y el total antes → después.
- **Al confirmar:** cada comisión cambiada guarda una nota («Recalculada el … por …: sin % → 15 %») que se ve al pasar el cursor por su estado, y queda en la auditoría. Si nada cambia, no se escribe nada.

## Visitas por entrada y detalle (2026-12-13)

El usuario pidió que cada entrada a la tienda cuente: si alguien entra 3 veces en el día son 3 visitas, no 1.
- **Nueva tabla `store_entries`:** una fila por entrada. Si la última página fue hace menos de 30 minutos, se suma a la misma visita (`pages + 1`); si no, es una visita nueva. Es la regla de sesión de Google Analytics. La sesión solo guarda el número de la visita en curso. Sin IP ni datos personales, con la misma huella diaria y las mismas exclusiones (robots, personal, portales). Se borra a los 2 años.
- **`store_visits` no cambia:** sigue sirviendo para los visitantes únicos y las visitas por producto.
- **Historial:** la migración arma una entrada por visitante y día a partir de `store_visits`.
- **Tarjeta «Visitas a la tienda»** (quien tiene `reports.view`): total de entradas de toda la tienda, visitantes distintos y páginas vistas reales. La conversión sigue siendo por cada 100 visitantes.
- **«Ver detalle →»:** un clic en la tarjeta abre un panel lateral sin salir del inicio. Muestra:
  - enlaces de vendedores frente a otras visitas;
  - visitas, visitantes y pedidos por vendedor;
  - otras visitas por origen: Directo, WhatsApp, Instagram, Facebook, TikTok, Google…;
  - celular frente a computador;
  - página de entrada;
  - hora con más visitas.
- **Correos de promoción:** las visitas son anónimas y no sirven para escribir a nadie. Enviar promociones exige autorización previa y expresa (Ley 1581 de 2012). Si se hace, debe ser con un formulario de suscripción con casilla de aceptación, no capturando datos sin que la persona lo sepa.
