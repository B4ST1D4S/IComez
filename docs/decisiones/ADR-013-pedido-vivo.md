# ADR-013 — «Pedido vivo»: forma de compra sin carrito tradicional

- Estado: Aprobada (2026-11-28). El usuario pidió una compra «autónoma y fácil», más original que la de los marketplaces, y escogió dejar las tres opciones propuestas.
- Contexto: el flujo anterior (catálogo → carrito → checkout de 3 pasos) era igual al de cualquier tienda. El prompt maestro pide pocos pasos por tarea (sección 5) y no copiar funciones solo porque otros las tienen (sección 32).

## Decisión
1. **Barra de pedido vivo** (reemplaza al carrito):
   - Una barra fija abajo muestra fotos, cantidad, total, si el envío está incluido y el tiempo de llegada.
   - Al tocarla se abre un panel con productos, zona, datos, pago y autorización.
   - El pedido se confirma **deslizando** («Desliza para pedir»), sin ir a otra página. Hay alternativa de un toque y con teclado (WCAG 2.2, 2.5.7).
   - La página `/checkout` se mantiene como versión completa y comparte la lógica (`PlacesStoreOrder`).
2. **«Lo quiero»** en la tarjeta y en la ficha suma el producto y abre el pedido listo para confirmar. El botón «+» lo suma a la barra sin interrumpir.
3. **Sumar al pedido abierto:** mientras un pedido web siga *Pendiente* y sin pagos (`Order::acceptsCustomerAdditions`), lo nuevo se suma a ese pedido (`AddItemsToOrder`):
   - El cliente no vuelve a escribir datos.
   - El envío **nunca sube**: se conserva el cobrado o baja a gratis si se alcanza el umbral.
   - Queda en el historial del pedido.
   - Quien abre el enlace de seguimiento también puede sumar.
4. **Terminar por WhatsApp:** abre el chat con la lista, los códigos `PROD-…`, el envío y el total. No crea el pedido.
5. **Registro en el panel** (`/admin/pedidos/registrar`, permiso `orders.create`):
   - Pedidos de WhatsApp, Instagram, Facebook, Marketplace, otras redes o venta directa.
   - Al **pegar el mensaje** de WhatsApp se llenan solos los productos (`ChatOrderParser`).
   - Si el celular ya es cliente, se llenan su nombre y su última dirección.
   - Se puede acordar un envío distinto al de la zona y usar zonas inactivas.
   - Acepta efectivo además de transferencia y contra entrega.
   - Exige la autorización de datos del cliente.
   - Usa `PlaceOrder`, con las mismas reglas de precio, disponibilidad y reserva que la tienda.
6. **«Entregar en»:** en el encabezado el cliente elige su zona una vez. La ficha muestra «Envío a X: $Y · llega en Z».
7. **Datos recordados** (`BuyerProfile`):
   - Se guardan en la sesión. En una cookie cifrada por 180 días solo si el cliente marca «Recordar mis datos en este dispositivo», que viene marcada y se puede desmarcar.
   - No se guardan datos de pago.
   - Si la autorización de datos ya se dio con la versión vigente de la política, llega marcada.
   - La política de datos lo explica.

## Pagos (D-07)
- Por ahora no hay pasarela: transferencia o Nequi con comprobante, y contra entrega en las zonas que lo permitan. La integración (Wompi recomendada) se conecta cuando exista la cuenta.

## Siguiente fase acordada
- **Unidades de venta:** unidad, paca y caja, con precio propio.
- **Listas de precio:** cliente final y revendedor.
- **Revendedores en los dos modelos:**
  - Enlace o código con comisión.
  - Compra a precio de revendedor para revender por su cuenta.

## Cambiar la dirección al confirmar (2026-12-02)
- En la barra del pedido vivo (igual en todos los estilos de la tienda), el cliente puede corregir la dirección:
  - **Pedido nuevo:** botón «Cambiar» en «Tus datos» (ya existía).
  - **Pedido abierto** (sumar al pedido): botón «Cambiar» en la tarjeta del pedido; edita dirección, barrio y referencia (`ChangeDeliveryAddress::byCustomer`).
- Solo mientras el pedido siga en confirmación; luego, por WhatsApp.
- La **zona no se cambia** ahí, porque define el valor del envío ya calculado; para otra zona, WhatsApp o pedido aparte.
- Queda en el historial del pedido con la dirección anterior, y el próximo pedido usa la dirección nueva.
