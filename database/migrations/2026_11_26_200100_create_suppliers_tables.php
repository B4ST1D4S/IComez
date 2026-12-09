<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Proveedores y sus contactos (sección 7 del prompt maestro).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->string('code', 20);
            $table->string('name');
            $table->string('legal_name')->nullable();
            $table->string('tax_id', 30)->nullable()->comment('NIT');
            $table->string('supplier_type', 30)->nullable();
            $table->string('status', 20)->default('active');
            $table->string('city')->nullable();
            $table->string('address')->nullable();
            $table->string('catalog_url')->nullable()->comment('Catálogo en línea del proveedor (solo referencia)');
            $table->timestamp('catalog_access_authorized_at')->nullable()->comment('Autorización escrita para leer su catálogo en línea (ADR-006)');

            // Condiciones comerciales
            $table->string('payment_terms', 20)->nullable();
            $table->unsignedSmallInteger('credit_days')->nullable();
            $table->jsonb('delivery_modes')->nullable()->comment('Lista de DeliveryMode');
            $table->unsignedSmallInteger('preparation_days')->nullable();
            $table->unsignedSmallInteger('dispatch_days')->nullable();
            $table->text('warranty_policy')->nullable();
            $table->text('return_policy')->nullable();
            $table->text('notes')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->unique(['organization_id', 'code']);
            $table->index(['organization_id', 'status']);
        });

        Schema::create('supplier_contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('position')->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('whatsapp', 20)->nullable();
            $table->string('email')->nullable();
            $table->boolean('is_primary')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_contacts');
        Schema::dropIfExists('suppliers');
    }
};
