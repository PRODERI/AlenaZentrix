<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Carga la tabla contrato_municipio desde el archivo SQL entregado, reemplazando lo que hubiera.
 * Solo ejecuta los INSERT de esa tabla; el resto del archivo se ignora (la tabla la crea la migración).
 */
class ImportarContratoMunicipio extends Command
{
    private const INICIO = 'INSERT INTO contrato_municipio ';

    protected $signature = 'contratos:importar-municipios {archivo? : Ruta del .sql (por defecto storage/app/private/contrato_municipio.sql)}';

    protected $description = 'Importa municipio, dirección y barrio por contrato.';

    public function handle(): int
    {
        $ruta = $this->argument('archivo') ?? storage_path('app/private/contrato_municipio.sql');

        if (! is_file($ruta)) {
            $this->error("No existe el archivo {$ruta}.");

            return self::FAILURE;
        }

        $archivo = fopen($ruta, 'r');
        $sentencia = '';
        $cargado = false;

        DB::table('contrato_municipio')->truncate();

        while (($linea = fgets($archivo)) !== false) {
            if ($sentencia === '' && ! str_starts_with($linea, self::INICIO)) {
                continue;
            }

            $sentencia .= $linea;

            if (str_ends_with(rtrim($linea), ');')) {
                DB::unprepared($sentencia);
                $sentencia = '';
                $cargado = true;
            }
        }

        fclose($archivo);

        if (! $cargado || $sentencia !== '') {
            $this->error('El archivo está incompleto o no trae datos de contrato_municipio.');

            return self::FAILURE;
        }

        $this->info(number_format(DB::table('contrato_municipio')->count(), 0, ',', '.').' contratos importados.');

        return self::SUCCESS;
    }
}
