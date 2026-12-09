# ADR-005 — Precios, IVA, margen y moneda

- Estado: Aprobada parcialmente (2026-11-26) — D-06 parcial, D-08 aprobada.
- Moneda: solo COP. Montos guardados como enteros en pesos (`bigint`), nunca `float`. Porcentajes como `numeric(7,4)`.
- Costos de proveedor: se registran **sin IVA**, con la tarifa de IVA que cobra el proveedor (`cost_tax_rate`).
- IVA de venta: tarifa por producto, heredable de la categoría. El precio al público **incluye IVA** (Estatuto del Consumidor).
- Interruptor `organizations.is_vat_responsible` (pendiente de confirmar con el contador, D-05):
  - `true`: el IVA pagado al proveedor es descontable → costo = costo sin IVA; al precio de venta se le suma el IVA de venta.
  - `false`: el IVA pagado al proveedor es costo → costo = costo × (1 + tarifa proveedor); el precio no discrimina IVA de venta.
- Margen: sobre el precio de venta antes de IVA, configurable por producto o heredado de la categoría. **Sin valor por defecto: un producto sin margen no se puede publicar.**
- Precio mínimo = costos fijos / (1 − margen − % pasarela − % comisión − otros %). La suma de porcentajes debe ser < 100 %.
- Redondeo: configurable por organización (ninguno, $50, $100, $500, $1.000, terminación 900), siempre hacia arriba.
- Precio publicado: lo fija una persona (acepta el sugerido o lo edita). Bajar del mínimo exige permiso específico. Todo cambio queda en historial.
