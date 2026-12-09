<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * La paleta «Marfil índigo» se reemplazó por «Champaña» (ADR-015): quien la tenía
 * guardada pasa a «IComez clásica», que usa los mismos colores.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('organizations')->where('store_palette', 'ivory_indigo')->update(['store_palette' => 'classic']);
        DB::table('users')->where('store_palette', 'ivory_indigo')->update(['store_palette' => 'classic']);
    }

    public function down(): void
    {
        // Sin reversa: la paleta anterior ya no existe.
    }
};
