<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Entrega sin pago (ADR-014/018): solo con autorización registrada por el personal con
 * permiso de aprobar pagos. El mensajero no puede decidirlo desde su portal.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('deliveries', function (Blueprint $table) {
            $table->foreignId('unpaid_authorized_by')->nullable()->constrained('users')->nullOnDelete()
                ->comment('Quién autorizó entregar con saldo pendiente');
            $table->timestamp('unpaid_authorized_at')->nullable();
            $table->string('unpaid_authorization_note', 250)->nullable()->comment('Motivo (crédito, cliente conocido…)');
        });
    }

    public function down(): void
    {
        Schema::table('deliveries', function (Blueprint $table) {
            $table->dropConstrainedForeignId('unpaid_authorized_by');
            $table->dropColumn(['unpaid_authorized_at', 'unpaid_authorization_note']);
        });
    }
};
