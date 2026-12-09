<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Preoperacional de motocicleta (SG-SST): un registro de inicio de jornada y, al terminar, uno de cierre que apunta a su inicio.
     */
    public function up(): void
    {
        Schema::create('preoperacionales_moto', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('inicio_id')->nullable()->constrained('preoperacionales_moto')->cascadeOnDelete();
            $table->string('tipo', 10);
            $table->string('nombre_completo');
            $table->string('cedula', 30);
            $table->string('cargo_empresa');
            $table->date('fecha');
            $table->string('placa', 10);
            $table->string('lugar_hora_revision');
            $table->unsignedInteger('kilometraje');
            $table->unsignedInteger('km_recorridos')->nullable();
            $table->json('revision')->nullable();
            $table->boolean('con_novedades')->default(false);
            $table->text('observaciones')->nullable();
            $table->json('fotos')->nullable();
            $table->longText('firma');
            $table->timestamps();

            $table->index(['company_id', 'fecha']);
            $table->index(['company_id', 'placa', 'fecha']);
            $table->index(['company_id', 'con_novedades']);
            $table->unique('inicio_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('preoperacionales_moto');
    }
};
