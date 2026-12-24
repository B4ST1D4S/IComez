<?php

namespace App\Providers\Filament;

use App\Filament\Pages\Dashboard;
use App\Http\Middleware\ApplyPanelColors;
use App\Models\User;
use App\Support\Brand;
use App\Support\StoreAppearance;
use Filament\Actions\Action;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login()
            ->profile(isSimple: false)
            // Campana de avisos: por ejemplo, cuando un proveedor guarda sus costos.
            ->databaseNotifications()
            ->databaseNotificationsPolling('30s')
            // Autenticación en dos pasos obligatoria para todo el personal (sección 6 y 25.1).
            ->multiFactorAuthentication([
                AppAuthentication::make()->recoverable()->brandName('IComez'),
            ], isRequired: true)
            ->brandName('IComez')
            ->brandLogo(fn () => view('filament.brand'))
            ->brandLogoHeight('2rem')
            // Misma paleta que el usuario ve en la tienda (ADR-015), con su versión clara y oscura.
            ->colors(fn (): array => app(StoreAppearance::class)->paletteFor(self::viewer())->panelColors())
            ->colors([
                'success' => Color::Emerald,
                'warning' => Color::Amber,
                'danger' => Color::Rose,
                'info' => Color::Sky,
            ])
            ->font('Inter')
            ->renderHook(PanelsRenderHook::HEAD_END, fn () => view('filament.appearance-head', [
                'palette' => app(StoreAppearance::class)->paletteFor(self::viewer()),
            ]))
            // Paleta de colores en el menú de usuario: la misma elección del botón de apariencia de la tienda.
            ->renderHook(PanelsRenderHook::USER_MENU_PROFILE_AFTER, fn () => view('filament.user-menu-palette'))
            // Aviso en todas las páginas si la cola de trabajos está detenida (fotos, sincronizaciones).
            ->renderHook(PanelsRenderHook::CONTENT_START, fn () => view('filament.queue-warning'))
            // Barra lateral contraída que se despliega al pasar el cursor (solo escritorio).
            ->renderHook(PanelsRenderHook::BODY_END, fn () => view('filament.sidebar-peek'))
            ->renderHook(PanelsRenderHook::BODY_END, fn () => view('filament.table-continue'))
            // Formularios: columnas laterales que acompañan al bajar (D-50).
            ->renderHook(PanelsRenderHook::HEAD_END, fn () => view('filament.form-layout'))
            ->maxContentWidth(Width::Full)
            ->sidebarCollapsibleOnDesktop()
            ->spa()
            ->unsavedChangesAlerts()
            ->databaseTransactions()
            // El ícono de la pestaña sigue el logo de la empresa (D-69).
            ->favicon(fn (): string => app(Brand::class)->faviconUrl())
            // Acceso directo a la tienda tal como la ve el cliente.
            ->navigationItems([
                NavigationItem::make('Ver tienda')
                    ->url(fn (): string => route('store.home'), shouldOpenInNewTab: true)
                    ->icon(Heroicon::OutlinedBuildingStorefront)
                    ->sort(-10),
            ])
            ->userMenuItems([
                Action::make('store')->label('Ver tienda')->icon(Heroicon::OutlinedBuildingStorefront)
                    ->url(fn (): string => route('store.home'), shouldOpenInNewTab: true),
                // Si además es vendedor o mensajero, su portal queda a un clic (D-63).
                Action::make('sellerPortal')->label('Mi portal de vendedor')->icon(Heroicon::OutlinedMegaphone)
                    ->url(fn (): string => route('store.seller-portal'))
                    ->visible(fn (): bool => auth()->user() instanceof User && auth()->user()->hasPortal('seller')),
                Action::make('courierPortal')->label('Mi portal de mensajero')->icon(Heroicon::OutlinedTruck)
                    ->url(fn (): string => route('store.courier-portal'))
                    ->visible(fn (): bool => auth()->user() instanceof User && auth()->user()->hasPortal('courier')),
            ])
            ->navigationGroups([
                NavigationGroup::make('Ventas'),
                NavigationGroup::make('Catálogo'),
                NavigationGroup::make('Abastecimiento'),
                NavigationGroup::make('Configuración')->collapsed(),
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            // Colores con la paleta del usuario: se aplican ya con la sesión abierta (también en peticiones Livewire).
            ->middleware([ApplyPanelColors::class], isPersistent: true)
            ->authMiddleware([
                Authenticate::class,
            ]);
    }

    private static function viewer(): ?User
    {
        $user = auth()->user();

        return $user instanceof User ? $user : null;
    }
}
