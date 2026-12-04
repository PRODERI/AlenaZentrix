<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Restricción de qué órdenes de trabajo ve cada usuario: por servicio (lista en JSON)
 * y por proceso (tabla pivote). Sin asignaciones el usuario ve todas las órdenes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->json('servicios_visibles')->nullable();
        });

        Schema::create('proceso_user', function (Blueprint $table) {
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('proceso_id')->constrained('procesos')->cascadeOnDelete();
            $table->primary(['user_id', 'proceso_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('proceso_user');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('servicios_visibles');
        });
    }
};
