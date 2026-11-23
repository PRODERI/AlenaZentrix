<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Punto que el GIS de Surtigas tiene para cada contrato, guardado para no consultarlo en cada auditoría.
     * `encontrada` = false recuerda que el GIS no tenía ese contrato (se vuelve a preguntar pasados unos días).
     */
    public function up(): void
    {
        Schema::create('ubicaciones_contrato', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('contrato', 20);
            $table->decimal('latitud', 10, 7)->nullable();
            $table->decimal('longitud', 10, 7)->nullable();
            $table->boolean('encontrada')->default(false);
            $table->timestamp('consultada_en');
            $table->timestamps();

            $table->unique(['company_id', 'contrato']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ubicaciones_contrato');
    }
};
