# ADR-023 — Lista continua y 100 registros por página

- Estado: Aprobada (2026-12-14).
- El usuario pidió 100 registros por página por defecto.
- También pidió que, al terminar la página, aparezca algo como «continuar con la lista» para no tener que pulsar «Página siguiente». Debe aplicarse a todos los paginadores, con los menos clics posibles.

## Decisión

### 1. Tablas del panel (Filament)
- `Table::configureUsing` en `AppServiceProvider`:
  - opciones de 25, 50, 100, 200, 300, 500, 800 y 1000 registros;
  - **100 por defecto**.
  - Se quitó la opción 10. Quien la tenía guardada en la sesión pasa solo a 100.
- `filament/table-continue` (render hook `BODY_END`) pone debajo de cada paginador con más registros el aviso **«Continuar con los siguientes ↓»**, con el conteo «Se muestran de 1 a 100 de N».
  - Cuando el aviso entra en pantalla (500 px antes del final) o se toca, sube «por página» a la siguiente opción: 100 → 200 → 300 → 500 → 800 → 1000.
  - Las filas nuevas se suman debajo sin perder la posición.
  - En 1000 pasa a la página siguiente y sube al inicio de la tabla.
- Usa las opciones permitidas de Filament; no se toca el servidor de cada tabla. Aplica a todas las tablas, incluidas las futuras.
- La paginación clásica sigue visible.

### 2. Listas de la tienda y del proveedor (Livewire)
- El trait `App\Livewire\Concerns\LoadsMoreOnScroll` y el componente `<x-load-more>` se usan en:
  - el catálogo de la tienda (tandas de 24);
  - el mini módulo de guías (tandas de 20);
  - la hoja de precios del proveedor (tandas de 30).
- Al acercarse al final se carga sola la siguiente tanda (`x-intersect`). El botón «Continuar con los siguientes…» queda como respaldo, junto con «Viendo X de N».
- Tope de 40 tandas.
- Cambiar filtros, búsqueda, orden o pestaña vuelve a la primera tanda.

## Consecuencias
- Menos clics. El tope evita cargar miles de filas de golpe.
- Si «por página» quedó alto (por ejemplo 300), se recuerda en la sesión de esa tabla. Se puede bajar en el selector.
