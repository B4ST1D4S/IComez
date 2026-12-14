# ADR-022 — Guías de despacho del proveedor (contra entrega) y ubicación de entrega

- Estado: Aprobada (2026-12-14).
- El usuario pidió que algunos proveedores (ejemplo: Viral Tech) despachen ellos mismos los pedidos contra entrega con su mensajero, que cobra al cliente.
- Pidió que esto se configure **por proveedor y por método de pago**.
- Al pedir el cliente, la guía debe llegar sola al proveedor con los campos de su formulario:
  - CIUDAD, NOMBRE DEL CLIENTE, DIRECCIÓN/BARRIO, NÚMERO DEL CLIENTE;
  - ID DEL PRODUCTO, CANTIDAD, VALOR A COBRAR;
  - NOMBRE DE TU EMPRESA, NÚMERO DE EMPRESA, NOTAS/NOVEDADES.
- Pidió también un mini módulo con:
  - costo, ganancia y domicilio;
  - si el proveedor ya le pagó a IComez lo recaudado;
  - pestañas pendientes, despachadas, novedad y devoluciones.
- Respuestas del usuario: configuración **por proveedor**; acceso **«Ambos»** (enlace sin clave + portal con usuario); recaudo **«las dos opciones»** (pago automático «Por verificar» al entregar + registro manual).
- Después pidió **reforzar la dirección** pidiendo la ubicación donde quiere recibir el pedido (D-37).
- Luego pidió que el domicilio del proveedor varíe por zona, sin manejar dos tablas de zonas con la misma información (D-38).
- En la prueba pidió registrar una novedad antes de despachar (cliente no contesta, quién recibe, zona de riesgo y punto seguro) (D-39).
- Después pidió:
  - sincronizar el seguimiento del cliente;
  - imprimir la guía;
  - que el proveedor reporte su pago con observación;
  - editar Zonas de envío como en Excel (D-40);
  - accesos para solo cuatro personas: administrador de IComez, encargado del proveedor, quien paga y mensajero (D-41).
- Respaldos:
  - `c:\proyect\respaldos\IComez-2026-12-14-antes-de-guias-contra-entrega-proveedor`;
  - `c:\proyect\respaldos\IComez-2026-12-14-antes-de-ubicacion-en-direccion`;
  - `c:\proyect\respaldos\IComez-2026-12-14-antes-de-tarifas-domicilio-proveedor`;
  - `c:\proyect\respaldos\IComez-2026-12-14-antes-de-novedad-antes-de-despacho`;
  - `c:\proyect\respaldos\IComez-2026-12-14-antes-de-impresion-pago-reportado-y-edicion-en-linea`.

## Decisión

### 1. Configuración (`suppliers`)
- `dispatch_payment_methods` (jsonb): métodos de pago en que el proveedor despacha él mismo.
- `dispatch_fee`: el domicilio que cobra por entrega, en pesos enteros.
- `dispatch_token`: el enlace secreto de su mini módulo.
- En la ficha del proveedor, la sección «Despacho propio» tiene las casillas por método, el domicilio y el enlace para copiar.

### 2. La guía (`supplier_dispatches`, código `GUIA-AAAA-000001`)
- `PlaceOrder` (y el cambio de método de pago) llama a `SupplierDispatches::createFor`: una guía por proveedor que despacha con ese método de pago.
  - Única por pedido y proveedor; si se vuelve a llamar, se actualiza.
- La guía guarda:
  - las líneas: referencia del proveedor (o SKU), nombre, cantidad, precio y costo unitario;
  - los datos de entrega;
  - valor a cobrar, envío incluido, costo de productos y domicilio.
- El envío que pagó el cliente va en la guía solo si esa guía cubre todo el pedido.
- **Ganancia** = valor a cobrar − costo − domicilio. Es lo que el proveedor le transfiere a IComez.
- **Aviso automático:**
  - correo en cola al contacto del proveedor (`SupplierDispatchMail`, después del commit);
  - campana del panel para quien tiene `orders.logistics`, con el botón «Enviar por WhatsApp» listo.
  - WhatsApp automático no es posible sin la API (D-11).

