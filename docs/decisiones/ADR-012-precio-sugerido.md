# ADR-012 — Precio sugerido, ganancia en % o pesos y gastos por producto

- Estado: Aprobada (2026-11-28). Respuestas de IComez:
  - La ganancia se calcula como **% sobre el precio de venta**. En cada producto también puede ser **pesos fijos**.
  - ViralTech **no cobra IVA** sobre su precio por mayor: IVA del proveedor = 0 % en su fuente y en sus ofertas.
  - El envío se puede incluir en el precio o cobrar aparte según el producto. **Nada queda por defecto.**
  - El precio **se sugiere y lo aplica una persona**: nunca cambia solo.

## Fórmula
```
costo total = compra (+ IVA del proveedor si IComez no lo descuenta) + transporte/recogida
              + envío incluido + otros gastos + empaque + comisión fija de pasarela
precio sugerido:
  ganancia %     → costo total ÷ (1 − margen − % variables × (1 + IVA)) × (1 + IVA)
  ganancia pesos → (costo total + ganancia) ÷ (1 − % variables × (1 + IVA)) × (1 + IVA)
  + redondeo de Configuración comercial (siempre hacia arriba)
```
Ejemplo: compra $29.000, sin IVA, margen 30 % → **$41.429**.

## Dónde se ve y se edita
- **Ficha del producto › «Precio y rentabilidad»:** precio de compra, IVA del proveedor, transporte, ganancia (% o pesos), IVA de venta, envío incluido y otros gastos. Muestra el desglose en vivo, el precio sugerido, el publicado, la ganancia real y el historial del precio de compra.
- **Botón «Aplicar precio sugerido»:** en la ficha y como acción masiva en la lista de productos.
- **Lista de productos:** columnas Proveedor, Compra, IVA prov., Gastos, Ganancia, Sugerido, Publicado (en rojo si está por debajo del sugerido) y Margen real. Solo con `offers.view_costs`.

## Historial
- **Precio de compra:** `supplier_offers.cost`. Cada cambio va a `offer_cost_changes`, con anterior, nuevo, origen (manual, importación o sincronización), usuario y fecha. Se ve en la ficha y en «Ofertas › Historial».
- **Precio publicado:** cada cambio va a `variant_price_changes`, con el motivo.
- La sincronización con el proveedor sigue actualizando el precio de compra. Un cambio manual del costo se reemplaza en la siguiente sincronización.
