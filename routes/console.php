<?php

use App\Models\CatalogChange;
use App\Models\DeliveryPosition;
use App\Models\StoreVisit;
use Illuminate\Support\Facades\Schedule;

/*
| Tareas programadas. En local: `php artisan schedule:work` (lo abre iniciar-icomez.ps1).
| En producción: cron cada minuto con `php artisan schedule:run`.
*/

// Catálogos en línea de proveedores autorizados: cada fuente respeta su propio intervalo.
// Recorridos de mensajeros: se borran a los días configurados (ADR-014, minimización de datos).
// Novedades del catálogo (180 días) y visitas anónimas de la tienda (2 años), ADR-016/017.
Schedule::command('model:prune', ['--model' => [DeliveryPosition::class, CatalogChange::class, StoreVisit::class]])->daily();

Schedule::command('icomez:sync-catalogs')->everyFifteenMinutes()->withoutOverlapping(30)->runInBackground();

// Piloto automático del catálogo: publica lo nuevo de categorías con «Publicar solo» (ADR-018).
Schedule::command('icomez:automation')->everyFiveMinutes()->withoutOverlapping(10)->runInBackground();
// Fotos livianas (D-54): las que aún no tienen miniatura y foto grande se procesan por tandas.
Schedule::command('icomez:optimizar-fotos')->everyThirtyMinutes()->withoutOverlapping(30);
