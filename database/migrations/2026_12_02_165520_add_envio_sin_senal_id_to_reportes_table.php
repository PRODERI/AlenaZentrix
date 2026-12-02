<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Identificador del envío hecho desde el modo sin señal. Es único para que reintentar
 * el mismo envío (cuando la señal se cae a mitad) nunca cree un reporte duplicado.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reportes', function (Blueprint $table) {
            $table->uuid('envio_sin_senal_id')->nullable()->unique()->after('orden_job_id');
        });
    }

    public function down(): void
    {
        Schema::table('reportes', function (Blueprint $table) {
            $table->dropUnique(['envio_sin_senal_id']);
            $table->dropColumn('envio_sin_senal_id');
        });
    }
};
