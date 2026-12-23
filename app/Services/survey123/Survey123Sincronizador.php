<?php

namespace App\Services\survey123;

use App\Jobs\ConsultarUbicacionDelContratoJob;
use App\Jobs\RevisarFotosIAJob;
use App\Models\AjusteRevisionIA;
use App\Models\Company;
use App\Models\SurveyAdjunto;
use App\Models\SurveyReconexion;
use App\Models\SurveyRegistro;
use App\Models\SurveyRegistroDescartado;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * Copia los registros de Survey123 (y sus fotos) a survey_registros y survey_adjuntos.
 * Es idempotente: cada registro se identifica por su GlobalID y solo se actualiza si cambió en el origen.
 */
class Survey123Sincronizador
{
    /** Si la empresa tiene encendida la revisión automática de fotos con IA (se consulta una vez por corrida). */
    private bool $revisarConIA = false;

    /** @var array<string, bool> si cada empresa tiene el GIS habilitado (se consulta una vez por empresa) */
    private array $gisPorEmpresa = [];

    public function __construct(private readonly Survey123Client $cliente) {}

    /**
     * Con `$forzar` vuelve a escribir y auditar todos los registros aunque no hayan cambiado en el origen (p. ej. tras
     * corregir el mapeo de un campo). No cuenta como una corrección pedida al técnico.
     *
     * @return array{nuevos: int, actualizados: int, sin_cambios: int, fotos: int, errores: int}
     */
    public function sincronizar(string $companyId, ?Carbon $desde = null, bool $conFotos = true, ?callable $progreso = null, bool $forzar = false): array
    {
        $resumen = ['nuevos' => 0, 'actualizados' => 0, 'sin_cambios' => 0, 'fotos' => 0, 'errores' => 0];

        $avisar = function (string $etapa) use (&$resumen, $progreso): void {
            if ($progreso !== null) {
                $progreso($resumen, $etapa);
            }
        };

        $this->revisarConIA = $conFotos && AjusteRevisionIA::de($companyId)->revision_automatica;

        $avisar('Consultando los registros');

        $mapeador = new Survey123Mapeador($this->cliente->metadatos());

        $condiciones = array_filter([
            $desde ? "{$mapeador->campoEdicion()} >= timestamp '{$desde->copy()->utc()->format('Y-m-d H:i:s')}'" : null,
            $mapeador->filtroSoloSuspension(),
        ]);

        $where = $condiciones === [] ? '1=1' : implode(' AND ', $condiciones);

        $lote = [];

        foreach ($this->cliente->registros($where, $mapeador->campoId()) as $feature) {
            $datos = $mapeador->mapear($feature);

            if (! Survey123Mapeador::esDeSuspension($datos)) {
                continue;
            }

            $lote[] = $datos;

            if (count($lote) === 50) {
                $this->procesarLote($lote, $companyId, $conFotos, $resumen, $forzar);
                $avisar('Guardando registros y fotos');
                $lote = [];
            }
        }

        if ($lote !== []) {
            $this->procesarLote($lote, $companyId, $conFotos, $resumen, $forzar);
        }

        $avisar('Consultando las reconexiones');
        $this->sincronizarReconexiones($mapeador, $companyId);

        $avisar('Finalizando');

        return $resumen;
    }

