<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property int $supplier_id
 * @property string $name
 * @property ?string $dispatch_role Acceso al mini módulo de guías (D-41): manager | payments | courier
 * @property ?string $dispatch_token Enlace personal; se crea al darle acceso y se borra al quitarlo
 */
#[Fillable(['name', 'position', 'phone', 'whatsapp', 'email', 'is_primary', 'dispatch_role'])]
class SupplierContact extends Model
{
    protected static function booted(): void
    {
        static::saving(function (self $contact): void {
            if (blank($contact->dispatch_role)) {
                $contact->dispatch_role = null;
                $contact->dispatch_token = null;
            } elseif (blank($contact->dispatch_token)) {
                $contact->dispatch_token = Str::random(64);
            }
        });
    }

    /** Enlace personal al mini módulo de guías, o null si no tiene acceso. */
    public function dispatchLink(): ?string
    {
        return $this->dispatch_token !== null ? route('supplier.dispatches', $this->dispatch_token) : null;
    }

    /**
     * Valores por defecto en memoria (iguales a los de la base de datos).
     *
     * @var array<string, mixed>
     */
    protected $attributes = ['is_primary' => false];

    protected function casts(): array
    {
        return ['is_primary' => 'boolean'];
    }

    /** @return BelongsTo<Supplier, $this> */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }
}
