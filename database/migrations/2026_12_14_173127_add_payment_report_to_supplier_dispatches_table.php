<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * El proveedor avisa desde su mini módulo que ya le transfirió a IComez lo recaudado (D-40).
 * Es un aviso: el pago solo se aprueba cuando IComez confirma («Pagadas por el proveedor»).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('supplier_dispatches', function (Blueprint $table) {
            $table->timestamp('payment_reported_at')->nullable()->after('payment_id')->comment('El proveedor dice que ya transfirió');
            $table->string('payment_report_note', 500)->nullable()->after('payment_reported_at')->comment('Observación del proveedor: medio, referencia, fecha');
        });
    }

    public function down(): void
    {
        Schema::table('supplier_dispatches', function (Blueprint $table) {
            $table->dropColumn(['payment_reported_at', 'payment_report_note']);
        });
    }
};
