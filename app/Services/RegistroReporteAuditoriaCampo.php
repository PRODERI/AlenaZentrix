<?php

namespace App\Services;

use App\Enums\EstadoOrden;
use App\Mail\ReporteEnRevision;
use App\Models\OrdenJob;
use App\Models\reportes;
use App\Models\ubicacion;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Guarda el reporte de una Auditoría de Campo, pasa la orden a revisión y avisa al coordinador.
 * Lo usan el formulario web y el envío del modo sin señal, para que ambos guarden igual.
 */
class RegistroReporteAuditoriaCampo
{
    /**
     * @param  array<string, mixed>  $data  respuestas del formulario
     */
    public function registrar(OrdenJob $orden, array $data, string|int|null $personalsId, ?string $latitud, ?string $longitud): reportes
    {
        $datosServicio = $data;
        unset($datosServicio['observaciones'], $datosServicio['imagenes'], $datosServicio['geo_referencia']);

        $ubicacion = ubicacion::create([
            'latitud' => $latitud,
            'longitud' => $longitud,
            'direccion' => $orden->direccion ?? null,
        ]);

        $reporte = reportes::create([
            'orden_job_id' => $orden->id,
            'personals_id' => $personalsId,
            'numero_orden' => $orden->numero_orden,
            'observaciones' => $data['observaciones'] ?? null,
            'imagenes' => $data['imagenes'] ?? null,
            'geo_referencia' => $data['geo_referencia'] ?? null,
            'ubicacions_id' => $ubicacion->id,
            'datos_servicio' => $datosServicio,
            'actividades' => $data['actividades'] ?? null,
        ]);

        $orden->update(['estado' => EstadoOrden::EnRevision]);

        $this->notificarCoordinador($orden);

        return $reporte;
    }

    /** Avisa al coordinador que creó la orden que hay un reporte para revisar. */
    private function notificarCoordinador(OrdenJob $orden): void
    {
        $email = $orden->creadoPor?->email;
        $tecnico = $orden->personal;

        if (! $email || ! $tecnico) {
            return;
        }

        try {
            Mail::to($email)->send(new ReporteEnRevision($orden, $tecnico));
        } catch (\Exception $e) {
            Log::error('No se pudo notificar al coordinador sobre el reporte.', [
                'orden' => $orden->numero_orden,
                'email' => $email,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
