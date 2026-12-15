# ADR-019 — Temas visuales de la tienda (fase 1: estilos globales)

- Estado: Aprobada (2026-12-01).
- El usuario pidió varios estilos de tienda que cambien **solo la parte gráfica**, sin tocar la funcionalidad, gestionados desde «Inicio de la tienda».
- Eligió la **fase 1**: 5 estilos globales.
- Los vendedores **no** cambian estilos por ahora; conservan solo la paleta, como hoy. Los escaparates por vendedor, «tipo Shopify» y también con proveedores, quedan para una fase 2.
- Antes de empezar se hizo una copia completa en `c:\proyect\respaldos\IComez-2026-12-01-antes-de-temas`, con el código y `base-de-datos.dump`.

## Decisión

### 1. Tema y paleta son independientes
El **tema** define la forma. La **paleta** (ADR-015) define los colores. Cualquier tema se combina con cualquier paleta, en claro y en oscuro. Los temas solo usan las variables de la paleta (`--color-ink-*`, `--color-volt-*`, `--color-brand-*`…) y nunca colores propios.

| # | Tema | Concepto | Qué cambia |
|---|---|---|---|
| 01 | **IComez Original** | El diseño de siempre, intacto. | Nada. No agrega atributo ni reglas. |
| 02 | **Future Market** | Tecnológico. | Fondo con brillos, cuadrícula en la portada y título en degradado. Bordes de tarjeta en degradado con brillo al pasar. Precio en degradado, íconos de categoría y ficha de compra «de vidrio». |
| 03 | **Premium Store** | Editorial y minimalista. | Portada centrada con títulos en letra serif y mucho aire. 3 columnas de tarjetas sin bordes; los botones aparecen al pasar en PC. Categorías en mayúsculas finas y ficha con la compra fija al bajar. |
| 04 | **Mega Market** | Gran volumen. | Buscador grande con borde de acento y barra con «Todas las categorías» (menú con íconos). Accesos a Recién llegados, Mejores precios y Destacados. Cuadrícula densa de 5 columnas y filtros fijos en el catálogo. |
| 05 | **Neo Commerce** | Comercial y dinámico. | Franja animada de beneficios y portada XL en degradado con título en mayúsculas. Secciones de productos en **carrusel** (se pasan con el dedo). Categorías como bloques de color con ícono y microinteracciones. |

### 2. Cómo está hecho (sin duplicar la tienda)
- `App\Enums\StoreTheme`: el catálogo de temas (nombre, número, descripción, uso recomendado y versión).
- `resources/css/themes.css`, cargado después de `app.css` y sin capa: reglas por `[data-theme="…"]`.
- **Ganchos `st-*`**: clases sin estilo propio agregadas a las plantillas (encabezado, portada, secciones, tarjeta, catálogo, ficha y pedido vivo). Con el tema Original no hacen nada.
- `<x-store.theme-extras>`: único bloque de marcado propio de algunos temas (barra de Mega Market y franja de Neo). Solo enlaza a páginas que ya existen.
- `App\Support\CategoryIcon`: elige un ícono decorativo según el nombre de la categoría.
- **Nada de esto cambia** consultas, productos, precios, carrito, pedidos, pagos ni entregas. Para agregar un tema nuevo basta un caso en el enum y su bloque en `themes.css`.

### 3. Publicación, historial y restauración (`App\Domain\Storefront\StoreThemes`)
- **Datos:**
  - `organizations.store_theme` guarda el tema publicado.
  - `store_theme_versions` guarda el historial: tema, versión del diseño, estado (borrador, publicado, anterior o descartado), quién lo creó, quién lo publicó y cuándo, nota y de qué versión se restauró.
- **Flujo:**
  1. Elegir un tema como **borrador**: la tienda no cambia.
  2. Ver la **vista previa** y compararla con el tema publicado.
  3. **Publicar**, con confirmación.
