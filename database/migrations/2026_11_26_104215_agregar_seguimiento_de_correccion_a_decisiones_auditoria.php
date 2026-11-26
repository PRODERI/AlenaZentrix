<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Lo que se sabía de las correcciones pedidas en la ronda anterior al registrar esta ronda: cuándo llegó el cambio
     * del técnico y cuáles de las correcciones ya estaban resueltas.
     */
    public function up(): void
    {
        Schema::table('decisiones_auditoria', function (Blueprint $table) {
            $table->timestamp('correccion_recibida_en')->nullable()->after('comentario');
            $table->json('estado_correcciones')->nullable()->after('correccion_recibida_en');
        });
    }

    public function down(): void
    {
        Schema::table('decisiones_auditoria', function (Blueprint $table) {
            $table->dropColumn(['correccion_recibida_en', 'estado_correcciones']);
        });
    }
};
