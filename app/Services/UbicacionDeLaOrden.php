<?php

namespace App\Services;

use App\Jobs\ConsultarUbicacionDelContratoJob;
use App\Models\Company;
use App\Models\OrdenJob;
use App\Services\survey123\UbicacionDelContrato;

/**
 * Punto del predio de una orden, para el mapa y el botón «Cómo llegar».
 *
 * Las órdenes que nacen de un registro de Survey123 (auditoría de suspensiones) usan el punto de esa visita. Las demás
 * usan solo el punto del contrato según el GIS de Surtigas, que se pide en segundo plano al crear la orden.
 */
class UbicacionDeLaOrden
{
    public function __construct(private UbicacionDelContrato $ubicaciones) {}

    /**
     * @return array{latitud: float, longitud: float, origen: 'visita'|'gis', mapa: string}|null
     */
    public function punto(OrdenJob $orden): ?array
    {
        if ($orden->survey_registro_id !== null) {
            $registro = $orden->surveyRegistro;

            if ($registro?->latitud === null || $registro->longitud === null) {
                return null;
            }

            return [
                'latitud' => (float) $registro->latitud,
                'longitud' => (float) $registro->longitud,
                'origen' => 'visita',
                'mapa' => "survey123/mapas/{$registro->company_id}/{$registro->id}.png",
            ];
        }

        $guardada = $this->ubicaciones->registrada((string) $orden->company_id, trim((string) $orden->contrato));

        if ($guardada === null || ! $guardada->encontrada || $guardada->latitud === null || $guardada->longitud === null) {
            return null;
        }

        $huella = substr(sha1($guardada->latitud.','.$guardada->longitud), 0, 10);

        return [
            'latitud' => $guardada->latitud,
            'longitud' => $guardada->longitud,
            'origen' => 'gis',
            'mapa' => "survey123/mapas/{$orden->company_id}/contrato-{$guardada->contrato}-{$huella}.png",
        ];
    }

    /** Si la empresa tiene el GIS y todavía no hay un punto vigente del contrato de la orden, lo pide en segundo plano. */
    public function pedirSiFalta(OrdenJob $orden): void
    {
        $contrato = trim((string) $orden->contrato);

        if ($orden->survey_registro_id !== null || empty($orden->company_id) || ! UbicacionDelContrato::contratoValido($contrato)) {
            return;
        }

        $habilitada = Company::query()->withoutGlobalScopes()->whereKey($orden->company_id)->where('gis_habilitado', true)->exists();

        if ($habilitada && $this->ubicaciones->vigente((string) $orden->company_id, $contrato) === null) {
            ConsultarUbicacionDelContratoJob::dispatch((string) $orden->company_id, $contrato)->afterCommit();
        }
    }
}