- Publicar es una **transacción**: la versión anterior pasa a «Anterior» y la organización cambia de tema.
- Se puede **volver a cualquier versión anterior** (queda como versión nueva) o **restaurar el original**. Nunca se borran versiones.

### 4. Vista previa
- `/vista-previa/tema/{tema}?pagina=inicio|catalogo|producto` guarda el tema **solo en la sesión** de quien la abre. Requiere `themes.preview`.
- Los clientes y los visitantes siempre ven el tema publicado.
- En el panel la vista previa se abre en un marco. Tiene botones Inicio, Catálogo y Producto, y vista PC o Celular. Dentro se puede navegar y abrir «Tu pedido».
- La tienda muestra el aviso «Vista previa: … · Salir». Al cerrar el marco, la vista previa termina.

### 5. Permisos (validados en el dominio, no solo ocultando botones)
- Permisos: `themes.view`, `themes.select`, `themes.customize`, `themes.preview`, `themes.publish`, `themes.restore`, `themes.manage_global`, `themes.manage_permissions` y `themes.manage_storefront`. Este último queda reservado para la fase 2.
- **Administrador:** todos.
- **Marketing:** ver, elegir borrador, ajustar y vista previa. **No publica ni restaura.**
- **Vendedor y cliente:** ninguno.

### 6. Panel
- **Catálogo → Inicio de la tienda.** Arriba está «Estilo de la tienda»:
  - Tarjetas de los 5 temas, cada una con miniatura, descripción, estado (Publicado, Borrador o Inactivo), fecha y usuario del último cambio.
  - Botones: Vista previa, Elegir como borrador, Publicar y Restaurar original.
  - Aviso del borrador, con «Comparar con el publicado».
  - Historial con «Volver a esta versión».
  - Paleta actual, con enlace a «Apariencia de la tienda».
- Debajo siguen las secciones del inicio, como antes.

## Consecuencias
- Cada tema adapta el diseño al celular (carruseles, menú y tarjetas), y respeta «reducir movimiento».
- **Pendiente para la fase 2:** ajustes finos por tema (columnas, encabezado, logo, radios y animaciones, guardados en `store_theme_versions.settings`) y escaparates por vendedor aislados (`themes.manage_storefront`).

## Versión 2 (2026-12-02): diseños propios y tema Black Friday
- **Por qué:** el usuario vio los estilos muy parecidos, porque solo cambiaban colores y espacios sobre las mismas piezas. Pidió algo más futurista y llamativo, que cambie la forma de las tarjetas y cómo se publican los productos, y un tema de Black Friday.
- **Cambio de enfoque:** cada tema nuevo tiene su **propia tarjeta de producto** (`resources/views/store/themes/cards/{tema}.blade.php`) y su **propia portada** (`.../heroes/{tema}.blade.php`).
  - `x-store.product-card` y la sección portada eligen la versión del tema activo. Con Original pintan exactamente lo de siempre.
  - Los botones de compra son una pieza compartida (`cards/_actions`), idéntica a la original: «Lo quiero» y «+» llaman al mismo `cart-add`.
- `App\Support\ActiveStoreTheme` calcula el tema una sola vez por petición.
- **Diseños:**
  - **Future Market:** siempre oscuro. Portada 3D con piso de cuadrícula animado, orbe de luz y productos flotando en vidrio. Tarjetas tipo consola con borde de neón que gira, esquinas HUD y barrido de escaneo. «Bento», con el primer producto de cada sección en grande.
  - **Premium Store:** portada partida con una sola foto protagonista y serif grande. Fotos verticales con la segunda foto al pasar el cursor y botones de texto.
  - **Mega Market:** banner con accesos (Recién llegados, Mejores precios, Compra segura). Tarjeta con cinta «% OFF», «Antes», «Ahorras $», «Envío a tu zona» y botón «Comprar ya». En el celular, lista horizontal.
  - **Neo Commerce:** portada con collage de fotos en movimiento, título gigante y franja animada. Tarjetas con la foto a sangre y el nombre, el precio y la compra encima. Carruseles.
