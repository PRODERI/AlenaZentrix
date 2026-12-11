<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Cierre forzado de una jornada: lo hace un administrador cuando el conductor no envió el cierre.
     * Queda en el registro de inicio, sin hora ni kilometraje final.
     */
    public function up(): void
    {
        Schema::table('preoperacionales_moto', function (Blueprint $table) {
            $table->timestamp('cierre_forzado_at')->nullable()->after('firma');
            $table->foreignUuid('cierre_forzado_por')->nullable()->after('cierre_forzado_at')->constrained('users')->nullOnDelete();
            $table->string('motivo_cierre_forzado', 500)->nullable()->after('cierre_forzado_por');
        });
    }

    public function down(): void
    {
        Schema::table('preoperacionales_moto', function (Blueprint $table) {
            $table->dropConstrainedForeignId('cierre_forzado_por');
            $table->dropColumn(['cierre_forzado_at', 'motivo_cierre_forzado']);
        });
    }
};
