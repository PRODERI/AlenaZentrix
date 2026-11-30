<?php

namespace App\Services;

use App\Jobs\ArmarZipPdfAuditoriasJob;
use App\Jobs\ConsultarUbicacionDelContratoJob;
use App\Jobs\GenerarPdfParaZipAuditoriaJob;
use App\Jobs\GenerarZipPdfAuditoriasJob;
use App\Jobs\GenerarZipReportesRevisionMedidoresJob;
use App\Jobs\ReauditarRegistrosJob;
use App\Jobs\RevisarFotosIAJob;
use App\Jobs\SincronizarSurvey123Job;
use App\Models\SurveyRegistro;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Lo que hay en la cola de trabajos (tablas `jobs` y `failed_jobs`) para mostrarlo a cada empresa. La cola es de todas las
 * empresas, así que solo se muestran los trabajos que se pueden asociar a la empresa; los demás (avisos, correos) se cuentan
 * aparte y no se detallan.
 */
class ColaDeTrabajos
{
    public const ESPERANDO = 'esperando';

    public const PROGRAMADO = 'programado';

    public const EN_PROCESO = 'en_proceso';

    /** Máximo de filas que se leen de cada tabla. */
    private const LIMITE_PENDIENTES = 2000;

    private const LIMITE_FALLIDOS = 500;

    /** Nombre legible de cada tipo de trabajo. */
    private const NOMBRES = [
        SincronizarSurvey123Job::class => 'Sincronizar con Survey123',
        RevisarFotosIAJob::class => 'Revisión de fotos con IA',
        ReauditarRegistrosJob::class => 'Volver a auditar registros',
        ConsultarUbicacionDelContratoJob::class => 'Consultar el punto del contrato (GIS)',
        GenerarZipReportesRevisionMedidoresJob::class => 'ZIP de reportes de Revisión de Medidores',
        GenerarZipPdfAuditoriasJob::class => 'ZIP de PDF de auditoría de suspensiones',
        GenerarPdfParaZipAuditoriaJob::class => 'PDF para el ZIP de auditoría',
        ArmarZipPdfAuditoriasJob::class => 'Armar el ZIP de PDF de auditoría',
    ];