    /**
     * Se piden siempre todas (son pocas y sin fotos): así no se pierde ninguna anterior a la última sincronización.
     * Si el formulario no trae la actividad de reconexión, no hay nada que pedir.
     */
    private function sincronizarReconexiones(Survey123Mapeador $mapeador, string $companyId): void
    {
        $filtro = $mapeador->filtroSoloReconexion();

        if ($filtro === null) {
            return;
        }

        foreach ($this->cliente->registros($filtro, $mapeador->campoId()) as $feature) {
            $datos = $mapeador->mapear($feature);

            if (! Survey123Mapeador::esDeReconexion($datos) || blank($datos['global_id'])) {
                continue;
            }

            SurveyReconexion::query()->withoutGlobalScopes()->updateOrCreate(
                ['company_id' => $companyId, 'global_id' => $datos['global_id']],
                $mapeador->datosDeReconexion($datos),
            );
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $lote
     * @param  array<string, int>  $resumen
     */
    private function procesarLote(array $lote, string $companyId, bool $conFotos, array &$resumen, bool $forzar = false): void
    {
        $adjuntosPorObjeto = $conFotos
            ? $this->cliente->adjuntos(array_column($lote, 'object_id'))
            : [];

        foreach ($lote as $datos) {
            if (blank($datos['global_id'])) {
                $resumen['errores']++;

                continue;
            }

            if (SurveyRegistroDescartado::query()->where('company_id', $companyId)->where('global_id', $datos['global_id'])->exists()) {
                $resumen['sin_cambios']++;

                continue;
            }

            $registro = SurveyRegistro::query()
                ->withoutGlobalScopes()
                ->where('company_id', $companyId)
                ->where('global_id', $datos['global_id'])
                ->first();

            $esNuevo = $registro === null;

            $cambio = $registro === null
                || $registro->editado_en_origen === null
                || ($datos['editado_en_origen'] !== null && $datos['editado_en_origen']->getTimestamp() > $registro->editado_en_origen->getTimestamp());

            if ($registro === null) {
                $registro = SurveyRegistro::query()->create($datos + ['company_id' => $companyId]);
                $resumen['nuevos']++;
            } elseif ($cambio || $forzar) {
                $registro->update($datos);
                $resumen['actualizados']++;
            } else {
                $resumen['sin_cambios']++;
            }

            app(CatalogoDeTecnicos::class)->enlazar($registro);

            $fotosNuevas = 0;

            if ($conFotos) {
                $fotosNuevas = $this->guardarAdjuntos($registro, $adjuntosPorObjeto[$datos['object_id']] ?? [], $resumen);
                $resumen['fotos'] += $fotosNuevas;
            }

            if ($cambio || $forzar || $fotosNuevas > 0 || $registro->auditado_en === null) {
                (new AuditoriaSurveyRegistro)->auditarYGuardar($registro->unsetRelation('adjuntos'));
            }

            if (! $esNuevo && ($cambio || $fotosNuevas > 0)) {
                app(ControlDeCorrecciones::class)->registrarCambio($registro);
            }

            $this->pedirUbicacionDelContrato($registro);

            if ($fotosNuevas > 0 && $this->revisarConIA) {
                RevisarFotosIAJob::dispatch($registro->id);
            }
        }
    }

    /** Si la empresa tiene el GIS y todavía no tenemos el punto del contrato, lo pide en segundo plano. */
    private function pedirUbicacionDelContrato(SurveyRegistro $registro): void
    {
        $contrato = (string) $registro->contrato;

        if (! UbicacionDelContrato::contratoValido($contrato)) {
            return;
        }

        $this->gisPorEmpresa[$registro->company_id] ??= Company::query()->withoutGlobalScopes()->whereKey($registro->company_id)->where('gis_habilitado', true)->exists();

        if ($this->gisPorEmpresa[$registro->company_id] && app(UbicacionDelContrato::class)->vigente($registro->company_id, $contrato) === null) {
            ConsultarUbicacionDelContratoJob::dispatch($registro->company_id, $contrato);
        }
    }

    /**
     * Si la suspensión no se ejecutó solo se copian las fotos de fachada: las demás no se auditan. Si después
     * el registro pasa a ejecutado, la siguiente sincronización copia las que faltan.
     *
     * @param  array<int, array<string, mixed>>  $infos
     * @param  array<string, int>  $resumen
     */
    private function guardarAdjuntos(SurveyRegistro $registro, array $infos, array &$resumen): int
    {
        $guardados = 0;

        foreach ($infos as $info) {
            if ($registro->suspension_ejecutada === false && ($info['keywords'] ?? null) !== 'foto_fachada') {
                continue;
            }

            $existe = SurveyAdjunto::query()
                ->where('survey_registro_id', $registro->id)
                ->where('attachment_id', $info['id'])
                ->exists();

            if ($existe) {
                continue;
            }

            try {
                $contenido = $this->cliente->descargar($registro->object_id, $info['id']);
                $ruta = "survey123/{$registro->company_id}/{$registro->id}/{$info['id']}-{$info['name']}";

                $disco = Storage::disk(config('services.survey123.disco_fotos'));

                // Los discos del proyecto no lanzan excepción al fallar: hay que revisar el resultado.
                if ($disco->put($ruta, $contenido) === false) {
                    throw new RuntimeException("No se pudo guardar la foto {$info['name']} en el almacenamiento.");
                }

                SurveyAdjunto::query()->create([
                    'survey_registro_id' => $registro->id,
                    'attachment_id' => $info['id'],
                    'global_id' => $info['globalId'] ?? null,
                    'campo' => $info['keywords'] ?? null,
                    'nombre' => $info['name'],
                    'content_type' => $info['contentType'] ?? null,
                    'tamano' => $info['size'] ?? strlen($contenido),
                    'ruta' => $ruta,
                    'hash' => sha1($contenido),
                    'huella' => HuellaDeFoto::calcular($contenido),
                ]);

                $guardados++;
            } catch (Throwable $e) {
                $resumen['errores']++;
                Log::warning('Survey123: no se pudo copiar un adjunto.', [
                    'registro' => $registro->id,
                    'adjunto' => $info['id'],
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $guardados;
    }
}
