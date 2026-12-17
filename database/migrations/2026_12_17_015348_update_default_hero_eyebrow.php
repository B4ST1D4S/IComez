<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Nuevo rótulo de portada sugerido (D-51). Solo cambia las portadas que conservan el
 * rótulo original; si alguien ya lo personalizó en «Inicio de la tienda», no se toca.
 */
return new class extends Migration
{
    private const OLD = 'Tienda en línea';

    private const NEW = 'Directo del importador';

    public function up(): void
    {
        DB::table('store_sections')->where('type', 'hero')->where('eyebrow', self::OLD)->update(['eyebrow' => self::NEW]);
    }

    public function down(): void
    {
        DB::table('store_sections')->where('type', 'hero')->where('eyebrow', self::NEW)->update(['eyebrow' => self::OLD]);
    }
};
