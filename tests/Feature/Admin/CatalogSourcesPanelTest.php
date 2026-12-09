<?php

use App\Filament\Resources\CatalogSources\Pages\EditCatalogSource;
use App\Filament\Resources\CatalogSources\RelationManagers\CategoryMappingsRelationManager;
use App\Models\CatalogSource;
use App\Models\CatalogSourceCategory;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Livewire\Livewire;

it('compras abre la sincronización de catálogos y ventas no', function () {
    $user = actingAsRole('purchasing');
    $user->saveAppAuthenticationSecret(app(AppAuthentication::class)->generateSecret());
    $user->save();
    $source = CatalogSource::factory()->create();

    $this->get('/admin/catalogos-proveedores')->assertOk()->assertSee($source->supplier->name);
    $this->get("/admin/catalogos-proveedores/{$source->id}/edit")->assertOk();

    $sales = actingAsRole('sales');
    $sales->saveAppAuthenticationSecret(app(AppAuthentication::class)->generateSecret());
    $sales->save();
    $this->actingAs($sales)->get('/admin/catalogos-proveedores')->assertForbidden();
});

it('elige desde el panel qué categorías del proveedor se importan', function () {
    actingAsRole('purchasing');
    $source = CatalogSource::factory()->create();
    $mapping = new CatalogSourceCategory(['external_name' => 'JUGUETERIA', 'products_seen' => 29]);
    $mapping->catalog_source_id = $source->id;
    $mapping->save();

    Livewire::test(CategoryMappingsRelationManager::class, ['ownerRecord' => $source, 'pageClass' => EditCatalogSource::class])
        ->assertSee('JUGUETERIA')
        ->callTableBulkAction('enable', [$mapping]);

    expect($mapping->fresh()->import_enabled)->toBeTrue();
});
