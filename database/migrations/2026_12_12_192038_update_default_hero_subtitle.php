<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Nuevo texto de portada sugerido. Solo cambia las portadas que conservan el texto
 * original; si alguien ya lo personalizó en «Diseño de la tienda», no se toca.
 */
return new class extends Migration
{
    private const OLD = 'Elige, pide en un minuto y paga solo cuando confirmamos que tu producto está listo. Entrega en Cali y alrededores.';

    private const NEW = 'Tecnología, hogar, juguetes, deporte y mucho más en un solo lugar. Pide en un minuto, paga solo cuando confirmamos tu pedido y recíbelo en 1 a 3 días hábiles.';

    public function up(): void
    {
        DB::table('store_sections')->where('type', 'hero')->where('subtitle', self::OLD)->update(['subtitle' => self::NEW]);
    }

    public function down(): void
    {
        DB::table('store_sections')->where('type', 'hero')->where('subtitle', self::NEW)->update(['subtitle' => self::OLD]);
    }
};
