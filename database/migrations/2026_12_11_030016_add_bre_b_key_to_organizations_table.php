<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Llave Bre-B (pagos inmediatos del Banco de la República) para recibir transferencias. */
    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->string('bre_b_key', 80)->nullable()->after('nequi_number')->comment('Llave Bre-B: celular, cédula, correo o alfanumérica (@...)');
        });
    }

    public function down(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->dropColumn('bre_b_key');
        });
    }
};
