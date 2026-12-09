<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Catálogo: categorías, marcas, productos maestros, variantes (SKU), ofertas de proveedor,
 * imágenes, historial de costos/precios y movimientos de inventario propio.
 * Montos en pesos enteros; porcentajes numeric(7,4) (ADR-005).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('categories')->restrictOnDelete();
            $table->string('name');
            $table->string('slug');
            $table->text('description')->nullable();
            $table->string('image_path')->nullable();
            $table->integer('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->decimal('margin_percent', 7, 4)->nullable()->comment('Margen sobre precio de venta; lo heredan sus productos');
            $table->decimal('tax_rate', 5, 2)->nullable()->comment('Tarifa de IVA de venta; la heredan sus productos');
            $table->string('seo_title')->nullable();
            $table->string('seo_description', 320)->nullable();
            $table->timestamps();

            $table->unique(['organization_id', 'slug']);
            $table->index(['organization_id', 'parent_id', 'sort_order']);
        });

        Schema::create('brands', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->string('slug');
            $table->timestamps();

            $table->unique(['organization_id', 'slug']);
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->string('code', 20);
            $table->string('name');
            $table->string('slug');
            $table->foreignId('brand_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('category_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('short_description', 500)->nullable();
            $table->text('description')->nullable();
            $table->jsonb('specifications')->nullable()->comment('Lista [{label, value}] para mostrar en la ficha');
            $table->string('status', 20)->default('pending_review');
            $table->decimal('margin_percent', 7, 4)->nullable();
            $table->decimal('tax_rate', 5, 2)->nullable();
            $table->boolean('is_featured')->default(false);
            $table->timestamp('published_at')->nullable();
            $table->string('seo_title')->nullable();
            $table->string('seo_description', 320)->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['organization_id', 'code']);
            $table->unique(['organization_id', 'slug']);
            $table->index(['organization_id', 'status']);
            $table->index(['organization_id', 'category_id', 'status']);
        });

        Schema::create('product_variants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('sku', 40);
            $table->string('name')->nullable()->comment('Ej. "Negro / M". Null en la variante predeterminada');
            $table->jsonb('options')->nullable()->comment('{color, size, model}');
            $table->string('barcode', 40)->nullable()->comment('EAN/GTIN');
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('price')->nullable()->comment('Precio publicado al público, IVA incluido');
            $table->unsignedBigInteger('compare_at_price')->nullable()->comment('Precio "antes" para promociones');
            $table->integer('own_stock')->default(0);
            $table->integer('reserved_stock')->default(0);
            $table->unsignedBigInteger('preferred_offer_id')->nullable();
            $table->unsignedInteger('weight_grams')->nullable();
            $table->integer('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['organization_id', 'sku']);
            $table->index(['product_id', 'is_active']);
        });

        DB::statement('ALTER TABLE product_variants ADD CONSTRAINT product_variants_stock_check CHECK (own_stock >= 0 AND reserved_stock >= 0 AND reserved_stock <= own_stock)');
        // Solo una variante predeterminada por producto.
        DB::statement('CREATE UNIQUE INDEX product_variants_one_default ON product_variants (product_id) WHERE is_default');

        Schema::create('supplier_offers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->string('code', 20);
            $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_variant_id')->constrained()->cascadeOnDelete();
            $table->string('supplier_reference')->nullable();
            $table->string('supplier_product_name')->nullable();
            $table->unsignedBigInteger('cost')->comment('Costo sin IVA por la base indicada');
            $table->decimal('cost_tax_rate', 5, 2)->comment('IVA que cobra el proveedor sobre el costo');
            $table->string('cost_basis', 10)->default('unit')->comment('unit | pack | box');
            $table->unsignedInteger('units_per_basis')->default(1);
            $table->unsignedBigInteger('inbound_cost')->default(0)->comment('Transporte/recogida por unidad');
            $table->string('availability_status', 30)->default('pending_confirmation');
            $table->integer('reported_quantity')->nullable();
            $table->timestamp('availability_updated_at')->nullable();
            $table->unsignedSmallInteger('lead_time_days')->nullable();
            $table->text('warranty')->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['organization_id', 'code']);
            $table->index(['product_variant_id', 'is_active']);
            $table->index(['supplier_id', 'supplier_reference']);
        });

        DB::statement('ALTER TABLE supplier_offers ADD CONSTRAINT supplier_offers_units_check CHECK (units_per_basis >= 1)');

        Schema::table('product_variants', function (Blueprint $table) {
            $table->foreign('preferred_offer_id')->references('id')->on('supplier_offers')->nullOnDelete();
        });

        Schema::create('product_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained()->nullOnDelete();
            $table->string('path');
            $table->string('alt')->nullable();
            $table->integer('sort_order')->default(0);
            $table->timestamps();

            $table->index(['product_id', 'sort_order']);
        });

        Schema::create('offer_cost_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_offer_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('old_cost')->nullable();
            $table->unsignedBigInteger('new_cost');
            $table->string('source', 20)->comment('manual | import');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('variant_price_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_variant_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('old_price')->nullable();
            $table->unsignedBigInteger('new_price')->nullable();
            $table->unsignedBigInteger('minimum_price')->nullable()->comment('Precio mínimo calculado al momento del cambio');
            $table->boolean('below_minimum')->default(false);
            $table->string('reason')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('inventory_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_variant_id')->constrained()->restrictOnDelete();
            $table->string('type', 20);
            $table->integer('quantity')->comment('Con signo: + entra, - sale');
            $table->integer('stock_after');
            $table->string('reason')->nullable();
            $table->nullableMorphs('reference');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['product_variant_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_movements');
        Schema::dropIfExists('variant_price_changes');
        Schema::dropIfExists('offer_cost_changes');
        Schema::dropIfExists('product_images');
        Schema::table('product_variants', fn (Blueprint $table) => $table->dropForeign(['preferred_offer_id']));
        Schema::dropIfExists('supplier_offers');
        Schema::dropIfExists('product_variants');
        Schema::dropIfExists('products');
        Schema::dropIfExists('brands');
        Schema::dropIfExists('categories');
    }
};
