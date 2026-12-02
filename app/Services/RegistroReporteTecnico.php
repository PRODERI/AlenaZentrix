<?php

namespace App\Services;

use App\Enums\EstadoOrden;
use App\Enums\TipoServicio;
use App\Mail\IncidenciaDetectada;
use App\Mail\ReporteEnRevision;
use App\Models\comercio;
use App\Models\CorreoAlerta;
use App\Models\OrdenJob;
use App\Models\reportes;
use App\Models\TipoAnomalia;
use App\Models\ubicacion;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\UnableToCheckExistence;

/**
 * Guarda el reporte que llena el técnico o auditor, según el tipo de servicio de la orden.
 *
 * Lo usan el formulario web (ReporteCreate) y el modo sin señal, para que ambos guarden igual:
 * Fraudes crea el comercio y avisa las incidencias, Vigilancia deja la orden abierta (un reporte por turno)
 * y los demás pasan la orden a revisión y avisan al coordinador.
 */
class RegistroReporteTecnico
{
    /**
     * @param  array<string, mixed>  $data  respuestas del formulario (rutas de archivos ya subidas)
     */
    public function registrar(
        OrdenJob $orden,
        array $data,
        string|int|null $personalsId,
        ?string $latitud,
        ?string $longitud,
        ?string $envioSinSenalId = null,
    ): reportes {
        $base = [
            'orden_job_id' => $orden->id,
            'personals_id' => $personalsId,
            'numero_orden' => $orden->numero_orden,
            'envio_sin_senal_id' => $envioSinSenalId,
        ];

        return match ($orden->tipo_servicio) {
            TipoServicio::Fraudes,
            TipoServicio::RevisionMedidores => $this->fraudes($orden, $data, $base, $latitud, $longitud),
            TipoServicio::Vigilancia => $this->vigilancia($orden, $data, $base, $latitud, $longitud),
            TipoServicio::AuditoriaCampo => $this->auditoriaCampo($orden, $data, $base, $latitud, $longitud),
            TipoServicio::Investigacion,
            TipoServicio::GestionLegal,
            TipoServicio::Gestion_Riesgo => $this->generico($orden, $data, $base, $latitud, $longitud),
        };
    }

    /**
     * Fraudes y Revisión de Medidores: crea el comercio, guarda las respuestas en columnas del reporte
     * y avisa a los correos de alerta si hay fuga, exceso de capacidad o bypass.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $base
     */
    private function fraudes(OrdenJob $orden, array $data, array $base, ?string $latitud, ?string $longitud): reportes
    {
        $comercio = comercio::create([
            'nombre_comercio' => $data['nombre_comercio'],
            'tipo_comercio_id' => $data['tipo_comercio_id'],
        ]);

        $imagenes = $this->normalizarImagenes($data);
        $fotoDetectorFuga = $this->extraerFotoDetectorFuga($data);
        $fotoDetectorData = $this->leerArchivo($fotoDetectorFuga, fn (string $path) => Storage::disk('s3')->get($path));
        $fotoDetectorMimeType = $this->leerArchivo($fotoDetectorFuga, fn (string $path) => Storage::disk('s3')->mimeType($path));

        unset($data['nombre_comercio'], $data['tipo_comercio_id'], $data['foto_detector_fuga']);

        $reporte = reportes::create([
            ...$data,
            ...$base,
            'imagenes' => $imagenes,
            'ubicacions_id' => $this->ubicacion($orden, $latitud, $longitud)->id,
            'comercios_id' => $comercio->id,
            'actividades' => $data['actividades'] ?? null,
        ]);

        $orden->update(['estado' => EstadoOrden::EnRevision]);
        $this->notificarCoordinador($orden);

        $bypassId = TipoAnomalia::where('activo', true)->where('nombre', 'Bypass')->value('id');
        $hayBypass = $bypassId && ! empty($data['anomalia']) && is_array($data['anomalia']) && in_array($bypassId, $data['anomalia'], true);

        if (! empty($data['hay_fuga_gas']) || ! empty($data['excede_capacidad']) || $hayBypass) {
            $this->notificarIncidencias($orden, $data, $fotoDetectorFuga, $fotoDetectorData, $fotoDetectorMimeType);
        }

        return $reporte;
    }

    /**
     * Investigación, Gestión Legal y Gestión de Riesgo.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $base
     */
    private function generico(OrdenJob $orden, array $data, array $base, ?string $latitud, ?string $longitud): reportes
    {
        $reporte = $this->conDatosDelServicio($orden, $data, $base, $latitud, $longitud);

        $orden->update(['estado' => EstadoOrden::EnRevision]);
        $this->notificarCoordinador($orden);

        return $reporte;
    }

