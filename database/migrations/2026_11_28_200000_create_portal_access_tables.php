<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Acceso por portales (ADR-011): clientes registrados, proveedores y vendedores
 * entran por la página de ingreso de la tienda; el personal entra por el panel con 2FA.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('customer_id')->nullable()->after('organization_id')->constrained()->nullOnDelete()->comment('Cuenta de cliente de la tienda');
            $table->foreignId('supplier_id')->nullable()->after('customer_id')->constrained()->nullOnDelete()->comment('Usuario del portal de proveedor');
            $table->timestamp('last_login_at')->nullable();
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->timestamp('marketing_consent_at')->nullable()->after('data_consent_version')->comment('Autorizó recibir promociones (opcional, Ley 1581)');
        });

        // Pedido hecho con sesión iniciada. «Mi cuenta» solo muestra estos, para que nadie vea
        // pedidos ajenos registrándose con un celular que no es suyo.
        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->after('customer_id')->constrained()->nullOnDelete();
        });

        Schema::create('seller_applications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->string('phone', 15);
            $table->string('email');
            $table->string('city')->nullable();
            $table->string('document_number', 20)->nullable();
            $table->string('sales_channels')->nullable()->comment('Dónde vende: redes, tienda, voz a voz…');
            $table->text('message')->nullable();
            $table->string('status', 20)->default('pending');
            $table->timestamp('data_consent_at');
            $table->string('data_consent_version', 20);
            $table->string('ip_address', 45)->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('review_note')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete()->comment('Usuario creado al aprobar');
            $table->timestamps();

            $table->index(['organization_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seller_applications');
        Schema::table('orders', fn (Blueprint $table) => $table->dropConstrainedForeignId('user_id'));
        Schema::table('customers', fn (Blueprint $table) => $table->dropColumn('marketing_consent_at'));
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('customer_id');
            $table->dropConstrainedForeignId('supplier_id');
            $table->dropColumn('last_login_at');
        });
    }
};
