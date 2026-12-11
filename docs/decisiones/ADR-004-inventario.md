# ADR-004 — Inventario: venta desde proveedor con stock propio opcional

- Estado: Aprobada (2026-11-26) — resuelve D-04; D-10 parcial.
- Decisión:
  - La disponibilidad principal es la reportada por las ofertas de proveedor (estado + cantidad reportada + fecha de actualización).
  - Stock propio opcional por variante, sin bodegas ni ubicaciones. Cada cambio queda en `inventory_movements` (entrada, salida, ajuste, reserva, liberación, devolución) dentro de una transacción con bloqueo de fila.
  - Días sin actualizar para marcar una oferta como "Desactualizada": configuración de la organización (`availability_stale_days`), sin valor por defecto; si está vacío, no se marca automáticamente.
- Regla: disponibilidad reportada ≠ reserva. Un pedido de tienda queda "Pendiente" hasta que IComez confirme con el proveedor.

## Lotes del stock propio (2026-12-10)

- Base lista, sin pantallas todavía: tabla `inventory_lots` (variante, proveedor, código de lote, fechas de entrada/fabricación/vencimiento, cantidad recibida y disponible, costo por unidad) y `inventory_movements.inventory_lot_id` opcional.
- El lote va en el inventario y no en el producto: una misma referencia puede tener varios lotes con fechas y costos distintos.
- Permisos: los ve quien tiene `products.view`; los registra quien tiene `inventory.adjust`. El costo del lote nunca se muestra en la tienda.
- Pendiente para cuando haya stock propio: pantallas de entrada de mercancía por lote y salida por vencimiento más próximo (FEFO).
