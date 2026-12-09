# ADR-018 — Automatización de catálogo, pedidos y pagos, con trazabilidad

- Estado: Aprobada (2026-11-30). El usuario pidió que el proceso dependa lo menos posible de una persona y sea seguro para el cliente y el proveedor.
  - No confía en que «lo que está en el catálogo está disponible» (ViralTech): cada pedido se confirma con el proveedor, salvo que este tenga una API de existencias conectada.
  - Toda venta debe dejar la guía registrada y guardada para la trazabilidad y las devoluciones.

## Decisión

### Catálogo en piloto automático (`CatalogAutopilot`)
Corre después de cada sincronización y cada 5 minutos (`icomez:automation`). Todo queda en el historial como «automático», sin usuario.

1. **Publicar solo:** opción por categoría del proveedor (`catalog_source_categories.auto_publish`). Se publica lo importado que ya tiene foto, categoría y precio sugerido calculable. Si falta algo (ganancia, IVA), queda en «Importados por revisar».
2. **Precio al subir el costo** (`organizations.auto_reprice_on_cost_increase`, encendido): si el precio queda bajo el mínimo, sube al sugerido. **Nunca baja precios solo.**
3. **Agotado automático** (`organizations.auto_pause_out_of_stock`, encendido):
   - Si el proveedor deja de publicar el producto y no hay stock propio ni otra oferta disponible, pasa a «Agotado» (`products.auto_paused_at`).
   - Al volver, se reactiva solo, pero solo lo que el piloto agotó.
4. **Seguridad del modo automático:** las acciones del dominio aceptan usuario nulo para el modo automático. Sin usuario no hay excepciones: nunca bajo el mínimo y solo confirmar o completar pedidos.

### Existencia confirmada por pedido (`SupplierConfirmations`)
5. **Consulta al proveedor:** al crear el pedido (o sumar productos), se abre una consulta por proveedor con un **enlace secreto que vence** (24 h configurables).
   - El proveedor responde «Sí hay / No hay» por producto, sin cuenta, en `/proveedor/confirmar/{token}`.
   - Solo ve referencias y cantidades: **ni datos del cliente ni precios de venta**.
   - El panel tiene «Preguntar a {proveedor}» (WhatsApp con el mensaje y el enlace), «Respuesta del proveedor» (si respondió por chat) y «Nuevo enlace».
6. **Resultado de la consulta:**
   - Si todos confirman, el pedido pasa solo a «Confirmado».
   - Si falta algo, queda pendiente y el Radar avisa.
   - Lo que sale completo del stock propio se confirma solo.
7. **Configuración por proveedor** (`suppliers.stock_confirmation_mode`):
   - **«ask»** (por defecto): se le pregunta por el enlace.
   - **«api»**: se consulta su API (`SupplierStockChecker`, registradas en `icomez.stock_checkers`). Si la API confirma todo, no se le pregunta. Si falla o falta algo, se le pregunta por enlace.
   - Hoy no hay ninguna API conectada.

### Trazabilidad
8. **Guías** (`shipments`):
   - Pasar a «Despachado» exige una guía registrada (transportadora, número y **foto o PDF obligatorio**, en disco privado) o un mensajero asignado (su entrega ya guarda foto y firma).
   - Al registrar la guía de envío, el pedido pasa solo a «Despachado».
   - Una devolución exige guía de devolución o una nota.
   - El cliente ve la guía y el enlace de rastreo en el seguimiento y en el mensaje de WhatsApp.

### Pagos y cierre
9. **Datos de pago** (banco, cuenta, titular, Nequi) en Configuración comercial. Se muestran al cliente **solo después de confirmado** el pedido (ADR-007), en el seguimiento y en el WhatsApp.
10. **Comprobante del cliente:** lo sube desde el seguimiento (foto o PDF, máx. 5 MB, máx. 3 por revisar, con límite de intentos). Queda «Por verificar» (`payments.source = customer`).
11. **Contra entrega:** el mensajero registra el efectivo cobrado al entregar (`deliveries.cash_collected`). Queda como pago «Por verificar» a su nombre hasta que el equipo recibe el dinero.
12. **Completar solo:** entregado + pagado → «Completado», en cualquier orden (`OrderAutoCompletion`). La comisión del vendedor se causa sola.

## Consecuencias
- El equipo solo atiende excepciones, que el Radar muestra:
  - proveedores sin responder o sin existencia;
  - pagos por verificar;
  - productos bajo el mínimo, agotados o sin categoría.
