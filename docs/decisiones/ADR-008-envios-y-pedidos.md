# ADR-008 — Zonas de envío, pedidos y pagos (v1)

- Estado: Aprobada (2026-11-27). Resuelve D-17 y concreta ADR-007.

## Envíos (D-17)
- Cobertura inicial: Cali y alrededores. El seeder crea Cali, Jamundí, Yumbo, Palmira y Candelaria **inactivas y con tarifa 0**. IComez define la tarifa y las activa en *Configuración › Zonas de envío* (permiso `shipping.manage`).
- Cada zona tiene: tarifa, «envío gratis desde» opcional, texto de tiempo de entrega y si acepta contra entrega.
- Solo las zonas activas aparecen en el checkout. Sin zonas activas, el checkout invita a pedir por WhatsApp.

## Pedidos
- Código `PED-AAAA-NNNNNN` (secuencia atómica, año de Bogotá). Cliente `CLI-NNNNNN`, identificado por su celular (57 + 10 dígitos); un pedido nuevo no sobrescribe el nombre guardado.
- Estados independientes (sección 15.1) con historial (`order_status_changes`):
  - Comercial: Pendiente → Confirmado → En proceso → Completado; Cancelado desde cualquier estado abierto.
  - Financiero: se **deriva** de los pagos aprobados (Sin pago / Pago parcial / Pagado). No se cambia a mano.
  - Logístico: Pendiente de despacho → Preparando → Despachado → En tránsito / En reparto → Entregado; Incidencia (con nota) y Devuelto.
- Reglas:
  - No se mueve la logística sin confirmar el pedido. Empezar a preparar un pedido confirmado lo pasa a «En proceso».
  - Completar exige «Entregado» y «Pagado».
  - Cancelar exige motivo y que el pedido no haya salido ni tenga pagos aprobados (el reembolso llega con el módulo financiero).
- El pedido copia nombre, SKU, precio, IVA incluido y costo de cada línea al momento de la compra. El costo solo se ve con `offers.view_costs`.
- Stock propio (ADR-004): si la variante tiene stock libre suficiente, la línea sale de stock propio y se **reserva**. Si no, sale del proveedor. Al cancelar se libera la reserva; al completar se descuenta y queda un movimiento de salida.

## Pagos
- Se registran manualmente con método, valor, referencia y comprobante (disco privado, máx. 5 MB) y quedan «Por verificar».
- Una transferencia exige comprobante o referencia. No se acepta más del saldo pendiente ni pagos de pasarela manuales.
- Solo `payments.approve` (Finanzas, Administrador) aprueba o rechaza; rechazar exige motivo.

## Seguridad de la tienda
- El carrito guarda solo variante y cantidad en la sesión. Precio y disponibilidad se revalidan en el servidor con las filas bloqueadas al crear el pedido.
- Checkout: máximo 5 pedidos cada 10 minutos por IP, campo trampa contra bots, autorización de datos obligatoria (Ley 1581, versión guardada en pedido y cliente).
- Seguimiento: enlace con token aleatorio de 48 caracteres, limitado a 30 consultas por minuto y marcado `noindex`.

## Permisos nuevos
`orders.view`, `orders.manage`, `orders.cancel`, `orders.logistics`, `payments.register`, `payments.approve`, `shipping.manage`. Su reparto por rol está en `App\Support\Permissions`.
