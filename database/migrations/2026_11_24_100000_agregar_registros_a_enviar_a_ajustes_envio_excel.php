<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Qué registros lleva el Excel automático: todos, solo las suspensiones ejecutadas o solo las no ejecutadas. */
    public function up(): void
    {
        Schema::table('ajustes_envio_excel', function (Blueprint $table) {
            $table->string('registros_a_enviar', 20)->default('todas')->after('dias');
        });
    }

    public function down(): void
    {
        Schema::table('ajustes_envio_excel', function (Blueprint $table) {
            $table->dropColumn('registros_a_enviar');
        });
    }
};
