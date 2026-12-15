<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Colores del estilo «Navidad» (D-48): borgoña, rojo, verde pino o noche, siempre con oro. */
    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->string('christmas_palette', 20)->default('borgona')->after('store_theme')->comment('Colores del estilo Navidad');
        });
    }

    public function down(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->dropColumn('christmas_palette');
        });
    }
};
