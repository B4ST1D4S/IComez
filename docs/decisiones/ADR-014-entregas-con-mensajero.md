# ADR-014 — Entregas locales con mensajero: avance del recorrido y prueba de entrega

- Estado: Aprobada (2026-11-29). El usuario pidió:
  - Mensajeros empleados e independientes, cada uno con su usuario y permisos limitados.
  - Foto y firma al entregar.
  - En lugar de un mapa, una ilustración con el porcentaje de avance de la ruta.
- Contexto: el cliente quiere saber «cuánto falta» sin llamar. Los envíos por transportadora siguen otro proceso (guía y enlace de la agencia), pendiente en la Fase 1.

## Decisión
1. **Rol de portal «Mensajero»** (`courier`):
   - Entra por la tienda a `/portal-mensajero` y nunca al panel.
   - Solo ve sus entregas asignadas: dirección, contacto, productos y el valor a cobrar contra entrega. Nunca ve precios de compra ni costos.
   - Lo crea un administrador en Usuarios. Nadie elige su propio rol.
2. **Asignación:** en el pedido confirmado, el botón «Asignar mensajero» (permiso `orders.logistics`, acción `AssignCourier`). Queda en el historial.
3. **Salida** (`StartDelivery`):
   - El mensajero elige cuánto tarda (15 min a 2 h).
   - Si marca la autorización, que viene **desmarcada**, el sistema guarda el punto exacto de salida y su posición cada 20 s mientras la pantalla está abierta. La pantalla se mantiene encendida con Wake Lock.
   - El pedido pasa solo a «En reparto», pasando por los estados intermedios.
4. **Avance del recorrido** (`RouteProgress`):
   - Si el cliente compartió su ubicación (opcional, desde su página de seguimiento): avance por distancia en línea recta desde el punto de salida, sin servicios de mapas ni costo.
   - Si no: avance por el tiempo que estimó el mensajero.
   - Nunca retrocede, se queda en 95 % hasta entregar y cuenta como 100 % al entregar.
5. **Lo que ve el cliente:**
   - Barra con el «% del proceso».
   - Ilustración de la ruta con el mensajero moviéndose, el «% del recorrido», la hora de salida, la llegada aproximada y la última señal.
   - La página se actualiza cada 20 s mientras el mensajero va en camino.
   - Nunca ve las coordenadas del mensajero.
6. **Novedad** (`ReportDeliveryIssue`): el pedido pasa a «Incidencia» con la nota. El mensajero puede retomar la ruta.
7. **Prueba de entrega** (`CompleteDelivery`):
   - Nombre de quien recibe, foto con la cámara y firma con el dedo (PNG), todo en almacenamiento privado.
   - El panel las muestra en la sección «Entrega a domicilio», junto con el punto de salida, la última posición y la ubicación del cliente (enlaces a Google Maps solo para el personal).
8. **Datos personales (Ley 1581):**
   - La ubicación del mensajero se registra solo con su autorización y durante la entrega.
   - El recorrido (`delivery_positions`) se borra a los 15 días (`model:prune` diario, `ICOMEZ_DELIVERY_POSITIONS_DAYS`).
   - La política de datos se actualizó (versión 2026-11-29).

## Límites conocidos
- **Es una página web:** si el mensajero cierra la pantalla o el teléfono suspende el navegador, sobre todo en iPhone, la posición se congela y el avance sigue por tiempo. El rastreo continuo en segundo plano requiere una app instalada (fase posterior).
- **Requiere HTTPS:** el GPS del navegador solo funciona en HTTPS (o en `localhost`).
- **Cobros contra entrega:** el mensajero ve cuánto cobrar, pero el pago lo registra el personal con «Registrar pago».
