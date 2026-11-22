<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Cuándo llegó un cambio del técnico después de que se pidieron correcciones. Se borra al registrar una decisión nueva.
     */
    public function up(): void
    {
        Schema::table('survey_registros', function (Blueprint $table) {
            $table->timestamp('correccion_recibida_en')->nullable()->after('auditado_en');
        });
    }

    public function down(): void
    {
        Schema::table('survey_registros', function (Blueprint $table) {
            $table->dropColumn('correccion_recibida_en');
        });
    }
};
