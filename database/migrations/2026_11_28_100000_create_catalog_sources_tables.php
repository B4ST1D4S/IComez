<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sincronización de catálogos en línea de proveedores autorizados (ADR-006, ADR-010).
 * La fuente crea el producto una sola vez; después solo actualiza costo y disponibilidad
 * de la oferta. Nombres, fotos, descripciones y precios de venta son de IComez.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('catalog_sources', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $table->string('provider', 30)->default('vercatalogo');
            $table->string('url')->comment('Enlace público del catálogo autorizado');
            $table->string('price_field', 20)->default('pcia')->comment('Campo del proveedor que es el costo por unidad sin IVA');
            $table->decimal('cost_tax_rate', 5, 2)->default(19)->comment('IVA que cobra el proveedor sobre ese costo');
            $table->unsignedSmallInteger('sync_interval_minutes')->default(120);
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_synced_at')->nullable();
            $table->string('last_status', 20)->nullable()->comment('ok | warning | failed');
            $table->text('last_message')->nullable();
            $table->jsonb('last_stats')->nullable();
            $table->timestamps();

            $table->unique(['organization_id', 'supplier_id', 'url']);
        });

        Schema::create('catalog_source_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('catalog_source_id')->constrained()->cascadeOnDelete();
            $table->string('external_name')->comment('Nombre de la categoría en el catálogo del proveedor');
            $table->foreignId('category_id')->nullable()->constrained()->nullOnDelete()->comment('Categoría de IComez donde se crean los productos');
            $table->boolean('import_enabled')->default(false);
            $table->unsignedInteger('products_seen')->default(0);
            $table->timestamps();

            $table->unique(['catalog_source_id', 'external_name']);
        });

        Schema::table('supplier_offers', function (Blueprint $table) {
            $table->foreignId('catalog_source_id')->nullable()->after('supplier_id')->constrained()->nullOnDelete();
            $table->timestamp('source_seen_at')->nullable()->comment('Última vez que apareció en el catálogo del proveedor');
            $table->unique(['catalog_source_id', 'supplier_reference']);
        });
    }

    public function down(): void
    {
        Schema::table('supplier_offers', function (Blueprint $table) {
            $table->dropUnique(['catalog_source_id', 'supplier_reference']);
            $table->dropConstrainedForeignId('catalog_source_id');
            $table->dropColumn('source_seen_at');
        });
        Schema::dropIfExists('catalog_source_categories');
        Schema::dropIfExists('catalog_sources');
    }
};
