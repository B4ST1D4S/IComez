<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Novedades de la sincronización de catálogos (ADR-016):
 * - catalog_sync_runs: cada sincronización (automática o manual) con su resumen.
 * - catalog_changes: lo que cambió producto por producto (nuevo, sube/baja costo,
 *   agotado, volvió) para revisarlo, exportarlo y actuar en lote.
 * - catalog_source_items: copia de lo que publica el proveedor, también lo que no se
 *   importó, para importar a mano productos sueltos.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('catalog_sync_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('catalog_source_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete()->comment('Vacío = sincronización automática');
            $table->string('status', 20);
            $table->jsonb('stats')->nullable();
            $table->text('message')->nullable();
            $table->timestamp('started_at');
            $table->timestamp('finished_at')->nullable();

            $table->index(['catalog_source_id', 'started_at']);
        });

        Schema::create('catalog_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('catalog_source_id')->constrained()->cascadeOnDelete();
            $table->foreignId('catalog_sync_run_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('supplier_offer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 20);
            $table->string('external_id', 80);
            $table->string('external_name');
            $table->string('external_category')->nullable();
            $table->bigInteger('old_cost')->nullable()->comment('Confidencial');
            $table->bigInteger('new_cost')->nullable()->comment('Confidencial');
            $table->timestamp('reviewed_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at');

            $table->index(['organization_id', 'reviewed_at']);
            $table->index(['organization_id', 'type', 'created_at']);
        });

        Schema::create('catalog_source_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('catalog_source_id')->constrained()->cascadeOnDelete();
            $table->string('external_id', 80);
            $table->string('name');
            $table->string('external_category');
            $table->bigInteger('unit_cost')->comment('Costo por unidad sin IVA (confidencial)');
            $table->string('pack_info')->nullable();
            $table->jsonb('image_urls')->nullable();
            $table->boolean('is_visible')->default(true);
            $table->foreignId('supplier_offer_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('first_seen_at');
            $table->timestamp('last_seen_at');

            $table->unique(['catalog_source_id', 'external_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('catalog_source_items');
        Schema::dropIfExists('catalog_changes');
        Schema::dropIfExists('catalog_sync_runs');
    }
};
