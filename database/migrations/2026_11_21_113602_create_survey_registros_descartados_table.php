<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Registros de Survey123 eliminados a propósito. Solo guarda el identificador de origen para que la
     * sincronización no los vuelva a traer; no conserva datos ni fotos del registro.
     */
    public function up(): void
    {
        Schema::create('survey_registros_descartados', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('global_id');
            $table->string('object_id')->nullable();
            $table->foreignUuid('eliminado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'global_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('survey_registros_descartados');
    }
};
