<?php

use App\Domain\Storefront\Actions\UpdateBrandLogo;
use App\Domain\Storefront\StorefrontRuleException;
use App\Filament\Resources\StoreSections\Pages\ManageStoreSections;
use App\Models\Organization;
use App\Models\User;
use App\Support\CurrentOrganization;
use App\Support\MediaStorage;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/**
 * D-69: la empresa sube su propio ícono (p. ej. el logo con gorro de Navidad) y cambia en
 * todos lados: tienda, portales, panel y pestaña. Un clic vuelve al original.
 */
beforeEach(function () {
    Storage::fake(MediaStorage::DISK);
    $this->organization = storefrontOrganization();
    (new RolesAndPermissionsSeeder)->run();
});

function brandUser(string $role): User
{
    $user = User::factory()->create(['organization_id' => app(CurrentOrganization::class)->getOrFail()->id]);
    $user->assignRole($role);

    return $user;
}

it('sin logo propio se ve el original en la tienda', function () {
    $this->get('/')->assertOk()->assertDontSee('data-brand-logo', false)->assertSee('favicon.svg', false);
});

it('marketing sube el logo desde Estilo de la tienda y cambia en la tienda, portales y pestaña', function () {
    $this->actingAs(brandUser('marketing'));
    Filament::setCurrentPanel('admin');

    Livewire::test(ManageStoreSections::class)
        ->callAction('brandLogo', data: ['logo_path' => UploadedFile::fake()->image('icomez-navidad.png', 512, 512)])
        ->assertHasNoActionErrors()
        ->assertNotified('Logo actualizado');

    $path = Organization::query()->find($this->organization->id)->logo_path;
    expect($path)->toStartWith('brand/');
    Storage::disk(MediaStorage::DISK)->assertExists($path);
    $url = Storage::disk(MediaStorage::DISK)->url($path);

    auth()->logout();
    app(CurrentOrganization::class)->forget();
    $this->get('/')->assertOk()->assertSee('data-brand-logo', false)->assertSee($url, false)->assertDontSee('favicon.svg', false);
    $this->get(route('store.login'))->assertOk()->assertSee($url, false);
});

it('volver al original borra el archivo y quien no personaliza la tienda no puede cambiarlo', function () {
    $admin = brandUser('admin');
    Storage::disk(MediaStorage::DISK)->put('brand/viejo.png', 'x');
    app(UpdateBrandLogo::class)->handle($this->organization, 'brand/viejo.png', $admin);

    app(UpdateBrandLogo::class)->handle($this->organization->fresh(), null, $admin);

    expect($this->organization->fresh()->logo_path)->toBeNull();
    Storage::disk(MediaStorage::DISK)->assertMissing('brand/viejo.png');

    expect(fn () => app(UpdateBrandLogo::class)->handle($this->organization, 'brand/otro.png', brandUser('sales')))
        ->toThrow(StorefrontRuleException::class);
});