- **06 · Black Friday (nuevo):** siempre oscuro.
  - Franja amarilla animada y portada «BLACK FRIDAY» gigante.
  - Ofertas destacadas con sticker de % y tarjetas negras con precio amarillo, «Antes» tachado, «Ahorras $» y «¡LO QUIERO!».
  - Usa amarillo `#ffe500` y rojo `#ff2e4c` de campaña, solo en ofertas y botones.
  - **Rediseño v2 «Neón» (2026-12-02, pedido del usuario con referencias de campañas gamer):** violeta profundo (`#07040d`, `#7b2cff`), verde lima neón (`#a6ff1f`) y blanco, para transmitir tecnología e innovación. Reemplaza el amarillo y el rojo.
    - Tipografía: **Unbounded** para «BLACK», títulos, precios y botones (con relieve 3D en el título) y **Silkscreen** pixelada para «FRIDAY», porcentajes, contador y franja. Se alojan en el propio sitio (Bunny Fonts vía Vite) **sin precarga**: el navegador solo las descarga cuando el estilo Black Friday está activo.
    - Portada: tubo de neón, piso de cuadrícula en movimiento, panel de vidrio «Hasta -X % OFF», botón lima con ícono, y vitrina con la **oferta estrella** en grande más tres ofertas.
    - Tarjetas de vidrio violeta; las que tienen descuento real llevan marco neón, etiqueta pixelada «-X % OFF», precio lima y barrido de luz al pasar el cursor.
    - Diseño propio de IComez: se tomó la paleta y el tono de las referencias, no sus imágenes, personajes ni composición.
    - Copia previa: `c:\proyectespaldos\IComez-2026-12-02-antes-de-blackfriday-v2`.
- **Honestidad comercial (Estatuto del Consumidor, publicidad engañosa):**
  - «Hasta -X %», los stickers y «Ahorras» salen solo del «precio antes» real de cada variante (`App\Support\StoreDeals`).
  - La **cuenta regresiva solo aparece si una sección «Promociones» del inicio tiene fecha de fin**, y cuenta hasta esa fecha.
  - Nunca hay contadores que se reinician ni existencias inventadas.
  - Un producto sin «precio antes» dice «Disponible», no «oferta».
- **Referencias de diseño consultadas:**
  - Buenas prácticas de páginas de Black Friday: oferta clara, ruta directa a la compra, urgencia «limitada» y real, prioridad al celular.
  - Tendencias futuristas: vidrio, neón y cuadrícula bento.

## Tema 07 · Vitrina Social (2026-12-02)
- **Por qué:** el usuario aclaró que el catálogo tipo red social debe ser **un estilo nuevo** que se suma a los anteriores, no solo la página «Descubre».
- **Diseño:** nombre y diseño propios (sin copiar marcas). Tiene **modo claro y oscuro**: sigue el modo que elige el cliente. Al principio era solo oscuro; el usuario pidió también el claro.
  - **Categorías en «cápsulas»** (una sola fila, en todas las páginas del estilo): cuadrados redondeados con un tono propio por categoría; la activa se rellena con su color y lleva una rayita debajo. La primera es «Descubre», oscura, con luz que recorre el borde y un ecualizador animado. Reemplaza la fila de texto y los antiguos círculos con aro de degradado (el usuario pidió quitar la fila duplicada y que no se pareciera a otra red social).
  - **Portada** con un celular de muestra.
  - **Tarjetas verticales** con foto a sangre sobre fondo difuminado, «@marca», precio y «Lo quiero» con degradado.
  - **Barra lateral** con me gusta (y total), guardar y compartir.
  - **Al tocar la foto** se abre el feed «Descubre» empezando por ese producto (ADR-020).
  - **Celular:** el catálogo va en una columna con una tarjeta por pantalla, y las secciones del inicio son carruseles.
