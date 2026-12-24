<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

uses(RefreshDatabase::class);

function archivoDeContratos(string $contenido): string
{
    $ruta = storage_path('framework/testing/contratos.sql');
    File::ensureDirectoryExists(dirname($ruta));
    File::put($ruta, $contenido);

    return $ruta;
}

test('importa solo los INSERT del archivo y al repetir no duplica', function () {
    $ruta = archivoDeContratos(<<<'SQL'
        -- comentario
        CREATE TABLE contrato_municipio (
          contrato  BIGINT PRIMARY KEY
        );

        INSERT INTO contrato_municipio (contrato, municipio, direccion, barrio) VALUES
        (900001,'MUNICIPIO UNO','CALLE DE PRUEBA 1','BARRIO DE PRUEBA'),
        (900002,'MUNICIPIO DOS',NULL,NULL);

        CREATE INDEX idx_contrato_municipio_mun ON contrato_municipio (municipio);
        SQL);

    $this->artisan('contratos:importar-municipios', ['archivo' => $ruta])->assertSuccessful();
    $this->artisan('contratos:importar-municipios', ['archivo' => $ruta])->assertSuccessful();

    expect(DB::table('contrato_municipio')->count())->toBe(2)
        ->and(DB::table('contrato_municipio')->where('contrato', 900001)->value('municipio'))->toBe('MUNICIPIO UNO');
});

test('falla si el archivo no existe o no trae datos', function () {
    $this->artisan('contratos:importar-municipios', ['archivo' => 'no-existe.sql'])->assertFailed();
    $this->artisan('contratos:importar-municipios', ['archivo' => archivoDeContratos("-- nada\n")])->assertFailed();
});
