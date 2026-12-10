<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Contratistas, catálogo de técnicos que reportan en Survey123 (uno por nombre, con su propio UUID) y la
     * contratista con que quedó cada registro. Al final crea los técnicos de los registros que ya existen.
     */
    public function up(): void
    {
        Schema::create('contratistas', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('nombre');
            $table->boolean('activo')->default(true);
            $table->timestamps();

            $table->unique(['company_id', 'nombre']);
        });

        Schema::create('tecnicos_survey', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('nombre');
            $table->foreignUuid('contratista_id')->nullable()->constrained('contratistas')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'nombre']);
        });

        Schema::create('cambios_contratista_tecnico', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('tecnico_survey_id')->constrained('tecnicos_survey')->cascadeOnDelete();
            $table->foreignUuid('contratista_anterior_id')->nullable()->constrained('contratistas')->nullOnDelete();
            $table->foreignUuid('contratista_nueva_id')->nullable()->constrained('contratistas')->nullOnDelete();
            $table->boolean('corrigio_anteriores')->default(false);
            $table->unsignedInteger('registros_actualizados')->default(0);
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();
        });

        Schema::table('survey_registros', function (Blueprint $table) {
            $table->foreignUuid('tecnico_survey_id')->nullable()->after('tecnico')->constrained('tecnicos_survey')->nullOnDelete();
            $table->foreignUuid('contratista_id')->nullable()->after('tecnico_survey_id')->constrained('contratistas')->nullOnDelete();
        });

        $this->crearTecnicosDeLosRegistros();
    }

    public function down(): void
    {
        Schema::table('survey_registros', function (Blueprint $table) {
            $table->dropConstrainedForeignId('contratista_id');
            $table->dropConstrainedForeignId('tecnico_survey_id');
        });

        Schema::dropIfExists('cambios_contratista_tecnico');
        Schema::dropIfExists('tecnicos_survey');
        Schema::dropIfExists('contratistas');
    }

    /** Un técnico por cada nombre distinto que ya llegó de Survey123, y cada registro queda enlazado a él. */
    private function crearTecnicosDeLosRegistros(): void
    {
        $nombres = DB::table('survey_registros')
            ->whereNotNull('company_id')->whereNotNull('tecnico')->where('tecnico', '!=', '')
            ->select('company_id', DB::raw('min(tecnico) as nombre'))
            ->groupBy('company_id', 'tecnico')
            ->get();

        foreach ($nombres as $fila) {
            $id = (string) Str::uuid();

            DB::table('tecnicos_survey')->insert([
                'id' => $id,
                'company_id' => $fila->company_id,
                'nombre' => $fila->nombre,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('survey_registros')
                ->where('company_id', $fila->company_id)
                ->where('tecnico', $fila->nombre)
                ->update(['tecnico_survey_id' => $id]);
        }
    }
};