### 3. Estados (`SupplierDispatchStatus`, con `canTransitionTo` e historial)
- Pendiente → Aceptada → Despachada → Entregada.
- Otros estados: Novedad, Devuelta, Sin existencia, Cancelada.
- Novedad, Devuelta, Sin existencia y Cancelada **exigen nota**.
- **Efectos en el pedido:**
  - Aceptar, despachar o entregar confirma la existencia del proveedor. Así el pedido se confirma solo. «Sin existencia» la niega.
  - Si la guía cubre todo el pedido, la logística avanza sola: Preparando → Despachado → Entregado, o Novedad / Devuelto. `ChangeLogisticsStatus` acepta «Despachado» sin guía de transportadora cuando hay una guía de proveedor despachada.
  - «Entregada» crea el pago **«Por verificar»** con origen `supplier` («Lo cobró Viral Tech»).
- **«Pagadas por el proveedor»** es una acción en lote que requiere `payments.approve`:
  - aprueba ese pago y marca la guía como liquidada, con una referencia;
  - el pedido se completa solo.
  - También se puede registrar el pago a mano, como antes.

### 4. Mini módulo del proveedor
- Rutas:
  - `/proveedor/guias/{token}`: sin clave, con throttle;
  - `/portal-proveedor/guias`: con usuario del portal.
- Pestañas: Por despachar, Despachadas, Novedad, Entregadas por pagar, Pagadas a IComez, Devueltas y canceladas.
- Cada tarjeta muestra:
  - los campos del formulario;
  - los botones de estado;
  - las cifras: valor a cobrar, su costo, su domicilio y «Para IComez».
- El proveedor solo ve sus guías.

### 5. Panel: Ventas → «Guías proveedores»
- Pestañas iguales a las del mini módulo, con total por cobrar.
- Filtros por proveedor y estado. Acciones: WhatsApp, cambiar estado, historial y exportar.
- Costo y ganancia solo con `offers.view_costs`.

### 6. Barrio obligatorio con contra entrega
- El mensajero (propio o del proveedor) lo necesita.

### 7. Ubicación de entrega (D-37)
- **En la compra:** el botón «Usar mi ubicación actual» aparece en la página de compra y en la barra del pedido vivo, también cuando los datos están recordados.
  - Lee el GPS del celular con permiso del cliente. Requiere HTTPS.
- **Validación:** es opcional, para no bloquear a quien niega el permiso. Se rechazan lecturas inválidas o con más de 2 km de margen (`Coordinates`).
  - La propiedad es `#[Locked]`: solo cambia con `setDeliveryLocation`.
- **Se guarda** en `orders.delivery_lat`, `delivery_lng` y `delivery_location_accuracy`.
- **Quién la ve:**
  - la guía del proveedor: línea «UBICACIÓN (GPS del cliente)» en WhatsApp, el correo y el mini módulo;
  - el pedido en el panel, con el enlace «Ubicación del cliente»;
  - el mensajero propio, como destino si el cliente no compartió otro en el seguimiento.
- Si el cliente cambia la dirección o el barrio desde la tienda, el punto se borra para no mandar al mensajero a un sitio viejo.

### 8. Domicilio del proveedor por zona (D-38)
- **Una sola lista de zonas:** la de «Zonas de envío». Ahí se crean las zonas y se fija lo que paga el cliente; no hay otra lista de zonas para proveedores.
- **Tarifas del proveedor:** `supplier_zone_fees` (proveedor + zona + valor, única por proveedor y zona) guarda solo lo que cobra cada proveedor por entregar en cada zona.
  - En la ficha del proveedor («Despacho propio» → «Domicilio por zona») aparece una casilla por cada zona, generada desde Zonas de envío. Una zona nueva aparece sola.
  - Junto a cada casilla se ve lo que paga el cliente y la diferencia: «neutro», «te quedan $X» o «pierdes $X por entrega».
  - Casilla vacía = usa el «Domicilio general» del proveedor. Sin general = $0.
  - Los cambios quedan en la auditoría (quién, cuándo, valor anterior).
