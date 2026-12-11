<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Proveedores que no publican precio (ADR-010): el catálogo se importa con «costo pendiente»
     * y el proveedor registra en IComez costo, precio sugerido, disponibilidad y cantidad.
     */
    public function up(): void
    {
        Schema::table('catalog_sources', function (Blueprint $table) {
            $table->boolean('import_without_cost')->default(false)->after('price_field')
                ->comment('Importa productos sin precio con costo pendiente (lo registra el proveedor)');
        });

        Schema::table('supplier_offers', function (Blueprint $table) {
            $table->boolean('cost_pending')->default(false)->after('cost')
                ->comment('El proveedor aún no registra el costo: no se calcula precio ni se publica');
            $table->boolean('supplier_available')->nullable()->after('reported_quantity')
                ->comment('Disponibilidad que marcó el proveedor en IComez (null = no la ha indicado)');
            $table->timestamp('supplier_updated_at')->nullable()->after('supplier_available');
            $table->index(['supplier_id', 'cost_pending']);
        });

        Schema::create('supplier_price_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('supplier_id')->constrained()->cascadeOnDelete();
            $table->string('token', 64)->unique()->comment('Enlace secreto para registrar costos sin cuenta');
            $table->timestamp('expires_at');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('last_used_at')->nullable();
            $table->unsignedInteger('saved_count')->default(0)->comment('Productos que el proveedor actualizó con este enlace');
            $table->timestamps();

            $table->index(['supplier_id', 'expires_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_price_links');

        Schema::table('supplier_offers', function (Blueprint $table) {
            $table->dropIndex(['supplier_id', 'cost_pending']);
            $table->dropColumn(['cost_pending', 'supplier_available', 'supplier_updated_at']);
        });

        Schema::table('catalog_sources', function (Blueprint $table) {
            $table->dropColumn('import_without_cost');
        });
    }
};
