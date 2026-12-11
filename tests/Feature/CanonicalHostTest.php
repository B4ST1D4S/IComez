<?php

use App\Providers\AppServiceProvider;
use Illuminate\Support\Facades\URL;

beforeEach(function () {
    config(['app.url' => 'https://icomez.co']);
    app()->detectEnvironment(fn () => 'production');
});

afterEach(function () {
    app()->detectEnvironment(fn () => 'testing');
});

it('en producción, la dirección de Railway redirige a la oficial conservando la ruta', function () {
    $this->get('https://icomez-production.up.railway.app/admin/solicitudes-vendedores?x=1')
        ->assertStatus(301)
        ->assertRedirect('https://icomez.co/admin/solicitudes-vendedores?x=1');
});

it('no redirige la dirección oficial, la ruta de salud ni los envíos de formularios', function () {
    $this->get('https://icomez.co/up')->assertOk();
    $this->get('https://icomez-production.up.railway.app/up')->assertOk();

    expect($this->post('https://icomez-production.up.railway.app/ingresar')->getStatusCode())->not->toBe(301);
});

it('fuera de producción no redirige', function () {
    app()->detectEnvironment(fn () => 'local');

    $this->get('http://127.0.0.1:8000/up')->assertOk();
});

it('los enlaces generados usan la dirección oficial aunque se entre por otra', function () {
    URL::useOrigin('https://icomez-production.up.railway.app');
    (new AppServiceProvider(app()))->boot();

    expect(route('store.login'))->toBe('https://icomez.co/ingresar');
});
