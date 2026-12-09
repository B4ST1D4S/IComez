<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cómo se le pregunta la existencia al proveedor cuando hay que preguntar (ADR-018):
 * link = WhatsApp con el enlace de IComez (marca uno a uno o todo disponible),
 * whatsapp = solo mensaje (responde en el chat y el equipo lo registra en el panel),
 * none = no se le pregunta (el equipo confirma en el panel).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('suppliers', function (Blueprint $table) {
            $table->string('stock_question_channel', 10)->default('link')->after('stock_confirmation_mode')
                ->comment('link | whatsapp | none: cómo se le pregunta la existencia');
        });
    }

    public function down(): void
    {
        Schema::table('suppliers', fn (Blueprint $table) => $table->dropColumn('stock_question_channel'));
    }
};
