# ADR-002 — Stack tecnológico y convenciones

- Estado: Aprobada (2026-11-26) — resuelve D-03, D-12, D-14.
- Decisión:
  - Laravel 13 / PHP 8.5, PostgreSQL 18, Redis 8 (caché y colas), Horizon en producción (Linux).
  - Panel administrativo: Filament 5 (Livewire + Tailwind).
  - Tienda pública: Blade + Livewire + Tailwind 4 + Alpine, en el mismo monolito.
  - IA: Python + FastAPI cuando llegue la primera funcionalidad que lo requiera (Fase 3).
  - Paquetes: spatie/laravel-permission (RBAC), spatie/laravel-activitylog (auditoría), openspout (XLSX/CSV), predis (Redis en Windows).
  - Calidad: Pest 4, Larastan, Pint.
- Convenciones: clases, tablas, columnas, métodos y variables en inglés. Comentarios, textos de interfaz, mensajes al usuario y documentación en español.
- Desarrollo local en Windows: herramientas portables en `c:\proyect\tools`; colas con `queue:work` (Horizon requiere pcntl).

## Redis opcional (2026-12-05)

- **Por qué:** el usuario pidió un despliegue fácil y económico. La cola y la caché pasan a PostgreSQL (`QUEUE_CONNECTION=database`, `CACHE_STORE=database`); las sesiones ya estaban en la base. Así el servidor tiene un servicio menos y usa menos memoria.
- **Redis no se elimina:** sigue instalado (predis, `config/database.php`, Horizon). Para ventas en volumen se reactiva así:
  - cambiar `QUEUE_CONNECTION` y `CACHE_STORE` a `redis`;
  - llenar las variables `REDIS_*`;
  - correr Horizon en lugar de `queue:work`.
- **Qué usa la cola y la caché:** la descarga de fotos de los catálogos (trabajo en cola), los límites contra abuso (ingreso, registro, pedidos, reacciones) y los candados de las tareas programadas. Ningún dato de negocio vive en Redis.
- **Lo que se pierde con PostgreSQL:** el panel de Horizon; en su lugar se usa `php artisan queue:work`.
- **Copia previa:** `c:\proyect\respaldos\IComez-2026-12-05-antes-de-redis-opcional`.
- **«Estado del sistema» en el panel** (Configuración, permiso `system.view`, solo el administrador):
  - Es solo lectura (`App\Support\SystemStatus`) y muestra el motor de la cola, de la caché y de las sesiones, si Redis responde, los trabajos pendientes y fallidos, y la última sincronización de catálogos.
  - Avisa si hay trabajos esperando más de 10 minutos, señal de que la cola no está corriendo.
  - El usuario eligió esta tarjeta en lugar de un interruptor de Redis en el panel: el cambio a Redis sigue siendo configuración del servidor (`.env`), para no dejar la tienda caída con un clic.
