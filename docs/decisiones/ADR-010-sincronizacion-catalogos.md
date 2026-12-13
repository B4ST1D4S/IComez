# ADR-010 — Sincronización de catálogos en línea de proveedores

- Estado: Aprobada (2026-11-28). Desarrolla el punto 4 de ADR-006.
- Contexto: ViralTech SAS no tiene tiempo de enviar archivos. Autorizó a IComez a consumir su catálogo del enlace `https://vercatalogo.com/catalogoviraltechsas01` (informado por IComez el 2026-11-28; la fecha queda en la ficha del proveedor).
- Datos confirmados con IComez:
  - El precio principal del catálogo (`pcia`) es el **costo por unidad a precio de caja, sin IVA**. El IVA que factura el proveedor se configura por fuente (19 % por defecto).
  - IComez compra unidades a precio de caja y las vende sueltas, como tienda normal.
  - El catálogo **no publica cantidades** (existencias en 0, sin control de inventario). La disponibilidad se infiere: si está publicado queda «Reportada disponible»; si desaparece u ocultan, la oferta queda «Agotada».

## Decisión
- Cada fuente (`catalog_sources`) define proveedor, enlace, qué campo de precio es el costo, IVA del proveedor e intervalo de sincronización. Solo sincroniza si el proveedor tiene `catalog_access_authorized_at`.
- Lectura: igual que la página del catálogo. Abre el enlace público, toma la sesión que entrega a cualquier visitante y pide los productos por páginas de 50, con pausa entre páginas. Solo lectura y solo del catálogo registrado.
- **Copia editable en IComez:** un producto nuevo se crea **una sola vez**, como «Importado», sin precio y sin publicar. Lleva nombre legible, variante, oferta (con la paca en notas) y copia de las fotos en el almacenamiento propio. Después, la sincronización **solo** actualiza costo, disponibilidad y nombre del proveedor en la oferta. Nunca toca nombre, fotos, descripción ni precio de venta de IComez.
- **Selección por categoría:** las categorías del proveedor se registran con una sugerencia de categoría IComez. Solo se importan productos nuevos de las categorías que IComez activa.
- **Cambios de costo:** quedan en el historial con origen `sync`. El precio de venta no cambia solo; el precio mínimo se recalcula y el panel marca en rojo los precios que quedaron por debajo.
- **Protección:** si el proveedor devuelve menos de la mitad de lo habitual, no se marca nada como agotado y queda un aviso. Las fallas quedan registradas en la fuente.
- **Publicación rápida:** la acción masiva «Publicar con precio sugerido» pone el precio mínimo (costo + margen + IVA + redondeo) a las variantes sin precio y publica, respetando permisos e historial.
- **Respaldo manual:** se puede importar un archivo JSON copiado del navegador (por defecto parcial: no marca agotados).
- **Ejecución:**
  - El programador corre `icomez:sync-catalogs` cada 15 minutos y cada fuente respeta su intervalo.
  - En local se inicia con `iniciar-icomez.ps1`, que abre la cola y el programador.
  - En producción usa cron más Horizon.
- Permiso nuevo: `catalog_sync.manage` (Compras, Administrador).

## Riesgos
- vercatalogo puede cambiar su página o su servicio sin aviso. El conector falla de forma controlada, conserva los datos y muestra el error en el panel. La versión de cliente está en `config/icomez.php`.
- La autorización cubre solo el catálogo de ese enlace. Para otros proveedores se registra su propia autorización.

## Segunda plataforma: Treinta (2026-12-05)

- **Proveedor:** New Barber (`https://catalogo.treinta.co/newbarber`), barbería. Tiene autorización del proveedor; se registra en su ficha como con Viral Tech.
- **Es una opción nueva:** en «Conectar catálogo» se elige la plataforma («vercatalogo.com» o «Treinta»). El lector de vercatalogo (Viral Tech) no cambió.
- **Qué reutiliza:** lo que viene después de leer (`CatalogSynchronizer`): categorías del proveedor → IComez, «Sin categoría», novedades, costos, agotados, fotos y piloto automático.
  - El formato común `ExternalProduct` ganó campos opcionales: cantidad reportada, precio detal de referencia y descripción.
  - Con vercatalogo esos campos llegan vacíos y todo se comporta igual. Las 44 pruebas previas de catálogo pasan sin cambios.
