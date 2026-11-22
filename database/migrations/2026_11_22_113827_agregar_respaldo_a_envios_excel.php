<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Respaldo de cada envío del Excel: el asunto y el mensaje que salieron y una copia del archivo adjunto
     * (se guarda en el disco de Survey123 y se borra pasado el plazo configurado).
     */
    public function up(): void
    {
        Schema::table('envios_excel', function (Blueprint $table) {
            $table->string('asunto', 200)->nullable()->after('error');
            $table->text('mensaje')->nullable()->after('asunto');
            $table->string('archivo_nombre')->nullable()->after('mensaje');
            $table->string('archivo_ruta', 500)->nullable()->after('archivo_nombre');
            $table->unsignedInteger('archivo_tamano')->nullable()->after('archivo_ruta');
        });
    }

    public function down(): void
    {
        Schema::table('envios_excel', function (Blueprint $table) {
            $table->dropColumn(['asunto', 'mensaje', 'archivo_nombre', 'archivo_ruta', 'archivo_tamano']);
        });
    }
};
