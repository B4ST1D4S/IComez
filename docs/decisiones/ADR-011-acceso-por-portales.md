# ADR-011 — Ingreso único y acceso por portales

- Estado: Aprobada (2026-11-28). Pedido de IComez: «un botón de registro o ingreso que clasifique al usuario: administrador, vendedor, proveedor, cliente».

## Decisión
- Un botón **«Ingresar»** en la tienda lleva a `/ingresar`. Según el rol, cada persona va a su lugar:

  | Rol | Cómo obtiene acceso | Destino |
  |---|---|---|
  | Cliente | Se registra solo en `/registro` (opcional: puede comprar sin cuenta) | `/mi-cuenta` |
  | Vendedor | Envía solicitud en `/quiero-vender` y un administrador la aprueba, o el administrador lo crea | `/portal-vendedor` (completo en Fase 2) |
  | Proveedor | El administrador le crea usuario y contraseña, ligado al proveedor | `/portal-proveedor` (completo en fase posterior) |
  | Personal | Solo lo crea un administrador | Panel `/admin` con verificación en dos pasos |

- **Nadie elige su rol.** El registro público solo crea clientes. Los roles de portal (`customer`, `seller`, `supplier`) no tienen permisos del panel y `canAccessPanel` los rechaza siempre.
- **El personal no inicia sesión por la tienda.** Si pone sus datos en `/ingresar`, se le envía al login del panel, que exige la verificación en dos pasos.
- **Privacidad:** «Mi cuenta» muestra solo los pedidos hechos con la sesión iniciada (`orders.user_id`). Así nadie ve pedidos ajenos registrándose con un celular que no es suyo. Los pedidos sin cuenta siguen en su enlace de seguimiento.
- **Promociones:** autorización separada y opcional (`customers.marketing_consent_at`), aparte de la autorización obligatoria de tratamiento de datos (Ley 1581).
- **Contraseñas:**
  - Las que crea el administrador se generan (14 caracteres) y se muestran una sola vez.
  - Los clientes las crean con mínimo 8 caracteres, letras y números.
  - La recuperación es por enlace al correo, con el mismo mensaje exista o no la cuenta.
- **Protección:**
  - Ingreso: 5 intentos por correo e IP por minuto.
  - Registro y solicitudes: límite por IP y campo trampa contra bots.
- **Panel:**
  - *Configuración › Usuarios*: crear, cambiar rol o estado, generar nueva contraseña.
  - *Ventas › Solicitudes de vendedores*: aprobar o rechazar.
  - Todo exige `users.manage`. Solo un superadministrador crea o modifica a otro superadministrador, y nadie puede quitarse el acceso a sí mismo.

## Pendiente
- El correo de recuperación necesita un servicio de correo real en producción (hoy `MAIL_MAILER=log`).
- Los portales de vendedor y proveedor son por ahora una página de bienvenida con datos básicos; sus funciones llegan en sus fases.

## Entrega de usuario y contraseña desde «Usuarios» (2026-12-12)

Al **crear un usuario** o generarle una **nueva contraseña**, el formulario trae «Enviar usuario y contraseña por: WhatsApp / Correo» (ambos marcados por defecto).
- **Correo:** se envía solo (`AccountCredentialsMail`, cifrado en la cola).
- **WhatsApp:** el aviso trae el botón «Enviar por WhatsApp» con el mensaje listo al celular del usuario.
- **Enlace de ingreso:** el panel para el personal y la tienda («Ingresar») para proveedores, vendedores y clientes.
- La contraseña se sigue mostrando una sola vez en el aviso.

El envío automático por WhatsApp queda para más adelante (`App\Domain\Access\AccountCredentials`).