- **Cómo lee (`App\Domain\CatalogSync\TreintaClient`):**
  - Usa solo páginas públicas. Cada lista muestra hasta 12 productos, así que recorre:
    - las 38 categorías del proveedor (marcas, combos…);
    - los órdenes que ofrece la tienda (nombre, precio, fecha);
    - búsquedas con palabras de los nombres, hasta que no aparecen productos nuevos.
  - Luego abre la ficha de cada producto.
  - **No usa la función interna de paginación de Treinta:** no es una puerta pública para terceros y el control de permisos la bloqueó.
- **Precios:**
  - Variante **«Mayorista»** = costo de IComez; nunca se muestra al cliente.
  - **«Detal»** = referencia interna, guardada en las notas de la oferta.
  - El precio de venta lo calcula IComez con su margen (opción b del usuario).
- **Inventario:**
  - El stock de la variante mayorista se guarda como cantidad reportada (`supplier_offers.reported_quantity`); en 0 queda agotado.
  - El stock mínimo va en las notas.
  - Reservas y stock propio siguen como en ADR-004.
- **Lectura parcial:** como no hay forma pública de saber el total, lo que no aparece en una lectura **no** se marca agotado. En la prueba real se leyeron 430 productos.
- **Tiempo:** cerca de 12 minutos (pausa de 250 ms entre páginas, `icomez.treinta.pause_ms`). Por eso «Sincronizar ahora» lo corre en segundo plano (`SyncCatalogSourceJob`).
- **Pendiente:** aviso cuando el stock del proveedor baje de su mínimo.

### Precio desde el «Detal» del proveedor (2026-12-05)

- **Cambia la opción elegida antes:** el usuario pidió que en New Barber el precio salga del Detal del proveedor, más la mensajería y el IVA si aplica (antes había elegido el margen de IComez).
- **Es una opción por catálogo, apagada por defecto.** Viral Tech no la usa.
  - **«Calcular el precio con el precio detal del proveedor»** (`catalog_sources.use_reference_price`): la ganancia fija del producto queda en Detal − Mayorista.
  - **«Mensajería a sumar por producto»** (`shipping_per_unit`): va al envío incluido del producto.
  - Con esos dos datos, el motor de precios existente sugiere **Detal + mensajería + IVA (si IComez es responsable)**.
- **Dónde se aplica (`App\Domain\CatalogSync\ReferencePriceProfit`):**
  - A productos nuevos y en cada sincronización, solo sobre lo que puso el sistema: si alguien cambió a mano la ganancia o el envío de un producto, se respeta.
  - El botón **«Aplicar a los productos del catálogo»** reemplaza esos valores en todos los productos del catálogo.
- **El Detal se guarda aparte:**
  - En la oferta (`supplier_offers.reference_price`), y se ve en *Productos* como «detal proveedor $…» (solo con permiso de costos).
  - En la lista del catálogo, junto con el stock y la descripción (`catalog_source_items`), para que lleguen al importar desde «Sin categoría».
- **Copia previa:** `c:\proyect\respaldos\IComez-2026-12-05-antes-de-detal-treinta`.

## Sincronización rápida de Treinta (2026-12-09)

- **Páginas en paralelo:** se leen de a `icomez.treinta.concurrency` (4) con la pausa por grupo.
- **Huella:** cada producto guarda en `catalog_source_items.fingerprint` lo que muestra la lista
  (precio más bajo y más alto, existencia total, visible, nombre y foto). Si no cambió, no se abre
  su ficha y se usan los datos guardados. Cada `full_read_hours` (24) se leen todas las fichas
  (`catalog_sources.last_full_read_at`) para cubrir cambios que la lista no muestra.
- **Verificación en vivo al entrar un pedido:** con el proveedor en «Sí: se confirma solo», se abre
  la ficha de cada producto pedido en ese momento; si falla, se usa la última sincronización.
- **Fila propia:** `SyncCatalogSourceJob` va a la cola `sync`; en local `iniciar-icomez.ps1` corre
  un trabajador para `default` y otro para `sync`. El aviso de cola detenida ignora los trabajos
  en curso (solo cuenta los que nadie ha tomado).

