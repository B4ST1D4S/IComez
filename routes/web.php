<?php

use App\Http\Controllers\Store\AccountController;
use App\Http\Controllers\Store\AppearanceController;
use App\Http\Controllers\Store\AuthController;
use App\Http\Controllers\Store\HomeController;
use App\Http\Controllers\Store\ProductController;
use App\Http\Controllers\Store\ReactionController;
use App\Http\Controllers\Store\ReferralController;
use App\Http\Controllers\Store\SellerApplicationController;
use App\Http\Controllers\Store\SellerPortalController;
use App\Http\Controllers\Store\ThemePreviewController;
use App\Http\Controllers\Store\TrackingController;
use App\Http\Controllers\SupplierConfirmationController;
use App\Http\Controllers\SupplierDispatchPrintController;
use App\Http\Middleware\TrackStoreVisit;
use App\Livewire\Store\Catalog;
use App\Livewire\Store\Checkout;
use App\Livewire\Store\CourierDeliveries;
use App\Livewire\Store\DiscoverFeed;
use App\Livewire\Supplier\DispatchGuides;
use App\Livewire\Supplier\PriceSheet;
use Illuminate\Support\Facades\Route;

/*
| Tienda pública (Blade + Livewire, D-03). URLs en español para el cliente.
*/
Route::name('store.')->middleware(TrackStoreVisit::class)->group(function (): void {
    Route::get('/', HomeController::class)->name('home');
    Route::livewire('/tienda', Catalog::class)->name('catalog');
    Route::livewire('/categoria/{slug}', Catalog::class)->name('category');
    Route::get('/producto/{slug}', [ProductController::class, 'show'])->name('product');
    Route::livewire('/checkout', Checkout::class)->name('checkout');
    Route::get('/seguimiento/{token}', TrackingController::class)->middleware('throttle:30,1')->name('tracking');
    Route::view('/tratamiento-de-datos', 'store.privacy')->name('privacy');
    // Enlace del vendedor (ADR-017): /v/ de «vendedor». Guarda la atribución y lleva a la tienda o al producto.
    Route::get('/v/{code}', ReferralController::class)->middleware('throttle:60,1')->name('referral');
    // Enlaces /r/ ya compartidos antes del cambio a /v/: siguen funcionando igual.
    Route::get('/r/{code}', ReferralController::class)->middleware('throttle:60,1')->name('referral.legacy');
    // «Descubre» y botones sociales (ADR-020): funcionan con o sin cuenta.
    Route::livewire('/descubre', DiscoverFeed::class)->name('discover');
    Route::get('/guardados', [ReactionController::class, 'saved'])->name('saved');
    Route::get('/reacciones/estado', [ReactionController::class, 'states'])->middleware('throttle:120,1')->name('reactions.states');
    Route::post('/reacciones/{product}', [ReactionController::class, 'toggle'])->whereNumber('product')->middleware('throttle:60,1')->name('reactions.toggle');

    // Ingreso único y registro de clientes (ADR-011)
    Route::get('/ingresar', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/ingresar', [AuthController::class, 'login'])->middleware('throttle:20,1')->name('login.attempt');
    Route::get('/ingresar/verificacion', [AuthController::class, 'showMfa'])->name('login.mfa');
    Route::post('/ingresar/verificacion', [AuthController::class, 'verifyMfa'])->middleware('throttle:20,1')->name('login.mfa.verify');
    Route::post('/salir', [AuthController::class, 'logout'])->name('logout');
    Route::get('/registro', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/registro', [AuthController::class, 'register'])->middleware('throttle:10,1')->name('register.store');
    Route::get('/quiero-vender', [SellerApplicationController::class, 'create'])->name('seller-application');
    Route::post('/quiero-vender', [SellerApplicationController::class, 'store'])->middleware('throttle:10,1')->name('seller-application.store');

    Route::middleware(['auth', 'portal:customer'])->group(function (): void {
        Route::get('/mi-cuenta', [AccountController::class, 'show'])->name('account');
        Route::put('/mi-cuenta', [AccountController::class, 'update'])->name('account.update');
        Route::put('/mi-cuenta/contrasena', [AccountController::class, 'updatePassword'])->name('account.password');
    });
    Route::post('/apariencia', AppearanceController::class)->middleware(['auth', 'throttle:30,1'])->name('appearance');
    // Vista previa de temas (ADR-019): solo en la sesión de quien la abre.
    Route::get('/vista-previa/tema/{theme}', [ThemePreviewController::class, 'start'])->middleware(['auth', 'throttle:60,1'])->name('theme-preview');
    Route::get('/vista-previa/salir', [ThemePreviewController::class, 'stop'])->middleware('auth')->name('theme-preview.stop');
    Route::get('/portal-vendedor', [SellerPortalController::class, 'show'])->middleware(['auth', 'portal:seller'])->name('seller-portal');
    Route::get('/portal-vendedor/mis-datos', [SellerPortalController::class, 'profile'])->middleware(['auth', 'portal:seller'])->name('seller-portal.profile');
    Route::put('/portal-vendedor/mis-datos', [SellerPortalController::class, 'updateProfile'])->middleware(['auth', 'portal:seller', 'throttle:10,1'])->name('seller-portal.profile.update');
    Route::get('/portal-vendedor/pedidos/exportar', [SellerPortalController::class, 'export'])->middleware(['auth', 'portal:seller', 'throttle:10,1'])->name('seller-portal.export');
    Route::livewire('/portal-mensajero', CourierDeliveries::class)->middleware(['auth', 'portal:courier'])->name('courier-portal');
    Route::get('/portal-proveedor', [AccountController::class, 'supplierPortal'])->middleware(['auth', 'portal:supplier'])->name('supplier-portal');
    Route::livewire('/portal-proveedor/precios', PriceSheet::class)->middleware(['auth', 'portal:supplier'])->name('supplier-portal.prices');
    Route::livewire('/portal-proveedor/guias', DispatchGuides::class)->middleware(['auth', 'portal:supplier'])->name('supplier-portal.dispatches');
});

// Recuperación de contraseña (nombres estándar de Laravel para el correo de restablecimiento).
Route::get('/recuperar-contrasena', [AuthController::class, 'showForgot'])->name('password.request');
Route::post('/recuperar-contrasena', [AuthController::class, 'sendResetLink'])->middleware('throttle:10,1')->name('password.email');
Route::get('/restablecer-contrasena/{token}', [AuthController::class, 'showReset'])->name('password.reset');
Route::post('/restablecer-contrasena', [AuthController::class, 'resetPassword'])->middleware('throttle:10,1')->name('password.update');

// Confirmación de existencias del proveedor por enlace secreto (ADR-018), sin cuenta.
Route::get('/proveedor/confirmar/{token}', [SupplierConfirmationController::class, 'show'])->middleware('throttle:30,1')->name('supplier.confirmation');
Route::post('/proveedor/confirmar/{token}', [SupplierConfirmationController::class, 'respond'])->middleware('throttle:10,1')->name('supplier.confirmation.respond');

// Mini módulo de guías del proveedor que despacha él mismo (D-36), por enlace secreto y sin cuenta.
Route::livewire('/proveedor/guias/{token}', DispatchGuides::class)->middleware('throttle:60,1')->name('supplier.dispatches');
Route::get('/proveedor/guias/{token}/imprimir/{dispatch}', [SupplierDispatchPrintController::class, 'byToken'])->middleware('throttle:60,1')->whereNumber('dispatch')->name('supplier.dispatches.print');
// Guía imprimible para el panel y el portal del proveedor con usuario (D-40).
Route::get('/guias/{dispatch}/imprimir', [SupplierDispatchPrintController::class, 'byUser'])->middleware('auth')->whereNumber('dispatch')->name('dispatches.print');

// Hoja de precios del proveedor por enlace secreto (ADR-010), sin cuenta.
Route::livewire('/proveedor/precios/{token}', PriceSheet::class)->middleware('throttle:30,1')->name('supplier.prices');