- Confirmar a mano sigue permitido (por ejemplo, si el proveedor confirmó por llamada) y queda en el historial.
- Pasarela de pago (D-07) y WhatsApp Business API (D-11) siguen pendientes: con ellas, el pago y los avisos también serían automáticos.

## Medios de pago configurables (2026-12-07)

- **Dónde:** Configuración comercial → **«Medios de pago en la tienda»** (`organizations.payment_options`, `App\Support\PaymentOptions`). Pedido del usuario.
- **Estados:**
  - **Transferencia o Nequi** y **Contra entrega**: Activa u Oculta. Contra entrega además depende de la zona.
  - **Pago en línea** y **Paga a cuotas**: Pronto (anuncio, no se puede elegir) u Oculta. «Paga a cuotas» lleva el texto de entidades editable («Addi, Sistecrédito»).
  - Pasarán a «Activa» cuando estén integrados.
- **Reglas:**
  - No se puede guardar sin al menos un medio activo.
  - El servidor rechaza un medio oculto en el pedido nuevo, al cambiar el pago de un pedido abierto y al crear el pedido (`PlaceOrder`), aunque se intente forzar.
  - Si el medio recordado del cliente se ocultó, se elige el primero activo.
- **Copia previa:** `c:\proyect\respaldos\IComez-2026-12-07-antes-de-medios-de-pago`.

## Confirmación por catálogo y «Todo disponible» (2026-12-08)

Algunos proveedores indican que lo publicado en su catálogo tiene existencias. La ficha del
proveedor ofrece ahora tres modos (`suppliers.stock_confirmation_mode`):

- `catalog` — **Si está en su catálogo, hay existencias.** Al crear el pedido se confirma solo
  (`responded_via = catalog`) si cada producto sigue activo y disponible en su catálogo y la
  cantidad pedida no supera la cantidad que reporta (si la reporta). Si algo no está publicado,
  está agotado o no alcanza, la consulta queda abierta y se le pregunta por WhatsApp con su enlace.
- `ask` — **Preguntarle siempre**, aunque esté publicado: WhatsApp con el enlace de IComez.
- `api` — igual que antes.

En el enlace del proveedor hay atajos «Todo disponible» / «Nada disponible» que marcan todos
los productos de una vez; después puede ajustar uno a uno antes de enviar. Lo confirmado por
catálogo queda en el historial del pedido y en el detalle del panel.

### Cómo se le pregunta (2026-12-09)

Campo aparte `suppliers.stock_question_channel`, que aplica cuando hay que preguntar (modo «No:
preguntarle siempre», o modo catálogo/API cuando algo no cuadra):

- `link` (por defecto) — el botón «Preguntar a…» abre WhatsApp con el mensaje y el **enlace de la
  página de IComez** donde está pendiente la confirmación.
- `whatsapp` — mensaje sin enlace; responde en el chat y el equipo lo registra con «Respuesta del
  proveedor».
- `none` — no se muestra el botón; el equipo confirma en el panel.

El envío sigue siendo con el botón (wa.me, sin costo). Enviar automático requiere la API oficial
de WhatsApp Business; queda para más adelante.

En la ficha, `none` se muestra como **«No aplica (por ningún medio)»** y se elige sola al marcar
«Sí: se confirma solo» o «Por su API»; al volver a «No: preguntarle siempre» pasa a `link`.
Se puede cambiar a mano en cualquier caso.

## Entrega sin pago solo con autorización del personal (2026-12-09)

Hallazgo de revisión (severidad media): el mensajero podía entregar un pedido con saldo
pendiente porque `CompleteDelivery` confiaba en un booleano enviado desde el navegador.

- La autorización vive en la base de datos: `deliveries.unpaid_authorized_by/at/note`. La registra
  `AuthorizeUnpaidDelivery` (permiso `payments.approve`, motivo obligatorio, queda en el historial).
  Botón del pedido: «Autorizar entrega sin pago». Contra entrega nunca se autoriza.
- `CompleteDelivery` exige esa autorización; el valor del navegador solo expresa la elección del
  mensajero y no basta. Sin autorización el portal muestra «Sin pago no se entrega».
- El mensajero siempre registra cómo pagó el cliente (efectivo o transferencia/Nequi con
  comprobante), más foto de la entrega y firma de quien recibe.
- El efectivo cobrado se muestra en el pedido como «Efectivo por recibir del mensajero» hasta que
  la tienda lo aprueba al recibirlo.
