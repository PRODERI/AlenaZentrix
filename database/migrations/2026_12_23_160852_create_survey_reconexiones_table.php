<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Reconexiones reportadas en Survey123. Van aparte de survey_registros porque no se auditan:
     * solo sirven para saber si un contrato suspendido ya fue reconectado.
     */
    public function up(): void
    {
        Schema::create('survey_reconexiones', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('global_id');
            $table->string('object_id')->nullable();
            $table->string('contrato')->nullable();
            $table->string('orden_trabajo')->nullable();
            $table->string('tecnico')->nullable();
            $table->dateTime('fecha_registro')->nullable();
            $table->boolean('ejecutada')->nullable();
            $table->string('metodo')->nullable();
            $table->string('motivo_no_ejecucion')->nullable();
            $table->json('payload')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'global_id']);
            $table->index(['company_id', 'contrato', 'fecha_registro']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('survey_reconexiones');
    }
};