## Fotos optimizadas al sincronizar (2026-12-09)

Al descargar las fotos del proveedor, `ImageOptimizer` las convierte a WebP con calidad 82 y conserva la resolución; solo achica las que pasan de 2000 px por lado. Si el WebP no pesa menos, se guarda el original. Los GIF no se tocan porque pueden ser animados, y la transparencia y el giro EXIF se respetan. En una muestra de 40 fotos reales el peso bajó un 49 %. Las fotos ya guardadas no cambian.

## Archivos en Cloudflare R2 (2026-12-10)

- **Dos almacenamientos lógicos** (`App\Support\MediaStorage`):
  - `media`: fotos y videos públicos (productos, categorías, secciones).
  - `private`: comprobantes, fotos y firmas de entrega, guías.
- **En local** apuntan al disco (`storage/app/public` y `storage/app/private`).
- **En la nube** se cambian solo con variables:
  - `MEDIA_DISK=r2` y `PRIVATE_DISK=r2`;
  - `R2_ACCESS_KEY_ID`, `R2_SECRET_ACCESS_KEY`, `R2_ENDPOINT`;
  - `R2_MEDIA_BUCKET`, `R2_PRIVATE_BUCKET`, `R2_MEDIA_URL`.
- **R2 no acepta la ACL pública.** Todo se sube como privado, y las fotos se publican por el dominio del bucket (`media.icomez.co`). El bucket privado no tiene dominio: solo enlaces firmados y temporales.
- **CORS del bucket público (2026-12-12).** El editor de fotos del panel descarga las fotos existentes desde el navegador. Sin CORS se queda en «Cargando · Esperando tamaño». En Cloudflare → R2 → `icomez-media` → Settings → CORS Policy:
  `[{"AllowedOrigins":["https://icomez.co","https://www.icomez.co"],"AllowedMethods":["GET","HEAD"],"AllowedHeaders":["*"],"MaxAgeSeconds":86400}]`.
  Si cambia el dominio, se agrega el nuevo origen.
- **`php artisan icomez:media-to-r2`** (`--dry-run` para simular, `--private` para incluir los privados) sube lo que hay en el disco local:
  - Aligera los JPG y PNG a WebP con `ImageOptimizer`.
  - La versión liviana queda también en local y se actualiza la ruta en la base de datos.
  - No borra los originales y se puede repetir: lo que ya está en R2 no se vuelve a subir ni a comprimir.

## Referencia del producto en su propia columna (2026-12-10)

- `products.reference` guarda la referencia o modelo (p. ej. «602-A», «A2406-971»). vercatalogo no la envía aparte: su `idref`/`modelo`/`codigos` es un código interno (p. ej. `r73qw5qtfj9`) que sigue en `supplier_offers.supplier_reference` para reconocer el producto en cada sincronización.
- Al importar, `ProductReference::fromName()` la toma del final del nombre del proveedor (≈94 % de Viral Tech). El nombre no cambia. Si no se reconoce, queda vacía y se escribe a mano en la ficha; la sincronización no la pisa.
- La migración rellenó la referencia de los productos existentes con la misma regla.

## Catálogos sin precio y costos registrados por el proveedor (2026-12-11)

- **Importar sin precio.** Algunos catálogos (p. ej. Variedades Castaño) no muestran precios: todo llega con `pcia = 0`. Con «Importar aunque no tenga precio» (`catalog_sources.import_without_cost`) el lector acepta esos productos y la oferta queda con `cost_pending = true`. Si la «etiqueta» parece una referencia (sin espacios, con dígitos, no «CONTADO»), se guarda como referencia del producto.
- **Pendiente bloquea.** Mientras la oferta tenga el costo pendiente, `VariantPricing` no calcula precio ni deja publicar. `costOffer()` prefiere cualquier oferta con costo real. En Productos aparece la pestaña «Costo pendiente».
- **El proveedor registra sus precios** en una hoja tipo Excel (`App\Livewire\Supplier\PriceSheet`) con costo (obligatorio), precio sugerido al público, disponible sí/no y cantidad. También puede descargar el Excel, llenarlo y subirlo. Hay dos entradas:
  - un enlace secreto de 7 días sin cuenta (`supplier_price_links`, ruta `/proveedor/precios/{token}`);
  - su usuario del portal de proveedor (`/portal-proveedor/precios`).
