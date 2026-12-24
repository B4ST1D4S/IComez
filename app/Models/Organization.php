<?php

namespace App\Models;

use App\Enums\ChristmasPalette;
use App\Enums\CommissionBasis;
use App\Enums\PriceRounding;
use App\Enums\StorePalette;
use App\Enums\StoreTheme;
use App\Models\Concerns\Auditable;
use Database\Factories\OrganizationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Organización / comercio (ADR-001) con su configuración comercial (ADR-005).
 *
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property ?string $legal_name
 * @property ?string $tax_id
 * @property ?string $email
 * @property ?string $whatsapp_number
 * @property ?string $city
 * @property ?string $address
 * @property ?bool $is_vat_responsible
 * @property PriceRounding $price_rounding
 * @property string $payment_fee_percent
 * @property int $payment_fee_fixed
 * @property int $packaging_cost
 * @property string $other_cost_percent
 * @property ?int $availability_stale_days
 * @property StorePalette $store_palette
 * @property ChristmasPalette $christmas_palette Colores del estilo Navidad (D-48)
 * @property bool $show_promo_bar Franja superior de la tienda visible (D-51)
 * @property ?string $logo_path Ícono propio de la marca en el disco de fotos (D-69)
 * @property ?int $welcome_bonus_amount Bono de bienvenida al registrarse (D-55)
 * @property ?int $welcome_bonus_min_purchase
 * @property ?int $welcome_bonus_days
 * @property bool $welcome_invite_enabled Aviso «Regístrate y gana» (D-56)
 * @property int $welcome_invite_hours Horas para volver a mostrarlo a quien lo cerró
 * @property ?list<string> $store_priority_keywords Palabras de la última lista «Primero en la tienda» (D-53)
 * @property StoreTheme $store_theme
 * @property ?array<string, mixed> $social_settings Botones sociales y «Descubre» (ADR-020)
 * @property ?list<string> $allowed_palettes
 * @property ?string $default_commission_rate % de comisión de vendedores (ADR-017)
 * @property CommissionBasis $commission_basis Base de la comisión de vendedores (D-33)
 * @property int $referral_days Días que dura la atribución del enlace del vendedor
 * @property bool $auto_reprice_on_cost_increase
 * @property bool $auto_pause_out_of_stock
 * @property int $supplier_confirmation_hours
 * @property ?string $bank_name
 * @property ?string $bank_account_type
 * @property ?string $bank_account_number
 * @property ?string $bank_account_holder
 * @property ?string $bank_account_document
 * @property ?string $nequi_number
 * @property ?string $bre_b_key Llave Bre-B para transferencias inmediatas
 * @property ?int $season_category_id Categoría de temporada: sus productos salen más al principio en «Todo»
 * @property ?array<string, string> $payment_options Medios de pago visibles en la tienda (PaymentOptions)
 */
#[Fillable([
    'name', 'slug', 'legal_name', 'tax_id', 'email', 'whatsapp_number', 'city', 'address',
    'is_vat_responsible', 'price_rounding', 'payment_fee_percent', 'payment_fee_fixed',
    'packaging_cost', 'other_cost_percent', 'availability_stale_days', 'store_palette', 'christmas_palette', 'allowed_palettes', 'default_commission_rate', 'commission_basis', 'referral_days', 'auto_reprice_on_cost_increase', 'auto_pause_out_of_stock',
    'supplier_confirmation_hours', 'bank_name', 'bank_account_type', 'bank_account_number', 'bank_account_holder', 'bank_account_document', 'nequi_number', 'bre_b_key', 'season_category_id',
    'payment_options', 'welcome_bonus_amount', 'welcome_bonus_min_purchase', 'welcome_bonus_days', 'welcome_invite_enabled', 'welcome_invite_hours',
])]
class Organization extends Model
{
    /** @use HasFactory<OrganizationFactory> */
    use Auditable, HasFactory;

    /**
     * Valores por defecto en memoria (iguales a los de la base de datos).
     *
     * @var array<string, mixed>
     */
    protected $attributes = ['price_rounding' => 'none', 'payment_fee_percent' => '0', 'payment_fee_fixed' => 0, 'packaging_cost' => 0, 'other_cost_percent' => '0', 'store_palette' => 'nova', 'store_theme' => 'original', 'christmas_palette' => 'borgona', 'show_promo_bar' => true, 'logo_path' => null, 'social_settings' => null, 'allowed_palettes' => null, 'default_commission_rate' => null, 'commission_basis' => 'sale', 'referral_days' => 30,
        'auto_reprice_on_cost_increase' => true, 'auto_pause_out_of_stock' => true, 'supplier_confirmation_hours' => 24,
        'bank_name' => null, 'bank_account_type' => null, 'bank_account_number' => null, 'bank_account_holder' => null, 'bank_account_document' => null, 'nequi_number' => null, 'bre_b_key' => null];

    protected function casts(): array
    {
        return [
            'is_vat_responsible' => 'boolean',
            'payment_options' => 'array',
            'price_rounding' => PriceRounding::class,
            'payment_fee_percent' => 'decimal:4',
            'payment_fee_fixed' => 'integer',
            'packaging_cost' => 'integer',
            'other_cost_percent' => 'decimal:4',
            'availability_stale_days' => 'integer',
            'store_palette' => StorePalette::class,
            'christmas_palette' => ChristmasPalette::class,
            'show_promo_bar' => 'boolean',
            'store_priority_keywords' => 'array',
            'welcome_bonus_amount' => 'integer',
            'welcome_bonus_min_purchase' => 'integer',
            'welcome_bonus_days' => 'integer',
            'welcome_invite_enabled' => 'boolean',
            'welcome_invite_hours' => 'integer',
            'store_theme' => StoreTheme::class,
            'social_settings' => 'array',
            'allowed_palettes' => 'array',
            'default_commission_rate' => 'decimal:4',
            'commission_basis' => CommissionBasis::class,
            'referral_days' => 'integer',
            'auto_reprice_on_cost_increase' => 'boolean',
            'auto_pause_out_of_stock' => 'boolean',
            'supplier_confirmation_hours' => 'integer',
        ];
    }

    /** @return HasMany<User, $this> */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /** Si ya se definió si IComez es responsable de IVA (requisito para calcular precios). */
    public function hasTaxConfiguration(): bool
    {
        return $this->is_vat_responsible !== null;
    }
}
