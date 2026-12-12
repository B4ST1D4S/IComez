<?php

namespace App\Providers;

use App\Domain\Engagement\ProductReactions;
use App\Http\Middleware\RedirectToCanonicalHost;
use App\Models\User;
use App\Support\CurrentOrganization;
use App\Support\Permissions;
use App\Support\ShopperKey;
use App\Support\StorePromo;
use App\Support\SystemStatus;
use Filament\Tables\Table;
use Illuminate\Auth\Events\Login;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Una instancia por petición/trabajo (seguro con Octane y colas).
        $this->app->scoped(CurrentOrganization::class);
        $this->app->scoped(StorePromo::class);
    }

    public function boot(): void
    {
        // Señal de vida del procesador de la cola, para que el panel distinga «detenida» de «trabajando».
        Queue::looping(fn () => SystemStatus::recordQueueHeartbeat());

        // El superadministrador tiene todos los permisos.
        Gate::before(fn ($user) => $user->hasRole(Permissions::SUPER_ADMIN) ? true : null);

        // En desarrollo, detectar errores comunes (atributos inexistentes, asignación masiva ignorada).
        // Las cargas perezosas (posibles N+1) se registran en el log en lugar de romper la página.
        Model::shouldBeStrict(! $this->app->isProduction());
        Model::handleLazyLoadingViolationUsing(function (Model $model, string $relation): void {
            logger()->warning('Carga perezosa detectada', ['model' => $model::class, 'relation' => $relation]);
        });

        // Al iniciar sesión, los «me gusta» y guardados hechos en el dispositivo pasan a la cuenta (ADR-020).
        Event::listen(Login::class, function (Login $event): void {
            $token = ShopperKey::existingDeviceToken();

            if ($token !== null && $event->user instanceof User) {
                app(ProductReactions::class)->mergeDeviceIntoUser($token, $event->user);
            }
        });

        // Tablas del panel: hasta 1000 registros por página para revisar catálogos grandes, y
        // filtros, búsqueda, orden, columnas y registros por página se recuerdan en la sesión
        // (no se pierden al recargar ni al volver a la lista).
        Table::configureUsing(fn (Table $table) => $table
            ->paginationPageOptions([10, 25, 50, 100, 200, 300, 500, 800, 1000])
            ->persistInSession());

        Password::defaults(fn () => $this->app->isProduction()
            ? Password::min(12)->mixedCase()->numbers()->uncompromised()
            : Password::min(8));

        if ($this->app->isProduction()) {
            URL::forceHttps();

            // Los enlaces (contraseñas, seguimiento, WhatsApp, correos) salen siempre con la dirección oficial,
            // aunque quien los genere haya entrado por otra (p. ej. la de Railway).
            if (RedirectToCanonicalHost::canonicalHost() !== null) {
                URL::forceRootUrl(rtrim((string) config('app.url'), '/'));
            }
        }
    }
}
