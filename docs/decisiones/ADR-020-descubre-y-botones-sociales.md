# ADR-020 — «Descubre» (catálogo tipo feed) y botones sociales

- Estado: Aprobada (2026-12-02).
- El usuario pidió un catálogo estilo red social: deslizar productos en vertical, dar «me gusta», guardar para una próxima compra, compartir y comentar. Las opciones debían poder activarse por configuración en todas las plantillas.
- **Los comentarios quedan para una segunda fase** (ver al final).
- Antes de empezar se hizo una copia en `c:\proyect\respaldos\IComez-2026-12-02-antes-de-descubre`, con el código y `base-de-datos.dump`.

## Decisión

### 1. Diseño propio (sin copiar marcas)
- El formato (feed vertical, corazón, guardar) lo usan muchas plataformas y no está protegido.
- Para que sea original:
  - Nombre propio: **«Descubre»**.
  - Íconos SVG propios: corazón, marcador y flecha de reenvío.
  - Barra lateral de vidrio y fondo difuminado con la misma foto.
  - Ningún nombre, logo, color característico ni sonido de otra red social.

### 2. «Descubre» (`/descubre`, `App\Livewire\Store\DiscoverFeed`)
- Pantalla completa con un producto por pantalla; se desliza hacia arriba (scroll-snap nativo, sin librerías).
- Las fotos del producto se pasan de lado, con puntos indicadores.
- **Doble toque = «me gusta»**, con animación del corazón.
- Abajo: nombre, precio, «antes», disponibilidad, **«Lo quiero»** y **«Sumar»** (el mismo pedido vivo de ADR-013).
- Barra lateral: Me gusta (con total), Guardar, Compartir y Ficha.
- Carga 6 productos y trae más al acercarse al final, hasta 120. Solo productos publicados con foto; primero los destacados y luego los más nuevos.
- `?producto={slug}` empieza por ese producto (enlace compartido).
- En el PC se ve como una columna centrada. Teclas ↑ y ↓ para moverse. Aviso «Desliza para ver más» la primera vez.
- Se entra desde «Descubre» en el menú del PC, junto al buscador en el celular, o desde «Guardados».

### 3. Me gusta y Guardar (`product_reactions`, `App\Domain\Engagement\ProductReactions`)
- **Funcionan sin cuenta.**
  - El dueño es `u:{id}` si el cliente inició sesión.
  - Sin sesión es `d:{token}`: cookie `icomez_dispositivo` aleatoria de 40 caracteres, 2 años, httpOnly. No identifica a la persona.
- **Al iniciar sesión**, lo del dispositivo pasa a la cuenta (escucha del evento `Login`, sin duplicados).
- **Datos que se muestran:** el total de «me gusta» por producto es público; quién los dio, nunca.
- **«Guardados»** (`/guardados`):
  - Lista de lo guardado para la próxima compra, con contador en el encabezado.
  - Invita a ingresar para tenerlo en todos los dispositivos.
- **Rutas:**
  - `POST /reacciones/{producto}` activa o quita (60 por minuto).
  - `GET /reacciones/estado?ids=…` trae el estado de todos los productos visibles en **una sola consulta** (máximo 80).
  - Solo se aceptan productos publicados y botones encendidos.
- **En la página:** un almacén Alpine (`$store.social`) cambia el botón al instante y lo confirma con el servidor. Si falla, lo revierte y avisa.

### 4. Compartir
- Usa el menú nativo del celular (Web Share); en el PC copia el enlace o abre WhatsApp.
- **Si quien comparte es un vendedor con sesión, el enlace lleva su código** (`SellerReferrals::productLink`), así la venta le suma comisión (ADR-017).

### 5. Configuración por plantilla (panel → Inicio de la tienda → «Botones sociales y Descubre»)
- `organizations.social_settings` guarda:
  - `feed`: mostrar «Descubre».
  - `buttons`: like, save y share.
  - `themes`: estilos donde salen en las tarjetas y en la ficha.
- **Por defecto (aclaración del usuario: «opcional en los otros estilos»):**
  - «Descubre» y los botones vienen encendidos, pero en las tarjetas y la ficha **solo salen en el estilo 07 «Vitrina Social»**.
  - En los demás estilos (Original, Future, Premium, Mega, Neo y Black Friday) se activan marcándolos en el panel.
  - Los accesos «Descubre» y «Guardados» del encabezado siguen la misma regla. Así ningún estilo cambia si no se pide, y el Original queda intacto.
- En «Descubre» y en «Vitrina Social» salen siempre los botones encendidos.
- Requiere `themes.customize`: Administrador y Marketing. Vendedor y cliente no.
- **Dónde aparecen:**
  - En las **6 tarjetas** (Original y los 5 temas), arriba sobre la foto. Su posición se ajusta por tema para no tapar descuentos ni cintas.
  - En el PC aparecen al pasar el cursor; los que ya marcaste se quedan visibles. En el celular siempre se ven.
  - En la **ficha del producto**, en una fila con texto.

### 6. Privacidad
- La política de datos explica la cookie anónima del dispositivo y que solo se publica el total de «me gusta».

### 7. Tiempo por foto y videos cortos (2026-12-02)
- **Segundos por foto**: se eligen en el panel (Inicio de la tienda → «Botones sociales y Descubre»): 1,5 · 2,2 · 3 · 4 · 5 · 6 u 8 s; por defecto 2,2 s.
  - Se guarda en `social_settings.slide_seconds`. `SocialSettings::slideMs()` alimenta a la vez el cambio de foto (Alpine) y la variable CSS `--sc-slide` (barras y acercamiento), así nunca se desfasan.
- **Video corto por producto** (`products.video_path`, opcional): se sube en la ficha del producto del panel (MP4, WebM o MOV, máximo 25 MB). Copia antes del cambio: `c:\proyectespaldos\IComez-2026-12-02-antes-de-videos`.
  - **Vitrina Social**: la tarjeta muestra el video (en silencio, en bucle) en lugar de las fotos, con etiqueta «Video».
  - **«Descubre»**: el video va primero y su barra avanza con el video real; al terminar siguen las fotos.
  - **Ficha**: primer elemento de la galería, con controles y miniatura «Ver video».
  - Cuida los datos: solo se descarga y reproduce mientras está en pantalla; con «reducir animaciones» no arranca solo. La portada es la foto principal.
  - **Pendiente**: comprimir el video al subirlo (requiere FFmpeg, dependencia nueva por aprobar). Por ahora conviene subir videos ya livianos (vertical, 5–30 s).

## Fase 2 (pendiente, documentada): comentarios
- **No se implementó** por decisión del usuario. Exige:
  - Cuenta obligatoria para comentar.
  - **Moderación**: aprobar antes de publicar, ocultar y reportar.
  - Panel para responder como tienda.
  - Filtros contra spam y lenguaje ofensivo, y límite de frecuencia.
  - Avisos al equipo.
  - Cumplir la **Ley 1581 de 2012**: aviso de privacidad, derecho a borrar el comentario y no publicar datos de contacto.
- **Recomendación** para empezar: **«Preguntas sobre el producto»** moderadas y respondidas por la tienda, y luego comentarios libres o reseñas solo de compradores verificados.
- El botón «Comentar» se agregará como cuarto botón en `SocialSettings::BUTTONS`, y la barra de «Descubre» ya tiene espacio para él.
- **Otras ideas para fase 2:** aviso cuando un guardado baje de precio y orden de «Descubre» por popularidad (me gusta y ventas).
