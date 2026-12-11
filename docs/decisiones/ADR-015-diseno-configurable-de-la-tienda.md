# ADR-015 — Diseño configurable de la tienda: paletas e inicio por secciones

- Estado: Aprobada (2026-11-29). El usuario aprobó la paleta «A» (estilo Bazar Nova) como base del tema claro. También pidió elegir entre varias paletas desde el panel, que el cliente registrado pueda escoger la suya y armar el inicio con promociones, novedades y tendencia.

## Decisión
1. **Paletas** (`StorePalette`, variables CSS con `[data-palette]` en `app.css`). Cada una tiene versión clara y versión oscura:

   | Paleta | Claro | Oscuro |
   |---|---|---|
   | **Nova cálida** (por defecto) | Marfil `#FAF8F4`, tinta `#161B26`, terracota `#B4501B` y botón albaricoque `#FFD5AA` con texto oscuro. | Grafito cálido con terracota claro. |
   | **IComez clásica** | La paleta original. | Noche índigo. |
   | **Champaña** | Perla, negro y dorado antiguo; botón negro con letras doradas; esquinas más rectas y sombras mínimas. | Negro y oro. |
   | **Mixta elegante** | Rótulos terracota y botón tinta. | Grafito con botón marfil. |
   | **Salvia** | Verde natural. | Bosque nocturno. |

   - **Base común** de Nova, Mixta y Salvia en claro: bordes de 1 px casi invisibles, esquinas de 24 px, botones píldora, sombras largas y difusas, difuminados de color en el fondo y pie de página gris claro.
   - **Seleccionado:** cada paleta define su color (píldora de categoría activa).
   - **Contraste:** todas las combinaciones de texto cumplen WCAG AA.
   - **Reemplazo:** «Marfil índigo» se cambió por «Champaña» (2026-11-29) porque repetía los colores de la clásica. Quien la tenía pasa a la clásica.
2. **Panel → Configuración → Apariencia de la tienda** (permiso nuevo `storefront.manage`, para Marketing y Administrador):
   - Paleta de la tienda.
   - Paletas que puede elegir el cliente registrado. Si no se marca ninguna, nadie elige.
3. **Botón de apariencia (luna) en la tienda:**
   - Todos eligen entre Claro, Oscuro o Automático; queda guardado en el dispositivo.
   - El usuario con sesión iniciada también elige la paleta entre las permitidas, y ambas preferencias quedan en su cuenta (`users.store_palette`, `users.theme_mode`).
   - El personal con `storefront.manage` ve todas las paletas como vista previa; solo esa persona ve el cambio.
   - Prioridad del modo: lo último elegido en el dispositivo, luego lo guardado en la cuenta, luego el sistema.
4. **Panel → Catálogo → Inicio de la tienda** (`StoreSection`):
   - El inicio se arma con secciones que se ordenan arrastrando, se activan y se programan con fecha de inicio y fin (para promociones).
   - **Tipos:** portada, banner de promoción (con imagen), franja de beneficios, categorías, promociones (productos con «precio antes»), recién llegados, lo más pedido en 30 días, destacados, productos de una categoría y productos elegidos a mano.
   - Las secciones de productos se llenan solas con el catálogo publicado, no repiten productos y se ocultan si quedan vacías.
   - **Sin secciones:** se usa un inicio sugerido, que se puede cargar para editarlo.

## Notas
- Una paleta con colores personalizados (selector de color libre) quedó fuera para no arriesgar contrastes ilegibles. Si se necesita, se agrega con validación de contraste.
- **Tendencia** cuenta las unidades de pedidos no cancelados de los últimos 30 días. Con pocas ventas se completa con destacados y novedades.

## Paleta en el panel (2026-12-02)
- El menú de usuario del panel tiene «Paleta de colores» (`App\Livewire\Panel\PalettePicker`): es la misma elección del botón de apariencia de la tienda y se guarda en la cuenta.
- **Corrección:** Filament calculaba los colores al arrancar el panel, antes de abrir la sesión, así que el panel siempre salía con la paleta de la tienda. El middleware `ApplyPanelColors` (persistente, también en peticiones Livewire) vuelve a registrar los colores ya con la sesión abierta.

## Un solo módulo: «Diseño de la tienda» (2026-12-02)
- A pedido del usuario se unieron «Inicio de la tienda» y «Apariencia de la tienda»: estilo, paleta de colores, botones sociales y secciones del inicio quedan en una sola página (`ManageStoreSections`, misma dirección `/admin/inicio-tienda`).
- La paleta se edita con el botón «Paleta: …» junto al estilo (acción `paletteSettings`, permiso `storefront.manage`); guarda con `StoreAppearance::saveOrganizationPalettes`.
- `/admin/apariencia-tienda` ya no sale en el menú y redirige al módulo unificado. Copia previa: `c:\proyect\respaldos\IComez-2026-12-02-antes-de-unir-apariencia`.

## Categoría de temporada en «Todo» (2026-12-11)

- `organizations.season_category_id` guarda la categoría de temporada (p. ej. Juguetes en diciembre). Se cambia en Diseño de la tienda → «Temporada» o con `php artisan icomez:destacar-categoria jugueteria` (`--quitar` la quita). Ambos usan `SetSeasonCategory`.
- En «Todo» (`/tienda`, sin búsqueda ni filtros, orden «Destacados») los productos salen mezclados al azar entre categorías. La mezcla cambia cada día y es estable entre páginas: `hashtext(id || fecha)`.
- Los productos de la categoría de temporada y de sus subcategorías tienen peso 0,35 y los destacados 0,7, así que tienden a salir antes, pero intercalados con los de las demás categorías.
- La categoría de temporada también queda primera en la fila de categorías. La página de inicio (portada, banners) no se toca.
- La primera versión del comando ponía una sección de la categoría encima de la portada. La versión actual la quita si sigue de primera.
- En el inicio, la temporada solo cambia **qué productos** salen, nunca las secciones ni su orden:
  - **Portada:** el recuadro de productos (Black Friday incluido) pone primero las ofertas de temporada y, si no hay, los productos de temporada; después, las demás ofertas.
  - **«Lo más pedido»:** primero lo más pedido de la temporada, completado con sus destacados y novedades.
  - **«Destacados»:** primero los destacados de la temporada.
