<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Municipio, dirección y barrio de cada contrato (datos de referencia de Surtigas).
     * Se llena con `php artisan contratos:importar-municipios`.
     */
    public function up(): void
    {
        Schema::create('contrato_municipio', function (Blueprint $table) {
            $table->bigInteger('contrato')->primary();
            $table->string('municipio', 100)->nullable();
            $table->string('direccion', 255)->nullable();
            $table->string('barrio', 150)->nullable();

            $table->index('municipio', 'idx_contrato_municipio_mun');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contrato_municipio');
    }
};
