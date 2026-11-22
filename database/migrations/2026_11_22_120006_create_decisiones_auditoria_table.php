<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Decisión de quien revisa cada registro de Survey123, con historial de rondas: «se aprueba», «se aprueba solicitando
     * correcciones» (con la lista de lo que hay que corregir), «se aprueba tras la corrección» o «no se aprueba».
     */
    public function up(): void
    {
        Schema::create('decisiones_auditoria', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('survey_registro_id')->constrained('survey_registros')->cascadeOnDelete();
            $table->foreignUuid('company_id')->constrained('companies')->cascadeOnDelete();
            $table->unsignedSmallInteger('ronda');
            $table->string('conclusion', 40);
            $table->json('correcciones')->nullable();
            $table->text('comentario')->nullable();
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['survey_registro_id', 'ronda']);
            $table->index(['company_id', 'conclusion']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('decisiones_auditoria');
    }
};