    /**
     * @return array{trabajos: Collection<int, array<string, mixed>>, del_sistema: int, leidos: int}
     */
    public function pendientes(string $empresaId): array
    {
        $filas = $this->tabla('jobs')->orderBy('id')->limit(self::LIMITE_PENDIENTES)->get();
        $trabajos = $this->interpretar($filas, 'payload');
        $ahora = CarbonImmutable::now();

        $propios = $trabajos->where('empresa', $empresaId)->map(function (array $trabajo) use ($ahora): array {
            $fila = $trabajo['fila'];
            $disponible = CarbonImmutable::createFromTimestamp((int) $fila->available_at);

            return [
                'id' => $fila->id,
                'nombre' => $trabajo['nombre'],
                'detalle' => $trabajo['detalle'],
                'intentos' => (int) $fila->attempts,
                'estado' => match (true) {
                    $fila->reserved_at !== null => self::EN_PROCESO,
                    $disponible->greaterThan($ahora) => self::PROGRAMADO,
                    default => self::ESPERANDO,
                },
                'creado' => CarbonImmutable::createFromTimestamp((int) $fila->created_at),
                'disponible' => $disponible,
            ];
        })->values();

        return ['trabajos' => $propios, 'del_sistema' => $trabajos->whereNull('empresa')->count(), 'leidos' => $filas->count()];
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function fallidos(string $empresaId): Collection
    {
        $filas = $this->tabla('failed_jobs', true)->orderByDesc('id')->limit(self::LIMITE_FALLIDOS)->get();

        return $this->interpretar($filas, 'payload')->where('empresa', $empresaId)->map(fn (array $trabajo): array => [
            'uuid' => $trabajo['fila']->uuid,
            'nombre' => $trabajo['nombre'],
            'detalle' => $trabajo['detalle'],
            'motivo' => Str::limit(trim((string) Str::before((string) $trabajo['fila']->exception, "\n")), 220),
            'fallo' => CarbonImmutable::parse($trabajo['fila']->failed_at),
        ])->values();
    }

    /** Vuelve a poner en cola un trabajo fallido de la empresa. */
    public function reintentar(string $uuid, string $empresaId): bool
    {
        if (! $this->esDeLaEmpresa($uuid, $empresaId)) {
            return false;
        }

        Artisan::call('queue:retry', ['id' => [$uuid]]);

        return true;
    }

    /** Reintenta todos los fallidos de la empresa y devuelve cuántos. */
    public function reintentarTodos(string $empresaId): int
    {
        $uuids = $this->fallidos($empresaId)->pluck('uuid')->all();

        if ($uuids !== []) {
            Artisan::call('queue:retry', ['id' => $uuids]);
        }

        return count($uuids);
    }

    /** Quita un trabajo de la lista de fallidos de la empresa, sin reintentarlo. */
    public function olvidar(string $uuid, string $empresaId): bool
    {
        if (! $this->esDeLaEmpresa($uuid, $empresaId)) {
            return false;
        }

        return (bool) app('queue.failer')->forget($uuid);
    }

    /**
     * Quita de la lista de fallidos los trabajos indicados que sean de la empresa (null = todos los de la empresa) y devuelve cuántos.
     *
     * @param  array<int, string>|null  $uuids
     */
    public function olvidarVarios(?array $uuids, string $empresaId): int
    {
        $propios = $this->fallidos($empresaId)->pluck('uuid');

        if ($uuids !== null) {
            $propios = $propios->intersect($uuids);
        }

        return $propios->filter(fn (string $uuid): bool => (bool) app('queue.failer')->forget($uuid))->count();
    }

    private function esDeLaEmpresa(string $uuid, string $empresaId): bool
    {
        return $this->fallidos($empresaId)->contains('uuid', $uuid);
    }

    private function tabla(string $nombre, bool $fallidos = false): Builder
    {
        $conexion = $fallidos ? config('queue.failed.database') : config('queue.connections.database.connection');

        return DB::connection($conexion)->table($nombre);
    }

    /**
     * Lee de cada fila el tipo de trabajo y, si se puede, a qué empresa pertenece y un detalle (contrato u orden de trabajo).
     *
     * @param  Collection<int, object>  $filas
     * @return Collection<int, array{fila: object, nombre: string, detalle: ?string, empresa: ?string}>
     */
    private function interpretar(Collection $filas, string $columnaPayload): Collection
    {
        $leidos = $filas->map(function (object $fila) use ($columnaPayload): array {
            $payload = json_decode((string) $fila->{$columnaPayload}, true) ?: [];
            $clase = (string) ($payload['displayName'] ?? $payload['data']['commandName'] ?? '');
            $comando = (string) ($payload['data']['command'] ?? '');

            return ['fila' => $fila, 'clase' => $clase, 'comando' => $comando];
        });

        $registros = $this->registros($leidos->whereIn('clase', [RevisarFotosIAJob::class, GenerarPdfParaZipAuditoriaJob::class])->map(fn (array $l): ?string => $this->propiedad($l['comando'], 'registroId'))->filter()->unique()->all());
        $usuarios = $this->usuarios($leidos->whereIn('clase', [GenerarZipReportesRevisionMedidoresJob::class, GenerarZipPdfAuditoriasJob::class, ArmarZipPdfAuditoriasJob::class])->map(fn (array $l): ?string => $this->propiedad($l['comando'], 'userId'))->filter()->unique()->all());

        return $leidos->map(function (array $l) use ($registros, $usuarios): array {
            $detalle = null;
            $empresa = null;

            switch ($l['clase']) {
                case SincronizarSurvey123Job::class:
                case ReauditarRegistrosJob::class:
                    $empresa = $this->propiedad($l['comando'], 'companyId');
                    break;
                case ConsultarUbicacionDelContratoJob::class:
                    $empresa = $this->propiedad($l['comando'], 'companyId');
                    $contrato = $this->propiedad($l['comando'], 'contrato');
                    $detalle = $contrato === null ? null : "Contrato {$contrato}";
                    break;
                case RevisarFotosIAJob::class:
                case GenerarPdfParaZipAuditoriaJob::class:
                    $registro = $registros[$this->propiedad($l['comando'], 'registroId')] ?? null;
                    $empresa = $registro['company_id'] ?? null;
                    $detalle = isset($registro['orden_trabajo']) ? "OT {$registro['orden_trabajo']}" : null;
                    break;
                case GenerarZipReportesRevisionMedidoresJob::class:
                case GenerarZipPdfAuditoriasJob::class:
                case ArmarZipPdfAuditoriasJob::class:
                    $empresa = $usuarios[$this->propiedad($l['comando'], 'userId')] ?? null;
                    break;
            }

            return [
                'fila' => $l['fila'],
                'nombre' => self::NOMBRES[$l['clase']] ?? ($l['clase'] === '' ? 'Trabajo' : class_basename($l['clase'])),
                'detalle' => $detalle,
                'empresa' => $empresa,
            ];
        });
    }

    /** Valor de una propiedad pública o privada de un trabajo, leída de su texto serializado sin reconstruir el objeto. */
    private function propiedad(string $comando, string $nombre): ?string
    {
        return preg_match('/'.preg_quote($nombre, '/').'";s:\d+:"([^"]*)"/', $comando, $m) === 1 ? $m[1] : null;
    }

    /**
     * @param  array<int, string>  $ids
     * @return array<string, array{company_id: string, orden_trabajo: ?string}>
     */
    private function registros(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return SurveyRegistro::query()->withoutGlobalScopes()->whereIn('id', $ids)->get(['id', 'company_id', 'orden_trabajo'])
            ->mapWithKeys(fn (SurveyRegistro $r): array => [$r->id => ['company_id' => $r->company_id, 'orden_trabajo' => $r->orden_trabajo]])->all();
    }

    /**
     * @param  array<int, string>  $ids
     * @return array<string, ?string> id del usuario => empresa
     */
    private function usuarios(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return User::query()->withoutGlobalScopes()->whereIn('id', $ids)->pluck('company_id', 'id')->all();
    }
}
