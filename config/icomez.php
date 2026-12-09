<?php

return [
    /*
    | Organización que atiende la tienda pública (slug). En fases 1-4 es IComez (ADR-001).
    */
    'storefront_organization' => env('ICOMEZ_STOREFRONT_ORGANIZATION', 'icomez'),

    /*
    | Versión vigente de la política de tratamiento de datos (Ley 1581 de 2012).
    | Se guarda con cada autorización del cliente.
    */
    'privacy_policy_version' => env('ICOMEZ_PRIVACY_POLICY_VERSION', '2026-11-29'),

    /*
    | Entregas locales con mensajero (ADR-014). El recorrido (posiciones) se borra a los
    | días indicados; el mensajero envía su posición cada `ping_seconds` mientras está en ruta.
    */
    'delivery_positions_days' => (int) env('ICOMEZ_DELIVERY_POSITIONS_DAYS', 15),
    'delivery_ping_seconds' => 20,

    /*
    | Integraciones de existencia por API de proveedores (ADR-018). Clases que implementan
    | App\Domain\Orders\StockCheckers\SupplierStockChecker. Vacío = se pregunta por enlace.
    */
    'stock_checkers' => [],

    /*
    | Lectura de catálogos vercatalogo.com autorizados por el proveedor (ADR-010).
    | client_version es la versión que envía su página; si cambian la plataforma, se ajusta aquí.
    */
    // Lectura de catálogos públicos de Treinta autorizados por el proveedor: pausa entre páginas.
    'treinta' => [
        'pause_ms' => (int) env('TREINTA_PAUSE_MS', 250),
        // Páginas que se leen a la vez (moderado para no cargar el sitio del proveedor).
        'concurrency' => (int) env('TREINTA_CONCURRENCY', 4),
        // Cada cuántas horas se leen todas las fichas aunque la lista no muestre cambios.
        'full_read_hours' => (int) env('TREINTA_FULL_READ_HOURS', 24),
    ],

    'vercatalogo' => [
        'api' => env('VERCATALOGO_API', 'https://api-latam.vercatalogo.com/'),
        'client_version' => env('VERCATALOGO_CLIENT_VERSION', '22.17.0'),
    ],
];
