<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Franja superior de la tienda (domicilio y «Vende con nosotros») que se puede
 * mostrar u ocultar desde Estilo de la tienda (D-51). Visible por defecto, como siempre.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->boolean('show_promo_bar')->default(true)->after('christmas_palette');
        });
    }

    public function down(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->dropColumn('show_promo_bar');
        });
    }
};
