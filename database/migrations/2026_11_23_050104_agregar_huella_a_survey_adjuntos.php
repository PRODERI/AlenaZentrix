<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Huella visual de cada foto (64 bits en hexadecimal), para detectar fotos casi idénticas aunque sean archivos distintos.
     * Se calcula al copiar la foto; las anteriores se completan con survey123:calcular-huellas.
     */
    public function up(): void
    {
        Schema::table('survey_adjuntos', function (Blueprint $table) {
            $table->char('huella', 16)->nullable()->after('hash');
        });
    }

    public function down(): void
    {
        Schema::table('survey_adjuntos', function (Blueprint $table) {
            $table->dropColumn('huella');
        });
    }
};
