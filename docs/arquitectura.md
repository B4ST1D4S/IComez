# IComez — Estructura y arquitectura

Actualizado: 2026-12-02 · Versión en línea: https://claude.ai/artifact/EQQFB44JqHZCL4PkUG6HfQ

## Resumen

IComez es **una sola aplicación web hecha en Laravel**. Reúne la tienda en línea, el panel de administración y los portales de cliente, vendedor, mensajero y proveedor. Es una plataforma de comercio multimarca con entrega en Cali y alrededores, que vende productos de proveedores sin tenerlos en bodega: confirma la disponibilidad antes de cobrar.

- **Para quién:** clientes finales, el equipo interno (operaciones, compras, ventas, logística, finanzas y marketing), vendedores por comisión, mensajeros y proveedores.
- **Fase actual (1):** tienda, catálogo sincronizado con proveedores, pedido vivo, pagos con aprobación, entregas con mensajero, vendedores y comisiones, 7 estilos visuales, «Descubre», botones sociales y videos de producto.
- **Fase 2 (planeada):** vitrinas propias para vendedores y proveedores (tipo Shopify), comentarios moderados y carga masiva para crear productos.
- **Fase 3 (planeada):** servicios de IA con FastAPI.
- **Estado de calidad:** 251 pruebas automáticas pasan; el análisis estático no marca errores.
- **Requisitos y decisiones:** `docs/prompt-maestro.md` y 20 decisiones de arquitectura en `docs/decisiones/` (ADR-001 a ADR-020).

## Stack y entorno local

El stack está aprobado y no se cambia sin autorización (ADR-002).

| Capa | Tecnología | Para qué |
| --- | --- | --- |
| Lenguaje y framework | PHP 8.5 · Laravel 13 | Toda la aplicación |
| Base de datos | PostgreSQL 18 | Datos de negocio |
| Cola, caché y sesiones | PostgreSQL por defecto; **Redis opcional** (cliente predis) para ventas en volumen | Trabajos en segundo plano, límites contra abuso y candados de tareas |
| Panel de administración | Filament 5 en `/admin` | Gestión interna con permisos |
| Tienda y portales | Livewire 4 · Alpine · Tailwind 4 · Vite | Páginas interactivas generadas por el servidor |
| Fuentes | Inter, Sora, Unbounded, Silkscreen (alojadas en el propio sitio) | Identidad de marca y estilos visuales |
| Calidad | Pest 4 · Larastan · Pint | Pruebas, análisis estático y formato |
| Producción con Redis | Horizon (Linux) | Monitor de colas (solo cuando la cola usa Redis) |

**Entorno local en Windows** (todo portátil; no usa `C:\xampp` ni `C:\php`):

- **Herramientas:** en `c:\proyect\tools` están PHP, Composer, PostgreSQL (datos en `pgdata`) y Redis (opcional; hoy la cola y la caché usan PostgreSQL).
- **Arranque completo:** `c:\proyect\tools\iniciar-icomez.ps1`. Abre en ventanas aparte el servidor web (`http://127.0.0.1:8000`) y la cola con el programador de tareas.
- **Solo base de datos y Redis:** `c:\proyect\tools\services.ps1 start|stop|status`.
- **Claves:** fuera del repositorio, en `c:\proyect\tools\secrets.local.env` y `.env`.
- **Copias de seguridad:** en `c:\proyect\respaldos\`, con el código y `base-de-datos.dump`.

## Arquitectura general

```
                 Clientes            Equipo interno          Usuarios de portal
            (navegan y compran)  (entra con dos pasos)  (vendedor, mensajero, proveedor)
                     │                    │                        │
┌────────────────────┼──── Aplicación Laravel · un solo servidor ──┼───────────────┐
│                    ▼                    ▼                        ▼               │
│          Tienda · Livewire     Panel · Filament (/admin)       Portales          │
│          catálogo, ficha,      pedidos, catálogo, pagos,   ventas y comisiones,  │
│          Descubre, pedido      diseño de la tienda         rutas, confirmar      │
│          vivo, seguimiento                                 disponibilidad        │
│                    │                    │                        │               │
│                    ▼                    ▼                        ▼               │
│   ┌────────────────────── app/Domain · reglas de negocio ───────────────────┐    │
│   │  Catálogo · Precios · Pedidos · Pagos · Entregas · Vendedores · Estilos │    │
│   └─────────────────────────────────────────────────────────────────────────┘    │
└─────────┬───────────────────┬────────────────────┬────────────────────┬──────────┘
          ▼                   ▼                    ▼                    ▼
     PostgreSQL             Redis              Archivos           Cola y tareas
  (datos, cola, caché)  (opcional, volumen) (fotos y videos)    (cada 5 y 15 min)