- **Archivos:** `cards/social.blade.php`, `heroes/social.blade.php` y el bloque «07» en `themes.css`.
- **Botones:** en este estilo salen siempre que estén encendidos. En los demás son **opcionales** (ADR-020).
- **Fotos «tipo video» (2026-12-02):** si el producto tiene varias fotos (hasta 6), pasan solas sin tocar nada.
  - Fundido entre fotos y acercamiento lento (Ken Burns), con barras de progreso tipo historia; 3,2 s por foto (`SocialSettings::SLIDE_MS`).
  - Solo se mueven mientras la tarjeta está en pantalla, y las fotos extra se descargan la primera vez.
  - Si el equipo pide reducir animaciones, se quedan quietas.
  - En «Descubre» pasa lo mismo: las fotos avanzan solas, y tocar o deslizar pausa 6 s.

## Franja publicitaria y «Vende con nosotros» (2026-12-12)

Común a todos los estilos (layout de la tienda):
- **Franja superior** con color de marca: a la izquierda el domicilio gratis y a la derecha «Vende con nosotros en IComez».
- **Botón destacado** «Vende con nosotros» en el menú de escritorio y **tarjeta** en el pie de página. No se muestran a quien ya es vendedor.
- **Domicilio gratis:** el texto sale de `App\Support\StorePromo` según las zonas de envío activas (tarifa 0 → «Domicilio GRATIS según tu zona: Cali, Palmira…» con todas las zonas, sin cortar; si no, «gratis desde $X (según tu zona)»). Si cambias una zona en el panel, el mensaje cambia solo. La ficha del producto lo destaca en verde y el pedido avisa «Agrega $X más y el domicilio es GRATIS».
- **Lema y cobertura** (descripción para Google y WhatsApp, pie de página): «Tecnología, hogar, juguetes, deporte y mucho más, en un solo lugar. Entregamos en Cali, Candelaria, Palmira y alrededores en 1 a 3 días hábiles.»
- **Texto de portada sugerido:** `StorePromo::HERO_SUBTITLE`. Una migración lo aplica solo a las portadas que conservaban el texto original; las personalizadas no se tocan.

## Tema 08 · Navidad Premium (2026-12-14, D-48)
- **Siempre oscuro**, con cuatro combinaciones que llevan oro: borgoña (por defecto), rojo navideño, verde pino y noche dorada. Se guardan en `organizations.christmas_palette` y se eligen con «Colores» en la tarjeta del estilo (permiso `themes.customize`). Mientras el estilo está activo, la combinación reemplaza los colores de la paleta (`[data-xmas]`).
- **Nieve real**: un lienzo fijo (`x-store.christmas-snow`), detrás del encabezado y sin recibir toques. Lleva copos suaves en tres profundidades, algunos cristales blancos y dorados que giran y destellos de oro. El viento cambia solo y sigue un poco al cursor. Ajusta la cantidad al tamaño de la pantalla y se pausa cuando la pestaña no se ve. Con «reducir movimiento» la nieve queda quieta. El cliente la apaga o la enciende con «Nieve» en la cinta dorada (se recuerda en el dispositivo) y sigue cayendo sin reiniciarse al cambiar de página.
- **Portada**: copos grandes de oro con brillo que giran y flotan, esferas colgantes que se mecen, lluvia de luces, estela mágica y «Feliz Navidad» manuscrito en oro con purpurina. Incluye una cuenta regresiva real a Navidad (hora de Colombia, desde 60 días antes; del 25 de diciembre al 6 de enero cambia por «¡Y un próspero Año Nuevo!») e ideas de regalo con productos reales. En celular lleva menos adornos y el texto queda centrado.
- **Fuentes**: Great Vibes y Cormorant Garamond, alojadas en el propio sitio y sin precarga.
