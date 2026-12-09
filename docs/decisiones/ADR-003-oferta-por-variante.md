# ADR-003 — La oferta del proveedor se asocia a la variante

- Estado: Aprobada (2026-11-26) — resuelve D-03b.
- Contexto: un mismo producto (ej. "Audífonos X") puede venderse en varios colores o modelos; cada proveedor puede tener costo y disponibilidad distintos por color.
- Decisión: `supplier_offers.product_variant_id`. Todo producto maestro tiene al menos una variante (la "predeterminada" si no hay colores/tallas). El precio de venta, el stock propio y las reservas también viven en la variante.
- Consecuencias: la carga manual crea producto + variante predeterminada + oferta en un solo paso para que el usuario no perciba la complejidad.
