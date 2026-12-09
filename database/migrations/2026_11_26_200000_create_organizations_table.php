<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Organización (ADR-001). En fases 1-4 solo existe IComez.
 * Incluye la configuración comercial que usa el motor de precios (ADR-005).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organizations', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('legal_name')->nullable();
            $table->string('tax_id', 30)->nullable()->comment('NIT');
            $table->string('email')->nullable();
            $table->string('whatsapp_number', 20)->nullable()->comment('Formato internacional sin +, ej. 573001234567');
            $table->string('city')->nullable();
            $table->string('address')->nullable();

            // Configuración de precios. Null = aún no definido por el negocio.
            $table->boolean('is_vat_responsible')->nullable()->comment('Pendiente de confirmar con contador (D-05/D-06)');
            $table->string('price_rounding', 20)->default('none');
            $table->decimal('payment_fee_percent', 7, 4)->default(0);
            $table->unsignedBigInteger('payment_fee_fixed')->default(0);
            $table->unsignedBigInteger('packaging_cost')->default(0);
            $table->decimal('other_cost_percent', 7, 4)->default(0);
            $table->unsignedSmallInteger('availability_stale_days')->nullable()->comment('D-10');

            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('organization_id')->nullable()->after('id')->constrained()->restrictOnDelete();
            $table->string('phone', 20)->nullable()->after('email');
            $table->boolean('is_active')->default(true)->after('password');
            $table->text('app_authentication_secret')->nullable();
            $table->text('app_authentication_recovery_codes')->nullable();
        });

        Schema::create('code_sequences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('prefix', 10);
            $table->unsignedSmallInteger('year')->default(0)->comment('0 = secuencia sin año');
            $table->unsignedBigInteger('last_number')->default(0);
            $table->timestamps();

            $table->unique(['organization_id', 'prefix', 'year']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('code_sequences');

        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('organization_id');
            $table->dropColumn(['phone', 'is_active', 'app_authentication_secret', 'app_authentication_recovery_codes']);
        });

        Schema::dropIfExists('organizations');
    }
};
