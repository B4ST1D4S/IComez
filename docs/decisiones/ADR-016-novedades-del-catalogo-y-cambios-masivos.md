# ADR-016 — Novedades del catálogo y cambios masivos

- Estado: Aprobada (2026-11-30). El usuario pidió ver en detalle lo que cambia en cada sincronización (productos sin categoría, cambios de precio, novedades), de forma fácil de ver, exportable y con actualización manual y masiva.

## Decisión
1. **Registro de cada sincronización** (`catalog_sync_runs`): quién la hizo (o «automática»), cuándo y su resumen.
2. **Novedades producto por producto** (`catalog_changes`, solo inserción, se guardan 180 días):
   - Tipos: creado en IComez, nuevo en el proveedor (no importado), subió el costo, bajó el costo, agotado, volvió a estar disponible.
   - Los cambios de costo guardan el costo anterior y el nuevo (confidenciales: solo con `offers.view_costs`).
   - Lo «nuevo en el proveedor» no se anuncia en la primera lectura del catálogo, para no llenar la bandeja.
3. **Copia del catálogo del proveedor** (`catalog_source_items`): todo lo que publica, importado o no. Permite importar productos sueltos aunque su categoría no esté elegida (`ImportCatalogItems`), con el mismo resultado que la sincronización: producto «Importado», sin precio ni publicar.
4. **Panel → Abastecimiento:**
   - **Novedades del catálogo:** pestañas (sin revisar, subió/bajó el costo, nuevos, agotados, nuevos en el proveedor), precio actual frente al sugerido con aviso «bajo el mínimo», filtros por catálogo, sincronización, fecha y «sin categoría». En lote: marcar revisadas, aplicar precio sugerido (queda en el historial de precios) y exportar a Excel. La notificación de cada sincronización lleva el botón «Ver novedades».
   - **Productos del proveedor:** pestañas sin importar / importados / agotados, filtro por categoría del proveedor, importación en lote a una categoría de IComez y exportación.
5. **Productos:** pestañas «Importados por revisar», «Sin categoría» y «Sin precio»; cambio de categoría en lote; exportar a Excel y **«Actualizar desde Excel»** (código, nombre, categoría, precio, destacado y motivo). Cada precio pasa por `UpdateVariantPrice`: respeta permisos, el mínimo (bajo el mínimo exige permiso y motivo) y deja historial. Las filas con error se reportan sin detener las demás.
6. Excel con `openspout` (ya instalado): `.xlsx` de salida; se acepta `.xlsx` o `.csv` (separador `,` o `;`).

## Consecuencias
- La sincronización sigue sin cambiar precios por sí sola (ADR-012): solo avisa y propone; una persona aplica.
- Permisos: las novedades y la importación exigen `catalog_sync.manage`; los costos, `offers.view_costs`.

## Ajuste (2026-11-30): un solo módulo, pensado para celular
A pedido del usuario, todo quedó en **Abastecimiento → Sincronización de catálogos** (`/admin/sincronizacion`), sin abrir otras pantallas:
- **Tarjetas con conteo de entrada:** Sin categoría, Subió el costo, Bajó el costo, Nuevos, Agotados y Todos. Filtran la tabla con un toque. La pantalla abre en la primera que tenga pendientes. En el celular reemplazan a las pestañas, que se vuelven una lista sin conteos.
- **«Sin categoría»:** productos importados sin categoría, o sin importar cuya categoría del proveedor no está enlazada (incluye «SIN CATEGORÍA» del proveedor).
- **Categoría en la misma fila:** se elige en la fila. Si el producto no estaba importado, se importa solo en esa categoría, y su novedad queda revisada (`CategorizeCatalogItems`).
- **En lote:** «Asignar categoría», con la opción de hacer lo mismo con lo nuevo de esa categoría del proveedor (la enlaza e importa sola en adelante); también aplicar precio sugerido, marcar revisados y exportar.
- **Botones de la pantalla:** «Sincronizar ahora» está en la misma pantalla. Los catálogos conectados y el historial de novedades quedan en «Más» y salen del menú.
- **En el celular:** se ocultan foto, costo y precio; la novedad se muestra bajo el nombre.