```

Las tres entradas (tienda, panel y portales) llaman al mismo núcleo de negocio, que guarda los datos en PostgreSQL, usa Redis y deja trabajos en cola. La cola sincroniza los catálogos de proveedores cada 15 minutos y automatiza pedidos y pagos cada 5 minutos.

## Estructura de carpetas

Regla de oro: **la lógica de negocio vive en `app/Domain`**. Las pantallas (Filament, Livewire y controladores) solo la llaman. En el código, los nombres van en inglés y los comentarios y textos en español.

| Carpeta | Qué contiene |
| --- | --- |
| `app/Domain/*` | Reglas y acciones de negocio, organizadas por módulo (ver la sección siguiente) |
| `app/Models` | 36 modelos Eloquent: producto, variante, oferta, pedido, pago, entrega, etc. |
| `app/Enums` | Estados y opciones con su máquina de estados (`canTransitionTo`): estado del pedido, método de pago, estilo de tienda, paleta |
| `app/Filament` | Panel `/admin`: 14 módulos (Pedidos, Productos, Proveedores, Vendedores, Diseño de la tienda…) y las páginas de inicio y configuración comercial |
| `app/Livewire/Store` | Tienda interactiva: catálogo, ficha (Lo quiero), pedido vivo, checkout, seguimiento, «Descubre» y portal del mensajero |
| `app/Livewire/Panel` | Piezas Livewire del panel (selector de paleta) |
| `app/Http` | Controladores de páginas públicas, ingreso y portales; middleware (portales, visitas, colores del panel) |
| `app/Policies` | Permisos por modelo, validados en el servidor |
| `app/Support` | Servicios transversales: apariencia, temas, dinero, WhatsApp, permisos, configuración social, organización actual |
| `app/Jobs` · `app/Console` | Trabajos en cola y comandos (sincronizar catálogos, automatización) |
| `database/migrations` · `factories` · `seeders` | Estructura de la base, datos de prueba, roles y permisos |
| `resources/views` | Plantillas Blade: tienda, estilos (`store/themes`), panel, portales y correos |
| `resources/css` | `app.css` (base y paletas) y `themes.css` (los 7 estilos visuales) |
| `routes/web.php` · `console.php` | Rutas públicas y de portales; tareas programadas |
| `lang/es` | Textos y mensajes de validación en español |
| `tests/Feature` · `tests/Unit` | 251 pruebas Pest |
| `docs/` | Prompt maestro, decisiones de arquitectura (ADR) y este documento |
| `storage/app/public/products` | Fotos y videos subidos (la base solo guarda la ruta) |

## Módulos de negocio

Cada módulo de `app/Domain` agrupa las reglas de un área. Sus acciones son las únicas que cambian datos importantes, y cada cambio queda en el historial.

| Módulo | Responsabilidad | Piezas clave | Decisión |
| --- | --- | --- | --- |
| Catalog | Crear y publicar productos, precio sugerido, cambios masivos por Excel | `BulkUpdateProducts`, `PublishWithSuggestedPrice`, `CatalogAutopilot` | ADR-012, ADR-016 |
| CatalogSync | Traer los catálogos de proveedores cada 15 min, categorizar y descargar fotos | `CatalogSynchronizer`, `VercatalogoClient`, `ImportCatalogItems` | ADR-006, ADR-010 |
| Pricing | Precio con margen, IVA, envío incluido y redondeo, siempre en enteros | `PriceCalculator`, `PriceBreakdown` | ADR-005 |
| Inventory | Movimientos de stock propio y reservas | `RecordInventoryMovement` | ADR-004 |
| Sales | Carrito y datos recordados del comprador | `Cart`, `BuyerProfile` | ADR-007 |
| Orders | Crear pedidos, sumar al pedido abierto, estados, pagos con aprobación, confirmación con el proveedor, progreso | `PlaceOrder`, `AddItemsToOrder`, `RegisterPayment`, `ChangeDeliveryAddress`, `OrderProgress` | ADR-008, ADR-013, ADR-018 |
| Deliveries | Asignar mensajero, ruta, cobro contra entrega, foto y firma de la entrega | `CompleteDelivery`, `DeliveryLogistics` | ADR-014 |
| Sellers | Enlaces de referido, comisiones y panel del vendedor | `SellerReferrals`, `SellerCommissions` | ADR-017 |
| Storefront | Estilos visuales: borrador, publicación, vista previa e historial | `StoreThemes` | ADR-015, ADR-019 |
| Engagement | «Me gusta» y guardados, con o sin cuenta | `ProductReactions` | ADR-020 |
| Analytics | Ventas, visitas y conversión en el inicio del panel | `SalesAnalytics` | ADR-017 |
| Access | Usuarios, roles y portales | Acciones de acceso | ADR-011 |
| Codes | Códigos visibles (`PROV-00001`, `PED-2026-000123`) generados con la fila bloqueada | `CodeGenerator` | ADR-001 |

**Tareas automáticas:**

- **Cada 15 minutos:** sincroniza los catálogos.
- **Cada 5 minutos:** corre la automatización de pedidos y pagos.
- **A diario:** limpia registros viejos (posiciones del mensajero, novedades del catálogo, visitas).

## Modelo de datos

Un producto se reparte en varias tablas. El **precio** vive en la variante, y el **costo** en la oferta del proveedor, que nunca se muestra en la tienda.

| Tabla | Qué guarda | Se relaciona con |
| --- | --- | --- |
| `organizations` | Empresa dueña de los datos, con su paleta, estilo y configuración social | Todas las tablas de negocio |
| `categories` · `brands` | Árbol de categorías (con margen e IVA que heredan sus productos) y marcas | Productos |
| `products` | Código `PROD-000123`, nombre, descripciones, ficha técnica, estado, destacado, margen, IVA, video | Categoría, marca, variantes, fotos |
| `product_variants` | SKU, opciones, código de barras, **precio** (IVA incluido), **precio antes**, stock propio y reservado | Producto, ofertas, líneas de pedido |
| `supplier_offers` | Proveedor, referencia, **costo** sin IVA, IVA del costo, unidad/paquete/caja, disponibilidad, garantía | Variante, proveedor |
| `product_images` | Ruta de la foto, texto alternativo, orden | Producto (y opcionalmente una variante) |
| `suppliers` · `catalog_sources` | Proveedores y sus catálogos sincronizados | Ofertas |
| `orders` · `order_items` | Pedido: cliente, dirección, zona, envío, totales y método de pago. Líneas: precio congelado al momento de pedir | Variantes, pagos, entregas, vendedor |
| `payments` | Pagos con comprobante y aprobación | Pedido |
| `deliveries` · `shipments` | Entrega con mensajero (foto, firma, cobro) o envío | Pedido |
| `shipping_zones` | Zonas, valor del envío y si permiten contra entrega | Pedidos |
| `customers` · `users` | Clientes, y usuarios del panel o de los portales | Pedidos, roles |
| `store_sections` · `store_theme_versions` | Secciones del inicio e historial de estilos | Organización |
| `product_reactions` | «Me gusta» y guardados (por cuenta o por dispositivo anónimo) | Producto |
| Historiales | Cambios de estado, de precio y de costo; movimientos de inventario | Pedido, variante, oferta |

**Reglas que se cumplen en toda la base de datos:**

- **Multi-organización:** toda tabla de negocio lleva `organization_id` (ADR-001).
- **Dinero:** en pesos enteros (`bigint`), nunca con decimales de punto flotante; porcentajes en `numeric(7,4)` (ADR-005).
- **Inventario:** lo que reporta el proveedor, la reserva y el stock propio son cosas distintas (ADR-004).
- **Variantes:** todo producto tiene al menos una variante, y la oferta del proveedor se asocia a la variante (ADR-003).
- **Estados:** cada uno tiene máquina de estados explícita e historial.
- **Archivos:** fotos y videos quedan en disco; la base solo guarda su ruta.

## Seguridad, roles y permisos

Los permisos se validan siempre en el servidor (policies y spatie/permission), no solo ocultando botones.

Hay dos tipos de usuario (ADR-011):

- **Personal:** entra al panel `/admin`.
- **Usuarios de portal:** entran por `/ingresar` y nunca ven el panel.

| Rol | Tipo | Alcance principal |
| --- | --- | --- |
| Administrador | Panel | Todo |
| Operaciones | Panel | Pedidos, entregas, catálogo operativo |
| Compras | Panel | Proveedores, ofertas y costos |
| Inventario | Panel | Stock y movimientos |
| Ventas | Panel | Pedidos y clientes |
| Atención al cliente | Panel | Ver catálogo y pedidos, crear pedidos |
| Logística | Panel | Despachos y mensajeros |
| Finanzas | Panel | Pagos, aprobaciones y comisiones |
| Marketing | Panel | Estilos de la tienda, secciones del inicio, botones sociales |
| Cliente | Portal | Su cuenta, sus pedidos y su apariencia |
| Vendedor | Portal | Su enlace de referido, sus ventas y comisiones |
| Mensajero | Portal | Sus entregas, el cobro y la prueba de entrega |
| Proveedor | Portal | Confirmar la disponibilidad de los pedidos |

**Protecciones activas:**

- **Acceso:** verificación en dos pasos obligatoria para el panel.
- **Costos:** los costos de proveedor solo los ve quien tiene ese permiso; no aparecen en la tienda ni en exportaciones.
- **Abuso:** límites de frecuencia en ingreso, registro, pedidos y reacciones, y un campo trampa contra bots en el pedido.
- **Datos:** los enlaces de seguimiento usan un token imposible de adivinar, y la cookie anónima del dispositivo no identifica a la persona.
- **Privacidad:** política de datos con versión y consentimiento registrado (Ley 1581 de 2012).

## Calidad y decisiones

Un cambio está terminado solo cuando cumple todo esto:

1. Tiene migración, modelo, factory y policy, cuando aplica.
2. Las pruebas Pest pasan. Hoy son 251, sobre una base de pruebas propia (`icomez_test`).
3. Está formateado con Pint.
4. Larastan no marca errores nuevos (hoy: 0).
5. La documentación y las decisiones en `docs/decisiones` están actualizadas.

**Prácticas de trabajo:**

- Antes de cada cambio grande se guarda una copia del código y de la base en `c:\proyect\respaldos`.
- Nada se da por funcionando sin haberlo ejecutado, con pruebas y capturas reales de la tienda.

**Decisiones de arquitectura (ADR):**

| ADR | Tema |
| --- | --- |
| 001 | Organización en todas las tablas |
| 002 | Stack |
| 003 | Oferta de proveedor por variante |
| 004 | Inventario: disponibilidad, reserva y stock propio |
| 005 | Precios e IVA en enteros |
| 006 · 010 | Fuentes y sincronización de catálogos |
| 007 · 013 | Flujo de compra y pedido vivo |
| 008 · 014 | Envíos, pedidos y entregas con mensajero |
| 009 · 015 | Identidad visual y diseño configurable |
| 011 | Acceso por portales |
| 012 | Precio sugerido |
| 016 | Novedades del catálogo y cambios masivos |
| 017 | Estadísticas, vendedores y comisiones |
| 018 | Automatización de catálogo, pedidos y pagos |
| 019 | Estilos visuales de la tienda (7 estilos) |
| 020 | «Descubre», botones sociales y videos |

## Despliegue y próximos pasos

Tienda, panel y portales son una sola aplicación: se despliegan juntos, en un mismo servidor Laravel. No hay un «front» separado.

| Opción | Costo | Cambios en el código | Cuándo usarla |
| --- | --- | --- | --- |
| Cloudflare Tunnel desde el PC local | Gratis | Ninguno | Pruebas con personas de confianza |
| Oracle Cloud «Always Free» + Cloudflare R2 | Gratis (pide verificar con tarjeta) | Casi ninguno | Tienda 24/7 sin pagar servidor; la instalación es manual |
| Laravel Cloud (recomendada) | Plan desde ~5 USD/mes + consumo | Ninguno | Salir a vender sin administrar servidores |
| Servidor propio + Laravel Forge | Según el proveedor | Ninguno | Ahorrar a mediano plazo, con alguien que lo mantenga |
| Vercel | Plan Pro de pago para uso comercial | Muchos: archivos, colas, tareas y subidas | No recomendada |

**Antes de salir a producción:**

- [ ] Subir el código a un repositorio en GitHub (aún no hay commits).
- [ ] Dominio con HTTPS.
- [ ] Fotos y videos en almacenamiento externo (Cloudflare R2).
- [ ] Correo transaccional.
- [ ] Variables de producción, con las claves fuera del código.
- [ ] Copias automáticas de la base.
- [ ] Aviso de privacidad actualizado si los datos quedan fuera de Colombia.

**Pendientes de producto:**

- [ ] Carga masiva para **crear** productos con la misma plantilla de la descarga (hoy solo actualiza nombre, categoría, precio y destacado).
- [ ] Comprimir los videos al subirlos (requiere aprobar FFmpeg).
- [ ] Fase 2: vitrinas de vendedores y proveedores, y comentarios moderados.
- [ ] Fase 3: servicios de IA con FastAPI.

Los precios de estos servicios cambian seguido; revísalos al contratar: [Laravel Cloud](https://cloud.laravel.com/docs/pricing) · [Vercel Hobby](https://vercel.com/docs/plans/hobby).
