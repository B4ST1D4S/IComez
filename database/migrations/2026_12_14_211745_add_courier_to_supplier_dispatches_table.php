<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Mensajero asignado a la guía (D-47): un contacto del proveedor con acceso de mensajero.
     * Si se borra el contacto, la guía queda sin mensajero.
     */
    public function up(): void
    {
        Schema::table('supplier_dispatches', function (Blueprint $table) {
            $table->foreignId('courier_contact_id')->nullable()->after('supplier_id')->constrained('supplier_contacts')->nullOnDelete();
            $table->timestamp('courier_sent_at')->nullable()->after('courier_contact_id')->comment('Última vez que se abrió el WhatsApp al mensajero');
        });
    }

    public function down(): void
    {
        Schema::table('supplier_dispatches', function (Blueprint $table) {
            $table->dropConstrainedForeignId('courier_contact_id');
            $table->dropColumn('courier_sent_at');
        });
    }
};
