<?php

use App\Models\Category;
use App\Models\Organization;
use App\Models\Supplier;
use App\Models\User;
use App\Support\CurrentOrganization;
use Spatie\Permission\Models\Role;

it('genera códigos visibles consecutivos por organización', function () {
    actingAsRole('admin');

    $first = Supplier::factory()->create();
    $second = Supplier::factory()->create();

    expect($first->code)->toBe('PROV-00001')
        ->and($second->code)->toBe('PROV-00002');

    // Otra organización empieza su propia numeración.
    app(CurrentOrganization::class)->set(Organization::factory()->create());
    expect(Supplier::factory()->create()->code)->toBe('PROV-00001');
});

it('aísla los datos entre organizaciones', function () {
    actingAsRole('admin');
    Supplier::factory()->count(2)->create();

    $other = Organization::factory()->create();
    app(CurrentOrganization::class)->set($other);
    Supplier::factory()->create();

    expect(Supplier::query()->count())->toBe(1)
        ->and(Supplier::query()->first()->organization_id)->toBe($other->id);
});

it('no permite crear registros de negocio sin organización activa', function () {
    app(CurrentOrganization::class)->set(null);

    Supplier::factory()->create();
})->throws(RuntimeException::class);

it('el seeder base crea la organización, los roles y las categorías iniciales sin datos ficticios', function () {
    $this->seed();

    $organization = Organization::query()->where('slug', 'icomez')->sole();
    app(CurrentOrganization::class)->set($organization);

    expect($organization->is_vat_responsible)->toBeNull()
        ->and(Category::query()->count())->toBe(13)
        ->and(User::query()->count())->toBe(0)
        ->and(Role::query()->pluck('name')->all())->toContain('super_admin', 'admin', 'purchasing');

    // Idempotente.
    $this->seed();
    expect(Category::query()->count())->toBe(13);
});
