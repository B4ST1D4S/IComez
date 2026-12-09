# ADR-004 — Inventario: venta desde proveedor con stock propio opcional

- Estado: Aprobada (2026-11-26) — resuelve D-04; D-10 parcial.
- Decisión:
  - La disponibilidad principal es la reportada por las ofertas de proveedor (estado + cantidad reportada + fecha de actualización).
  - Stock propio opcional por variante, sin bodegas ni ubicaciones. Cada cambio queda en `inventory_movements` (entrada, salida, ajuste, reserva, liberación, devolución) dentro de una transacción con bloqueo de fila.
  - Días sin actualizar para marcar una oferta como "Desactualizada": configuración de la organización (`availability_stale_days`), sin valor por defecto; si está vacío, no se marca automáticamente.
- Regla: disponibilidad reportada ≠ reserva. Un pedido de tienda queda "Pendiente" hasta que IComez confirme con el proveedor.
