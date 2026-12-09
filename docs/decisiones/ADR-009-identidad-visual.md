# ADR-009 — Identidad visual de la tienda

- Estado: Aprobada (2026-11-27). El usuario pidió «premium, tecnológica, de rápido manejo e inteligente».
- Paleta (tokens en `resources/css/app.css`):
  - `ink`: azul noche casi negro (#060914 → #f5f7fb), para fondos premium y texto.
  - `volt`: índigo eléctrico (#6a5ff5), para la acción principal.
  - `pulse`: cian (#3dd6ee), como acento de velocidad e inteligencia.
  - Gradiente de marca: volt → violeta (#8b5cf6) → pulse.
- Tipografía: Inter para lectura y Sora para títulos, alojadas en el propio sitio con el plugin de fuentes de Vite (sin depender de CDN en producción).
- Logo: cuadro redondeado con el gradiente, una «i» inclinada (velocidad) y una flecha de avance («te lleva al siguiente paso»). El wordmark es «I» + «Comez» con gradiente. Archivos: `resources/views/components/store/logo.blade.php` y `public/favicon.svg`.
- Principios de interfaz:
  - Compra en pocos pasos: agregar → carrito lateral → checkout en una página.
  - Lenguaje honesto sobre disponibilidad: «confirmamos antes de cobrar», nunca «en stock» si depende del proveedor.
  - Productos sin foto con una composición de marca, nunca un hueco gris.
- El panel usa índigo como color primario para mantener coherencia con la tienda.
- Es una propuesta: si IComez contrata un diseñador o define un logo propio, se reemplazan los tokens y el componente del logo sin tocar el resto.

## Tema claro y oscuro (2026-11-28)
- **Elección del cliente:** botón sol/luna en el encabezado de la tienda. La preferencia se guarda en el navegador (`icomez-theme`); si el cliente no ha elegido, se usa la de su sistema. Se aplica antes de pintar la página, sin parpadeo.
- **Implementación:** la clase `.dark` en `<html>` reemplaza las variables de color (`ink`, `volt`, `surface` y los tintes de estado). Las vistas no llevan clases `dark:`.
- **Zonas oscuras a propósito:** hero, pie de página, paneles destacados y fotos sin imagen llevan `.keep-dark` y conservan su paleta en los dos temas.
- **Superficies:** las tarjetas y los campos usan `bg-surface`, no `bg-white`, para poder cambiar en el tema oscuro.
