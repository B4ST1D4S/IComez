<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Entregas locales con mensajero (ADR-014): asignación, salida, progreso del recorrido
 * y prueba de entrega (foto y firma). Las coordenadas son datos personales (Ley 1581):
 * el mensajero autoriza compartirlas solo durante la entrega y el recorrido se borra a
 * los pocos días. Los envíos por transportadora siguen otro proceso (guía).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('order_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('courier_id')->constrained('users')->restrictOnDelete()->comment('Mensajero (empleado o independiente)');
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 20)->default('assigned');
            $table->unsignedSmallInteger('estimated_minutes')->nullable()->comment('Tiempo de ruta que calcula el mensajero al salir');
            $table->timestamp('location_consent_at')->nullable()->comment('El mensajero autorizó compartir su ubicación en esta entrega');
            $table->timestamp('started_at')->nullable();
            $table->decimal('origin_lat', 9, 6)->nullable()->comment('Punto exacto de salida del paquete');
            $table->decimal('origin_lng', 9, 6)->nullable();
            $table->decimal('destination_lat', 9, 6)->nullable()->comment('Ubicación que comparte el cliente (opcional)');
            $table->decimal('destination_lng', 9, 6)->nullable();
            $table->timestamp('destination_shared_at')->nullable();
            $table->decimal('last_lat', 9, 6)->nullable();
            $table->decimal('last_lng', 9, 6)->nullable();
            $table->unsignedInteger('last_accuracy')->nullable()->comment('Precisión en metros');
            $table->timestamp('last_located_at')->nullable();
            $table->unsignedTinyInteger('progress')->default(0)->comment('Porcentaje del recorrido (nunca retrocede)');
            $table->timestamp('delivered_at')->nullable();
            $table->decimal('delivered_lat', 9, 6)->nullable();
            $table->decimal('delivered_lng', 9, 6)->nullable();
            $table->string('recipient_name', 120)->nullable();
            $table->string('photo_path')->nullable();
            $table->string('signature_path')->nullable();
            $table->string('issue_note')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'courier_id', 'status']);
        });

        Schema::create('delivery_positions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('delivery_id')->constrained()->cascadeOnDelete();
            $table->decimal('lat', 9, 6);
            $table->decimal('lng', 9, 6);
            $table->unsignedInteger('accuracy')->nullable();
            $table->timestamp('recorded_at');

            $table->index(['delivery_id', 'recorded_at']);
            $table->index('recorded_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('delivery_positions');
        Schema::dropIfExists('deliveries');
    }
};