- **La guía guarda el valor del día:** domicilio y su origen en `delivery_fee_source` (zona, general o corregido a mano). Cambiar una tarifa después no altera guías viejas.
- **Dos valores que no se mezclan:**
  - lo que paga el cliente (envío de la zona, `shipping_charged`);
  - lo que cobra el proveedor (`delivery_fee`).
  - `shippingDifference()` = cliente − proveedor: 0 neutro, negativo sale de la ganancia. El panel lo muestra en el detalle y en la columna «Domicilio».
- **Corregir domicilio de una guía puntual:** acción del panel con `orders.logistics`, motivo obligatorio, valor anterior y nuevo en el historial. No se permite en guías ya pagadas por el proveedor, devueltas o canceladas. Si la guía se regenera, la corrección manual se respeta.
- **El proveedor** ve su domicilio y lo que debe transferir; no ve lo que pagó el cliente de envío ni la ganancia de IComez.

### 9. Novedad antes de despachar y notas (D-39)
- **Llamada previa:** el domiciliario llama al cliente antes de salir para confirmar dirección, quién recibe o un punto seguro si la zona es de riesgo. Si no contesta o hay algo por resolver, marca **«Reportar novedad»** desde Pendiente o Aceptada, con nota obligatoria.
- **Novedad antes de salir:** el pedido **no** se marca despachado. Desde ahí la guía puede aceptarse, despacharse, quedar «Sin existencia» o cancelarse. No puede devolverse ni entregarse como si hubiera salido.
- **Novedad con el paquete en la calle:** igual que antes. El pedido pasa a Novedad y puede reintentarse, entregarse o devolverse. `SupplierDispatch::nextStates()` decide según `dispatched_at`.
- **«Solo anotar»:** guarda una nota en la guía sin cambiar el estado (quién recibe, hora acordada…), con historial.
- **Aviso al equipo:** novedad, devolución, sin existencia y notas avisan en la campana a quien tiene `orders.logistics`, con el WhatsApp del cliente.
- **Valor a cobrar:** el mini módulo lo desglosa en «Productos $X + envío $Y». El envío del cliente es el de «Zonas de envío». Si la zona cobra $0, el domicilio del proveedor sale de la ganancia (no se suma al cobro).

### 10. Sincronía con el cliente, impresión, pago reportado y edición en línea (D-40)
- **Seguimiento del cliente:** muestra cada envío que despacha un aliado, con su estado en palabras del cliente («Preparando», «En camino», «Entregado», «Novedad: te contactaremos») y sus productos. No nombra al proveedor.
  - Si el pedido se reparte («llega en partes»), el resto sigue el avance general.
  - Con contra entrega, «Confirmado» dice «lo pagas al recibirlo» en lugar de hablar de instrucciones de pago.
- **Guía imprimible:** «Imprimir guía» en el mini módulo y «Imprimir» en el panel abren un rótulo para carta o media carta. Lleva código, cliente, celular, dirección, ubicación, ID, cantidad, valor a cobrar y firmas. **Nunca** lleva costos ni ganancia.
  - Rutas: `/proveedor/guias/{token}/imprimir/{guía}` y `/guias/{guía}/imprimir` (panel con `orders.view` o portal del proveedor).
- **«Ya transferí a IComez»:** en «Entregadas por pagar», el proveedor marca guías (o «Marcar todas») y escribe una observación obligatoria con medio, referencia y fecha.
  - Pasan a «Pagadas a IComez» como «pago reportado, IComez confirmando». Es solo un aviso.
  - En el panel aparece la pestaña «Pago reportado» y la campana avisa a quien tiene `payments.approve`.
  - «Pagadas por el proveedor» confirma: aprueba el pago y completa el pedido. Si no se escribe referencia, usa la observación del proveedor.
  - Todas las guías de un proveedor llegan siempre al mismo enlace.
