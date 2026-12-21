<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Resultado «no concluyente»: la visita se hizo pero no se pudo verificar (por ejemplo, sin acceso al medidor).
     */
    public function up(): void
    {
        DB::statement("ALTER TABLE orden_jobs MODIFY resultado ENUM('positivo', 'negativo', 'pendiente', 'no_concluyente') NOT NULL DEFAULT 'pendiente'");
    }

    public function down(): void
    {
        DB::table('orden_jobs')->where('resultado', 'no_concluyente')->update(['resultado' => 'pendiente']);

        DB::statement("ALTER TABLE orden_jobs MODIFY resultado ENUM('positivo', 'negativo', 'pendiente') NOT NULL DEFAULT 'pendiente'");
    }
};