    /**
     * Vigilancia: un reporte por turno; la orden sigue En progreso hasta que se cierre a mano.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $base
     */
    private function vigilancia(OrdenJob $orden, array $data, array $base, ?string $latitud, ?string $longitud): reportes
    {
        return $this->conDatosDelServicio($orden, $data, $base, $latitud, $longitud);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $base
     */
    private function auditoriaCampo(OrdenJob $orden, array $data, array $base, ?string $latitud, ?string $longitud): reportes
    {
        $datosServicio = $data;
        unset($datosServicio['observaciones'], $datosServicio['imagenes'], $datosServicio['geo_referencia']);

        $reporte = reportes::create([
            ...$base,
            'observaciones' => $data['observaciones'] ?? null,
            'imagenes' => $data['imagenes'] ?? null,
            'geo_referencia' => $data['geo_referencia'] ?? null,
            'ubicacions_id' => $this->ubicacion($orden, $latitud, $longitud)->id,
            'datos_servicio' => $datosServicio,
            'actividades' => $data['actividades'] ?? null,
        ]);

        $orden->update(['estado' => EstadoOrden::EnRevision]);
        $this->notificarCoordinador($orden);

        return $reporte;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $base
     */
    private function conDatosDelServicio(OrdenJob $orden, array $data, array $base, ?string $latitud, ?string $longitud): reportes
    {
        $datosServicio = $data;
        unset($datosServicio['observaciones'], $datosServicio['imagenes'], $datosServicio['video'], $datosServicio['geo_referencia'], $datosServicio['actividades']);

        return reportes::create([
            ...$base,
            'observaciones' => $data['observaciones'] ?? null,
            'imagenes' => $data['imagenes'] ?? null,
            'video' => $data['video'] ?? null,
            'geo_referencia' => $data['geo_referencia'] ?? null,
            'datos_servicio' => $datosServicio,
            'ubicacions_id' => $this->ubicacion($orden, $latitud, $longitud)->id,
            'actividades' => $data['actividades'] ?? null,
        ]);
    }

    private function ubicacion(OrdenJob $orden, ?string $latitud, ?string $longitud): ubicacion
    {
        return ubicacion::create([
            'latitud' => $latitud,
            'longitud' => $longitud,
            'direccion' => $orden->direccion ?? null,
        ]);
    }

    /**
     * Imágenes del reporte de Fraudes: las del formulario más la foto del detector de fuga.
     *
     * @param  array<string, mixed>  $data
     * @return array<int, string>|null
     */
    private function normalizarImagenes(array $data): ?array
    {
        $imagenes = ! empty($data['imagenes']) && is_array($data['imagenes']) ? array_values($data['imagenes']) : [];
        $fotoDetectorFuga = $data['foto_detector_fuga'] ?? null;

        if (is_array($fotoDetectorFuga)) {
            $imagenes = array_merge($imagenes, array_values($fotoDetectorFuga));
        } elseif (is_string($fotoDetectorFuga) && $fotoDetectorFuga !== '') {
            $imagenes[] = $fotoDetectorFuga;
        }

        return $imagenes !== [] ? $imagenes : null;
    }

    /** @param  array<string, mixed>  $data */
    private function extraerFotoDetectorFuga(array $data): ?string
    {
        $foto = $data['foto_detector_fuga'] ?? null;

        if (is_array($foto)) {
            $foto = reset($foto);
        }

        return is_string($foto) && $foto !== '' ? $foto : null;
    }

    private function leerArchivo(?string $path, \Closure $leer): ?string
    {
        if (! $path) {
            return null;
        }

        try {
            return Storage::disk('s3')->exists($path) ? $leer($path) : null;
        } catch (UnableToCheckExistence) {
            return null;
        }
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

    /**
     * Envía alertas a todos los correos activos cuando se detecta fuga de gas, exceso de capacidad o bypass.
     *
     * @param  array<string, mixed>  $data
     */
    private function notificarIncidencias(OrdenJob $orden, array $data, ?string $fotoDetectorFuga, ?string $fotoDetectorData, ?string $fotoDetectorMimeType): void
    {
        $correos = CorreoAlerta::where('activo', true)->pluck('email');

        if ($correos->isEmpty()) {
            return;
        }

        $incidencias = [];

        if (! empty($data['hay_fuga_gas'])) {
            $incidencias[] = 'Hay Fuga de Gas';
        }

        if (! empty($data['excede_capacidad'])) {
            $incidencias[] = 'Excede Capacidad';
        }

        if (! empty($data['anomalia']) && is_array($data['anomalia'])) {
            $bypassId = TipoAnomalia::where('activo', true)->where('nombre', 'Bypass')->value('id');

            if ($bypassId && in_array($bypassId, $data['anomalia'], true)) {
                $incidencias[] = 'Bypass';
            }
        }

        foreach ($correos as $email) {
            try {
                Mail::to($email)->send(new IncidenciaDetectada(
                    $orden,
                    $incidencias,
                    $fotoDetectorFuga,
                    $fotoDetectorData,
                    $fotoDetectorMimeType,
                    $fotoDetectorFuga ? basename($fotoDetectorFuga) : null,
                ));
            } catch (\Exception $e) {
                Log::error('No se pudo enviar alerta de incidencia.', [
                    'orden' => $orden->numero_orden,
                    'email' => $email,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }
}
