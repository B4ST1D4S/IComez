<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Medios de pago que el administrador muestra en la tienda (App\Support\PaymentOptions):
 * transferencia y contra entrega activas u ocultas; pago en línea y pago a cuotas anunciados
 * («Pronto») u ocultos. Vacío = valores por defecto (todo como estaba).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->jsonb('payment_options')->nullable()->comment('Medios de pago visibles en la tienda');
        });
    }

    public function down(): void
    {
        Schema::table('organizations', fn (Blueprint $table) => $table->dropColumn('payment_options'));
    }
};
