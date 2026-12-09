# ADR-007 — Flujo de compra de la tienda (v1)

- Estado: Aprobada (2026-11-26) — "la forma más amigable y segura".
- Flujo:
  1. El cliente navega, arma el carrito y hace el pedido **sin crear cuenta** (nombre, celular, dirección, autorización de datos según Ley 1581).
  2. Se crea el pedido `PED-AAAA-NNNNNN` en estado comercial "Pendiente" y financiero "Sin pago", con enlace seguro de seguimiento.
  3. La página de confirmación ofrece continuar por WhatsApp con el resumen.
  4. IComez confirma disponibilidad con el proveedor y solo entonces solicita el pago.
  5. Pagos v1: transferencia/Nequi con comprobante (aprobado por rol autorizado) o contra entrega. Pasarela (D-07) se integra después mediante un adaptador.
- Por qué: no se cobra nada que no se pueda entregar (evita reembolsos), no se manejan datos de tarjetas y el cliente usa el canal que ya conoce.
