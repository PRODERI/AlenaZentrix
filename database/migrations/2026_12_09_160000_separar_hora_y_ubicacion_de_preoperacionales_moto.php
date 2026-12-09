<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Separa el campo «lugar y hora» del preoperacional: la hora queda aparte (la del servidor, en Colombia)
     * y el lugar pasa a ser las coordenadas que da el celular.
     */
    public function up(): void
    {
        Schema::table('preoperacionales_moto', function (Blueprint $table) {
            $table->time('hora')->nullable()->after('fecha');
            $table->decimal('latitud', 10, 7)->nullable()->after('hora');
            $table->decimal('longitud', 10, 7)->nullable()->after('latitud');
        });

        DB::table('preoperacionales_moto')->select(['id', 'created_at'])->orderBy('id')->each(function (object $registro): void {
            $hora = $registro->created_at
                ? Carbon::parse($registro->created_at, config('app.timezone'))->setTimezone('America/Bogota')->format('H:i:s')
                : '00:00:00';

            DB::table('preoperacionales_moto')->where('id', $registro->id)->update(['hora' => $hora]);
        });

        Schema::table('preoperacionales_moto', function (Blueprint $table) {
            $table->time('hora')->nullable(false)->change();
            $table->dropColumn('lugar_hora_revision');
        });
    }

    public function down(): void
    {
        Schema::table('preoperacionales_moto', function (Blueprint $table) {
            $table->string('lugar_hora_revision')->nullable()->after('placa');
        });

        DB::table('preoperacionales_moto')->update(['lugar_hora_revision' => DB::raw("DATE_FORMAT(hora, '%H:%i')")]);

        Schema::table('preoperacionales_moto', function (Blueprint $table) {
            $table->dropColumn(['hora', 'latitud', 'longitud']);
        });
    }
};
