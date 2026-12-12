<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Promociones por variante: % de descuento con fechas opcionales. Mientras está activa,
 * promotion_regular_price guarda el precio normal para volver a él al terminar.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_variants', function (Blueprint $table) {
            $table->decimal('promotion_percent', 7, 4)->nullable()->comment('% de descuento de la promoción');
            $table->timestamp('promotion_starts_at')->nullable()->comment('Vacío = empieza de una vez');
            $table->timestamp('promotion_ends_at')->nullable()->comment('Vacío = sin fecha de fin');
            $table->unsignedBigInteger('promotion_regular_price')->nullable()->comment('Precio normal mientras la promoción está activa');
            $table->index(['promotion_starts_at', 'promotion_ends_at']);
        });
    }

    public function down(): void
    {
        Schema::table('product_variants', function (Blueprint $table) {
            $table->dropIndex(['promotion_starts_at', 'promotion_ends_at']);
            $table->dropColumn(['promotion_percent', 'promotion_starts_at', 'promotion_ends_at', 'promotion_regular_price']);
        });
    }
};
