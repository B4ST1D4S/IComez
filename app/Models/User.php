<?php

namespace App\Models;

use App\Enums\DocumentType;
use App\Support\Permissions;
use Database\Factories\UserFactory;
use Filament\Auth\MultiFactor\App\Concerns\InteractsWithAppAuthentication;
use Filament\Auth\MultiFactor\App\Concerns\InteractsWithAppAuthenticationRecovery;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthentication;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthenticationRecovery;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\Permission\Traits\HasRoles;

/**
 * Usuario. Hay dos tipos (ADR-011):
 * - Personal de IComez (roles internos): entra al panel /admin con verificación en dos pasos.
 * - Usuarios de portal (cliente, vendedor, proveedor): entran por /ingresar y nunca al panel.
 * El rol nunca lo elige la persona: los clientes se registran como cliente; vendedores y
 * proveedores los crea o aprueba un administrador.
 *
 * @property int $id
 * @property ?int $organization_id
 * @property ?int $customer_id
 * @property ?int $supplier_id
 * @property string $name
 * @property string $email
 * @property ?string $phone
 * @property bool $is_active
 * @property ?Carbon $last_login_at
 * @property ?string $store_palette Paleta elegida en la tienda (ADR-015)
 * @property ?string $theme_mode light | dark | system
 * @property ?string $referral_code Código del enlace del vendedor (ADR-017)
 * @property ?string $commission_rate % de comisión propio del vendedor
 * @property ?DocumentType $document_type Tipo de documento (vendedores)
 * @property ?string $document_number
 * @property ?string $phone_secondary Celular adicional (vendedores)
 * @property ?string $address
 * @property ?Carbon $profile_completed_at Cuándo el vendedor completó sus datos
 * @property-read ?Organization $organization
 * @property-read ?Customer $customer
 * @property-read ?Supplier $supplier
 */
#[Fillable(['organization_id', 'name', 'email', 'phone', 'password', 'is_active'])]
#[Hidden(['password', 'remember_token', 'app_authentication_secret', 'app_authentication_recovery_codes'])]
class User extends Authenticatable implements FilamentUser, HasAppAuthentication, HasAppAuthenticationRecovery
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, InteractsWithAppAuthentication, InteractsWithAppAuthenticationRecovery, LogsActivity, Notifiable;

    /**
     * Valores por defecto en memoria (iguales a los de la base de datos).
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_active' => true,
        'app_authentication_secret' => null,
        'app_authentication_recovery_codes' => null,
        'store_palette' => null,
        'theme_mode' => null,
        'referral_code' => null,
        'commission_rate' => null,
        'document_type' => null,
        'document_number' => null,
        'phone_secondary' => null,
        'address' => null,
        'profile_completed_at' => null,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'document_type' => DocumentType::class,
            'profile_completed_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'commission_rate' => 'decimal:4',
        ];
    }

    /** @return HasMany<Order, $this> Pedidos atribuidos al vendedor (ADR-017). */
    public function sellerOrders(): HasMany
    {
        return $this->hasMany(Order::class, 'seller_id');
    }

    /** @return HasMany<SellerCommission, $this> */
    public function commissions(): HasMany
    {
        return $this->hasMany(SellerCommission::class, 'seller_id');
    }

    /** @return HasMany<StoreVisit, $this> Visitas que llegaron por el enlace del vendedor. */
    public function storeVisits(): HasMany
    {
        return $this->hasMany(StoreVisit::class, 'seller_id');
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<Supplier, $this> */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /** Nombre del rol principal (cada usuario tiene uno en v1). */
    public function primaryRole(): ?string
    {
        $name = $this->roles->first()?->getAttribute('name');

        return is_string($name) ? $name : null;
    }

    /** Personal de IComez: tiene al menos un rol interno (no de portal). */
    public function isStaff(): bool
    {
        return $this->roles->pluck('name')->contains(fn (string $role) => Permissions::isStaffRole($role));
    }

    /**
     * Ver el costo del proveedor junto al precio en la tienda: solo Administrador o
     * Super administrador activos, con permiso de costos y de la misma organización del producto.
     */
    public function canSeeCostsInStore(Product $product): bool
    {
        if (! $this->is_active || ! $this->hasAnyRole(['admin', Permissions::SUPER_ADMIN])) {
            return false;
        }

        return $this->can('offers.view_costs')
            && ($this->hasRole(Permissions::SUPER_ADMIN) || $this->organization_id === $product->organization_id);
    }

    /**
     * Nombres de todos sus roles (una persona puede tener varios, D-63).
     *
     * @return list<string>
     */
    public function roleNames(): array
    {
        return $this->roles->pluck('name')->map(fn ($name) => (string) $name)->values()->all();
    }

    /**
     * Portales a los que puede entrar, en orden: customer, seller, supplier, courier (D-63).
     * El personal también los tiene si además es vendedor o mensajero.
     *
     * @return list<string>
     */
    public function portals(): array
    {
        $names = $this->roleNames();

        return array_values(array_filter(array_keys(Permissions::PORTAL_ROLES), fn (string $role) => in_array($role, $names, true)));
    }

    /** Puede entrar a este portal (aunque además tenga otros roles). */
    public function hasPortal(string $portal): bool
    {
        return in_array($portal, $this->portals(), true);
    }

    /** Portal principal: customer | seller | supplier | courier | null (personal). */
    public function portal(): ?string
    {
        if ($this->isStaff()) {
            return null;
        }

        foreach (array_keys(Permissions::PORTAL_ROLES) as $role) {
            if ($this->hasRole($role)) {
                return $role;
            }
        }

        return null;
    }

    /** Solo el personal activo de una organización entra al panel; los usuarios de portal nunca. */
    public function canAccessPanel(Panel $panel): bool
    {
        return $this->is_active
            && $this->organization_id !== null
            && $this->isStaff();
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['name', 'email', 'phone', 'is_active', 'organization_id', 'supplier_id', 'customer_id'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }
}
