<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Historial de cambios del precio publicado de una variante. Solo inserción. */
#[Fillable(['product_variant_id', 'old_price', 'new_price', 'minimum_price', 'below_minimum', 'reason', 'user_id'])]
class VariantPriceChange extends Model
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'old_price' => 'integer',
            'new_price' => 'integer',
            'minimum_price' => 'integer',
            'below_minimum' => 'boolean',
        ];
    }

    /** @return BelongsTo<ProductVariant, $this> */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