- **Zonas de envío en línea:** envío, gratis desde, tiempo de entrega, contra entrega y activa se editan directo en la tabla, como una hoja de cálculo. Se guarda al salir de la casilla, con validación (enteros ≥ 0) y auditoría.
  - Solo con permiso de gestionar envíos.
  - El botón «Editar» sigue existiendo, para cambiar el nombre.

### 11. Accesos por persona al mini módulo (D-41)
- En el mini módulo solo intervienen cuatro personas: el administrador de IComez (panel), el encargado del proveedor, quien paga y el mensajero.
- En la ficha del proveedor, cada contacto tiene «Acceso a guías» (`supplier_contacts.dispatch_role`) y su propio enlace (`dispatch_token`), que se crea al guardar y se borra al quitar el acceso:

  | Acceso | Ve | Puede |
  |---|---|---|
  | Encargado | todas las pestañas y montos | todo |
  | Pagos | «Entregadas por pagar» y «Pagadas a IComez» | «Ya transferí a IComez» |
  | Mensajero | Por despachar, Despachadas, Novedad; solo el valor a cobrar (sin costos) | Despachada, Entregada, Novedad, Devuelta, Solo anotar, Imprimir |

- El enlace general del proveedor sigue funcionando como el del encargado.
- El historial registra quién actuó: «Juan (mensajero)», «Marta (pagos)».
- Los permisos se validan en el servidor (`DispatchAccessRole`), no solo ocultando botones.

### 12. La logística del proveedor no depende de IComez (D-44)
- **Confirmación automática:** si la guía cubre todo el pedido y el proveedor la acepta, despacha o entrega, el pedido se confirma solo (`ChangeOrderStatus::applyAutomatically`), aunque falte o haya vencido la confirmación de existencias. Después, la logística avanza como siempre.
- **El seguimiento sigue la guía:** `Order::trackingStep()` usa la guía que cubre todo el pedido.
  - «Despachada» (o novedad con el paquete en la calle) = «En camino».
  - «Entregada» = «Entregado».
  - Así el cliente lo ve aunque la logística del pedido no se haya movido.
- **Botones visibles en cada guía (D-43):** Imprimir, Llamar, WhatsApp al cliente y Ver ubicación.

### 13. Mensajero de cada guía y envío por WhatsApp (D-47)
- Cada guía puede tener un mensajero: un contacto del proveedor con acceso de mensajero (`supplier_dispatches.courier_contact_id`).
- El encargado lo elige en la misma tarjeta de la guía. Con «+ Nuevo mensajero» lo crea con nombre y celular y queda asignado en el mismo paso. Su enlace personal se genera solo.
- «Enviar al mensajero» abre WhatsApp con la guía (sin costos) y el enlace personal del mensajero para marcar Despachada, Entregada o Novedad. Queda la hora de envío.
- La lista trae los contactos del proveedor (con acceso de mensajero o sin acceso aún) y los mensajeros de IComez (usuarios con rol mensajero). Al elegir uno de IComez se crea como contacto del proveedor con su correo, para darle su enlace personal; un contacto sin acceso recibe el de mensajero.
- «Nuevo mensajero» está a la vista junto a la lista. «Enviar al mensajero» siempre se ve: si la guía aún no tiene mensajero, abre el alta rápida.
- En el mini módulo no hay «Enviar al proveedor» (quien entra ya es el proveedor); en el panel de IComez sí está, como «WhatsApp proveedor».
- El mensajero ve solo sus guías y las que no tienen mensajero; no puede reasignar.
- IComez hace lo mismo desde el panel: columna «Mensajero» y acciones «Mensajero», «WhatsApp mensajero» y «WhatsApp proveedor».
- El cambio de mensajero queda en el historial de la guía y avisa en la campana.

## Consecuencias
- Los proveedores que despachan no necesitan cuenta, pero el enlace es un secreto. Regenerarlo invalida el anterior.
- El dinero que recauda el mensajero del proveedor no se cuenta como pagado hasta que IComez lo confirma.
- En producción el correo depende de configurar Brevo SMTP en Railway.
