# ADR-006 — Fuentes de catálogo

- Estado: Aprobada (2026-11-26) — resuelve D-15.
- Contexto: los proveedores casi no envían archivos. Sus catálogos están en vercatalogo.com, que carga los productos desde una API interna con token de sesión (no hay datos en el HTML ni exportación pública).
- Decisión, en orden:
  1. Carga manual rápida (foto + nombre + proveedor + costo en un formulario), pensada también para celular.
  2. Importación XLSX/CSV con mapeo de columnas guardado por proveedor, vista previa y aprobación.
  3. PDF con texto (Fase 1C) y OCR/imágenes (Fase 3).
  4. Conector a vercatalogo **solo con autorización escrita de cada proveedor**, guardada como evidencia. Sin autorización no se extrae.

## Abreviatura visible del proveedor (2026-12-05)

- Cada proveedor tiene una abreviatura (`suppliers.short_code`, ej. **VTC_01**) para reconocerlo a simple vista. Pedido del usuario.
- **Cómo se genera** (`App\Domain\Codes\SupplierShortCode`):
  - Toma las iniciales del nombre, sin sufijos legales (SAS, LTDA…).
  - Si salen menos de 3 letras, completa con las consonantes de la última palabra.
  - Agrega un número de 2 dígitos, único en la organización.
  - El administrador la puede cambiar en la ficha del proveedor; si la deja vacía, se vuelve a generar sola.
- **Dónde se ve:**
  - Como marca de agua discreta en las tarjetas de los 7 estilos, en la esquina libre de la foto que tiene cada uno.
  - En el detalle del pedido del panel, junto a cada producto.
  - En el portal del mensajero, para saber dónde recoger cada producto.
- **Visible para todos los visitantes**, por decisión del usuario, aunque se le advirtió que la abreviatura permite deducir el proveedor. Solo se muestra la abreviatura: nunca el nombre, el costo ni otros datos.
- **Copia previa:** `c:\proyect\respaldos\IComez-2026-12-05-antes-de-abreviatura-proveedor`.