- **Solo ve y cambia lo suyo.** Las ofertas de otro proveedor se ignoran y nunca ve el precio de venta ni la ganancia. Las reglas de la hoja están en `SupplierPrices`:
  - el costo debe ser mayor que 0;
  - el precio sugerido no puede ser menor que el costo;
  - una fila sin cambios no se guarda.
- **Revisión.** Cada cambio queda en el historial de costos como «Registrado por el proveedor» y como novedad «Actualizado por el proveedor». El equipo revisa y publica; nada se publica solo.
- **La sincronización respeta lo que registró el proveedor.** No pisa el costo con un 0, ni el «no disponible» o la cantidad cuando el catálogo no trae esos datos.
- **«Pedir costos al proveedor»** está en la ficha del proveedor y en la del catálogo. Requiere `offers.manage`. Crea el enlace y ofrece:
  - enviarlo por WhatsApp al contacto principal;
  - enviarlo por correo (`SupplierPriceRequest`, en cola);
  - copiarlo.
- **Edición rápida.** El equipo con `offers.manage` puede escribir el costo directamente en la columna «Costo» de la tabla de Productos.
- **Elegir qué productos se le piden** (2026-12-11). En Productos, filtra por «Proveedor» y «Costo pendiente» (o la pestaña «Costo pendiente»), selecciona y usa la acción masiva «Pedir costos al proveedor». El enlace guarda la lista (`supplier_price_links.offer_ids`): el proveedor solo ve, descarga y cambia esos productos. Desde la ficha del proveedor o del catálogo el enlace sigue incluyendo todos sus productos.
- **La hoja y el Excel muestran la referencia y la categoría** de cada producto (solo lectura).

## Un solo enlace vigente por proveedor, con prioridades (D-34, 2026-12-12)

«Pedir costos al proveedor» ya no crea un enlace nuevo si el proveedor tiene uno vigente:
- **Productos nuevos:** se suman al mismo enlace como «Prioridad 2», «Prioridad 3»… (`supplier_price_links.offer_groups`), y la fecha de vencimiento no cambia. Solo se crea un enlace nuevo cuando el anterior venció.
- **Productos que ya estaban:** no se repiten. Si el enlace vigente es de todos los productos, no hay nada que sumar.
- **Hoja del proveedor:** muestra una sección por prioridad («Prioridad 1: empieza por aquí»…), y el Excel lleva la columna «Prioridad».
- **Mensaje de WhatsApp:** dice cuántos productos se agregaron y en qué prioridad.
- La hoja del proveedor siempre abre filtrada en **«Sin precio»**; «Todos» queda a un toque (2026-12-12).
- **Reiniciar pruebas de un proveedor (2026-12-13):** `php artisan icomez:reiniciar-costos-proveedor "Nombre"` (acción `ResetSupplierPriceTest`) borra los enlaces de precios del proveedor, lo que registró en la hoja (costo, precio sugerido, disponible, cantidad), su historial de costos, las novedades «Actualizado por el proveedor» y los avisos de la campana. Sus ofertas quedan en costo 0 / pendiente. Quita el precio de variantes sin publicar que solo dependen de ese proveedor; no toca productos publicados. Se usó una vez, con una migración, para las pruebas en producción con Variedades Castaño.
- **Sin referencia:** si el catálogo del proveedor no publica referencia y el nombre no trae un código (p. ej. «Patin Rojo»), la hoja muestra «Sin referencia».
- **Referencia desde la hoja (2026-12-13):** si el producto no tiene referencia, el proveedor puede escribirla en la hoja o en la columna «Referencia» del Excel (máx. 60 caracteres). Si el producto ya tiene referencia, no la puede cambiar; se cambia desde el panel.
- **Excel en el mismo orden que la hoja:** respeta el filtro en pantalla («Sin precio»/«Todos» y la búsqueda) y el orden por prioridad. Con prioridades, la primera columna es «Prioridad».
