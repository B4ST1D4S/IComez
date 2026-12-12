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
