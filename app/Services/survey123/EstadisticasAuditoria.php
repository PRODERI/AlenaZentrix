<?php

namespace App\Services\survey123;

use App\Enums\ConclusionAuditoria;
use App\Enums\EstadoOrden;
use App\Enums\EstadoSurveyRegistro;
use App\Enums\ResultadoComparacion;
use App\Enums\TipoServicio;
use App\Exports\SurveyAuditoria\FiltrosSurveyExportacion;
use App\Exports\SurveyAuditoria\HojaResumenExport;
use App\Exports\SurveyAuditoria\HojaVisitasExport;
use App\Models\AjusteAuditoria;
use App\Models\OrdenJob;
use App\Models\RevisionFotosIA;
use App\Models\SurveyRegistro;
use App\Services\coordinador\AsignarAuditoriaSurveyService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Cifras del dashboard de la auditoría de suspensiones, calculadas con consultas agregadas
 * sobre los mismos filtros que usa la exportación a Excel (nunca se cargan los registros en memoria).
 */
class EstadisticasAuditoria
{
    /** Nombre con que se muestran los registros cuyo técnico aún no tiene contratista. */
    public const SIN_CONTRATISTA = 'Sin contratista';

    /** Nombre de los registros cuyo contrato no está en contrato_municipio. */
    public const SIN_MUNICIPIO = 'Sin municipio';

    /** Con menos visitas con resultado no se califica el riesgo del técnico: la proporción engaña. */
    public const VISITAS_MINIMAS_PARA_RIESGO = 5;

    public const RIESGO_ALTO = 'Alto';

    public const RIESGO_MEDIO = 'Medio';

    public const RIESGO_BAJO = 'Bajo';

    public const RIESGO_SIN_MUESTRA = 'Sin muestra suficiente';

    /** Por encima de estos días no se rellenan los días sin registros en la serie. */
    private const DIAS_MAXIMOS_SIN_HUECOS = 92;

    /**
     * @return array<string, mixed>
     */
    public function calcular(FiltrosSurveyExportacion $filtros): array
    {
        $base = fn (): Builder => $filtros->query()->reorder()->setEagerLoads([]);
        $plano = fn () => $base()->toBase();

        $totales = $plano()->selectRaw(
            'count(*) as total,
            sum(case when total_errores > 0 then 1 else 0 end) as con_errores,
            sum(case when total_alertas > 0 then 1 else 0 end) as con_alertas,
            sum(case when auditado_en is not null and total_errores = 0 and total_alertas = 0 then 1 else 0 end) as limpios,
            sum(case when auditado_en is null then 1 else 0 end) as sin_auditar,
            sum(case when estado = ? then 1 else 0 end) as pendientes,
            sum(case when estado = ? then 1 else 0 end) as asignados,
            sum(case when suspension_ejecutada = 1 then 1 else 0 end) as ejecutadas',
            [EstadoSurveyRegistro::Pendiente->value, EstadoSurveyRegistro::Asignado->value]
        )->first();

        $total = (int) $totales->total;
        $porcentaje = fn (int $parte): float => $total > 0 ? round($parte * 100 / $total, 1) : 0.0;

        $decisiones = [];

        foreach (ConclusionAuditoria::cases() as $caso) {
            $decisiones[$caso->value] = $base()->whereHas('ultimaDecision', fn (Builder $q) => $q->where('conclusion', $caso->value))->count();
        }

        $conCorrecciones = fn (): Builder => $base()->whereHas('ultimaDecision', fn (Builder $q) => $q->where('conclusion', ConclusionAuditoria::AprobadaConCorrecciones->value));
        $ejecutadas = fn (): Builder => $base()->where('survey_registros.suspension_ejecutada', true);
        $escritorio = ['revisables' => (int) $totales->ejecutadas];

        foreach (ConclusionAuditoria::cases() as $caso) {
            $escritorio[$caso->value] = $ejecutadas()->whereHas('ultimaDecision', fn (Builder $q) => $q->where('conclusion', $caso->value))->count();
        }

        $ejecutadasConCorrecciones = fn (): Builder => $ejecutadas()->whereHas('ultimaDecision', fn (Builder $q) => $q->where('conclusion', ConclusionAuditoria::AprobadaConCorrecciones->value));
        $escritorio['correcciones_pendientes'] = $ejecutadasConCorrecciones()->whereNull('survey_registros.correccion_recibida_en')->count();
        $escritorio['correcciones_recibidas'] = $ejecutadasConCorrecciones()->whereNotNull('survey_registros.correccion_recibida_en')->count();

        $conRevision = $base()->whereHas('revisionesIA')->count();
        $conObservaciones = $base()->whereHas('ultimaRevisionIA', fn (Builder $q) => $q->where('con_observaciones', true))->count();
        $sinObservaciones = $base()->whereHas('ultimaRevisionIA', fn (Builder $q) => $q->where('con_observaciones', false))->count();

        return [
            'total' => $total,
            'con_errores' => (int) $totales->con_errores,
            'con_alertas' => (int) $totales->con_alertas,
            'limpios' => (int) $totales->limpios,
            'sin_auditar' => (int) $totales->sin_auditar,
            'pct_errores' => $porcentaje((int) $totales->con_errores),
            'pct_alertas' => $porcentaje((int) $totales->con_alertas),
            'pct_limpios' => $porcentaje((int) $totales->limpios),
            'pendientes' => (int) $totales->pendientes,
            'asignados' => (int) $totales->asignados,
            'ejecutadas' => (int) $totales->ejecutadas,
            'no_ejecutadas' => $total - (int) $totales->ejecutadas,
            'decisiones' => $decisiones + ['sin_decision' => $base()->whereDoesntHave('decisiones')->count()],
            'correcciones_pendientes' => $conCorrecciones()->whereNull('survey_registros.correccion_recibida_en')->count(),
            'correcciones_recibidas' => $conCorrecciones()->whereNotNull('survey_registros.correccion_recibida_en')->count(),
            /** La revisión en escritorio solo se hace a las suspensiones ejecutadas: estas cifras ignoran las no ejecutadas. */
            'escritorio' => $escritorio,
            'ia' => [
                'sin_revisar' => $total - $conRevision,
                'con_observaciones' => $conObservaciones,
                'sin_observaciones' => $sinObservaciones,
                'de_acuerdo' => $base()->whereHas('ultimaRevisionIA', fn (Builder $q) => $q->where('evaluacion', RevisionFotosIA::DE_ACUERDO))->count(),
                'en_desacuerdo' => $base()->whereHas('ultimaRevisionIA', fn (Builder $q) => $q->where('evaluacion', RevisionFotosIA::EN_DESACUERDO))->count(),
            ],
            'por_dia' => $this->porDia($plano(), $filtros),
            'por_estado' => [
                EstadoSurveyRegistro::Pendiente->value => (int) $totales->pendientes,
                EstadoSurveyRegistro::Asignado->value => (int) $totales->asignados,
            ],
            'por_metodo' => $this->conteo($plano(), 'metodo_suspension'),
            'motivos' => $this->conteo($plano()->where('suspension_ejecutada', false), 'motivo_no_ejecucion'),
            'reglas' => $this->reglas($base()),
            'tecnicos' => $this->conRiesgo($this->tecnicos($plano()), $base()),
            'contratistas' => $this->contratistas($plano()),
            'municipios' => $this->municipios($plano()),
            'campo' => $this->campo($base()),
        ];
    }

    /**
     * Órdenes de auditoría de campo de los registros filtrados: solo las de servicio «Auditoría de Campo» con proceso y
     * origen «Auditoría de Suspensiones», que son las que nacen al asignar un registro a campo. Trae el resultado
     * preliminar de la orden, la comparación del último reporte y el técnico de la empresa que hizo la visita.
     *
     * @param  Builder<SurveyRegistro>  $registros
     * @return array{ordenes: int, visitadas: int, por_estado: array<string, int>, preliminar: array<string, int>, comparacion: array<string, int>, auditores: array<int, array{auditor: string, asignadas: int, visitadas: int, pct_efectividad: float}>}
     */
    private function campo(Builder $registros): array
    {
        $visitas = $this->ordenesDeCampo($registros)
            ->map(fn ($fila): array => [
                'personal' => $fila->personals_id,
                'auditor' => trim($fila->nombres.' '.$fila->apellidos) ?: 'Sin asignar',
                'contratista' => $fila->contratista ?? self::SIN_CONTRATISTA,
                'estado' => (string) $fila->estado,
                'preliminar' => in_array($fila->resultado, ['positivo', 'negativo', 'no_concluyente'], true) ? $fila->resultado : 'pendiente',
                'comparacion' => ResultadoComparacion::tryFrom((string) $fila->comparacion)?->value ?? 'sin_resultado',
                'visitada' => $fila->visitado_en !== null,
            ]);

        $contar = fn (string $campo, array $claves): array => collect($claves)->mapWithKeys(fn (string $clave) => [$clave => $visitas->where($campo, $clave)->count()])->all();

        return [
            'ordenes' => $visitas->count(),
            'visitadas' => $visitas->where('visitada', true)->count(),
            'por_estado' => $contar('estado', array_column(EstadoOrden::cases(), 'value')),
            'preliminar' => $contar('preliminar', ['positivo', 'negativo', 'no_concluyente', 'pendiente']),
            'comparacion' => $contar('comparacion', [...array_column(ResultadoComparacion::cases(), 'value'), 'sin_resultado']),
            'auditores' => $this->auditores($visitas),
            'contratistas' => $this->contratistasEnCampo($visitas),
        ];
    }

    /**
     * Órdenes de campo de los registros filtrados, con el técnico y el contrato de la suspensión que verifican.
     *
     * @param  Builder<SurveyRegistro>  $registros
     * @return Collection<int, object>
     */
    private function ordenesDeCampo(Builder $registros): Collection
    {
        $ids = $registros->select('survey_registros.id');
        $catalogo = AsignarAuditoriaSurveyService::NOMBRE_EN_CATALOGOS;
        $ultimoReporte = fn (string $columna): string => "(select r.{$columna} from reportes r where r.orden_job_id = orden_jobs.id order by r.created_at desc, r.id desc limit 1)";

        return OrdenJob::query()->withoutGlobalScopes()->toBase()
            ->join('procesos', 'procesos.id', '=', 'orden_jobs.proceso_id')
            ->join('origenes_informacion', 'origenes_informacion.id', '=', 'orden_jobs.origen_informacion_id')
            ->leftJoin('personals', 'personals.id', '=', 'orden_jobs.personals_id')
            ->leftJoin('survey_registros as sr', 'sr.id', '=', 'orden_jobs.survey_registro_id')
            ->leftJoin('contratistas', 'contratistas.id', '=', 'sr.contratista_id')
            ->whereIn('orden_jobs.survey_registro_id', $ids)
            ->where('orden_jobs.tipo_servicio', TipoServicio::AuditoriaCampo->value)
            ->where('procesos.nombre', $catalogo)
            ->where('origenes_informacion.nombre', $catalogo)
            ->orderBy('orden_jobs.created_at')->orderBy('orden_jobs.id')
            ->selectRaw("orden_jobs.estado, orden_jobs.resultado, orden_jobs.personals_id, orden_jobs.survey_registro_id, sr.tecnico, personals.nombres, personals.apellidos, contratistas.nombre as contratista,
                {$ultimoReporte('resultado_comparacion')} as comparacion, {$ultimoReporte('created_at')} as visitado_en")
            ->get();
    }

    /**
     * Agrega a cada técnico lo que salió en campo sobre sus suspensiones: proporción de positivas (con hallazgo)
     * entre las positivas y negativas. De cada registro vale la orden más reciente; no cuentan las visitas a un
     * contrato que ya se había reconectado, porque el hallazgo no sería del técnico.
     *
     * @param  array<int, array<string, mixed>>  $tecnicos
     * @param  Builder<SurveyRegistro>  $registros
     * @return array<int, array<string, mixed>>
     */
    private function conRiesgo(array $tecnicos, Builder $registros): array
    {
        $conResultado = $this->ordenesDeCampo($registros)
            ->keyBy('survey_registro_id')
            ->filter(fn (object $orden): bool => in_array($orden->resultado, [SurveyRegistro::CAMPO_POSITIVO, SurveyRegistro::CAMPO_NEGATIVO], true));

        $reconectados = SurveyRegistro::query()->withoutGlobalScopes()
            ->select('survey_registros.id')
            ->conReconexion()
            ->whereIn('survey_registros.id', $conResultado->keys()->all())
            ->get()
            ->pluck('reconectado_en', 'id')
            ->filter();

        $porTecnico = $conResultado
            ->reject(fn (object $orden, string $registro): bool => $reconectados->has($registro)
                && ($orden->visitado_en === null || $reconectados[$registro]->lte($orden->visitado_en)))
            ->groupBy(fn (object $orden): string => $orden->tecnico ?: '(sin técnico)');

        return array_map(function (array $fila) use ($porTecnico): array {
            $ordenes = $porTecnico->get($fila['tecnico'], collect());
            $visitas = $ordenes->count();
            $positivas = $ordenes->where('resultado', SurveyRegistro::CAMPO_POSITIVO)->count();
            $porcentaje = $visitas > 0 ? round($positivas * 100 / $visitas, 1) : 0.0;
            $suficiente = $visitas >= self::VISITAS_MINIMAS_PARA_RIESGO;

            return $fila + [
                'visitas' => $visitas,
                'positivas' => $positivas,
                'pct_positivas' => $porcentaje,
                'riesgo' => match (true) {
                    ! $suficiente => self::RIESGO_SIN_MUESTRA,
                    $porcentaje > 50 => self::RIESGO_ALTO,
                    $porcentaje >= 10 => self::RIESGO_MEDIO,
                    default => self::RIESGO_BAJO,
                },
                /** Para ordenar: los que no tienen muestra quedan por debajo de cualquier calificado. */
                'riesgo_orden' => $suficiente ? $porcentaje : -1.0,
            ];
        }, $tecnicos);
    }

    /**
     * Técnicos de la empresa que hacen las visitas de campo, con su efectividad: órdenes visitadas (con reporte) ÷ asignadas.
     * La conformidad no se mide aquí porque habla de lo que reportó el contratista, no del trabajo de nuestro técnico.
     *
     * @param  Collection<int, array<string, mixed>>  $visitas
     * @return array<int, array{auditor: string, asignadas: int, visitadas: int, pct_efectividad: float}>
     */
    private function auditores(Collection $visitas): array
    {
        return $visitas->groupBy(fn (array $visita): string => (string) $visita['personal'])
            ->map(function (Collection $ordenes): array {
                $visitadas = $ordenes->where('visitada', true)->count();

                return [
                    'auditor' => $ordenes->first()['auditor'],
                    'asignadas' => $ordenes->count(),
                    'visitadas' => $visitadas,
                    'pct_efectividad' => round($visitadas * 100 / $ordenes->count(), 1),
                ];
            })
            ->sortBy([['asignadas', 'desc'], ['auditor', 'asc']])
            ->values()->all();
    }

    /**
     * Registros por día de registro (hora de Colombia, que es la de la base).
     *
     * @return array<int, array{fecha: string, total: int}>
     */
    private function porDia($consulta, FiltrosSurveyExportacion $filtros): array
    {
        $porFecha = $consulta->selectRaw('date(survey_registros.fecha_registro) as dia, count(*) as total')
            ->whereNotNull('survey_registros.fecha_registro')
            ->groupBy('dia')->orderBy('dia')->pluck('total', 'dia')->map(fn ($n) => (int) $n)->all();

        $desde = $filtros->desde?->copy()->startOfDay();
        $hasta = $filtros->hasta?->copy()->startOfDay();

        if ($desde === null || $hasta === null || $desde->gt($hasta) || $desde->diffInDays($hasta) > self::DIAS_MAXIMOS_SIN_HUECOS) {
            return collect($porFecha)->map(fn (int $total, string $fecha): array => ['fecha' => (string) $fecha, 'total' => $total])->values()->all();
        }

        $serie = [];

        for ($dia = $desde->copy(); $dia->lte($hasta); $dia->addDay()) {
            $fecha = $dia->format('Y-m-d');
            $serie[] = ['fecha' => $fecha, 'total' => $porFecha[$fecha] ?? 0];
        }

        return $serie;
    }

    /**
     * @return array<string, int> valor => registros, de mayor a menor (los vacíos no cuentan)
     */
    private function conteo($consulta, string $columna): array
    {
        return $consulta->whereNotNull($columna)->where($columna, '!=', '')
            ->selectRaw("{$columna} as clave, count(*) as total")
            ->groupBy($columna)->orderByDesc('total')->orderBy($columna)
            ->pluck('total', 'clave')->map(fn ($n) => (int) $n)->all();
    }

    /**
     * Hallazgos por regla, con errores y alertas por separado.
     *
     * @param  Builder<SurveyRegistro>  $registros
     * @return array<int, array{regla: string, nombre: string, errores: int, alertas: int, total: int}>
     */
    private function reglas(Builder $registros): array
    {
        $resumen = new HojaResumenExport($registros, new HojaVisitasExport($registros));
        $porRegla = [];

        foreach ($resumen->reglasConMasHallazgos(PHP_INT_MAX) as [$regla, $severidad, $hallazgos]) {
            $porRegla[$regla] ??= ['regla' => $regla, 'nombre' => $this->nombreDeRegla($regla), 'errores' => 0, 'alertas' => 0, 'total' => 0];
            $porRegla[$regla][$severidad === 'Error' ? 'errores' : 'alertas'] += $hallazgos;
            $porRegla[$regla]['total'] += $hallazgos;
        }

        usort($porRegla, fn (array $a, array $b): int => [$b['total'], $a['nombre']] <=> [$a['total'], $b['nombre']]);

        return $porRegla;
    }

    private function nombreDeRegla(string $regla): string
    {
        return AjusteAuditoria::nombre($regla);
    }

    /**
     * Ejecutadas y no ejecutadas según el municipio del contrato, de más a menos registros y con lo que no cruza al final.
     *
     * @return array<int, array{municipio: string, registros: int, ejecutadas: int, no_ejecutadas: int, pct_efectividad: float}>
     */
    private function municipios($consulta): array
    {
        return $consulta->leftJoin('contrato_municipio', 'contrato_municipio.contrato', '=', 'survey_registros.contrato')
            ->selectRaw('contrato_municipio.municipio as municipio, count(*) as total,
                sum(case when survey_registros.suspension_ejecutada = 1 then 1 else 0 end) as ejecutadas')
            ->groupBy('contrato_municipio.municipio')
            ->get()
            ->map(fn ($fila): array => [
                'municipio' => $fila->municipio ?: self::SIN_MUNICIPIO,
                'registros' => (int) $fila->total,
                'ejecutadas' => (int) $fila->ejecutadas,
                'no_ejecutadas' => (int) $fila->total - (int) $fila->ejecutadas,
                'pct_efectividad' => round((int) $fila->ejecutadas * 100 / max(1, (int) $fila->total), 1),
            ])
            ->sortBy([fn (array $a, array $b): int => [$a['municipio'] === self::SIN_MUNICIPIO, $b['registros'], $a['municipio']] <=> [$b['municipio'] === self::SIN_MUNICIPIO, $a['registros'], $b['municipio']]])
            ->values()->all();
    }

    /**
     * Rendimiento por contratista, con la contratista que quedó en cada registro. La efectividad es ejecutadas ÷
     * registros; la revisión en escritorio solo cuenta las ejecutadas, con la última decisión de cada una.
     *
     * @return array<int, array{contratista: string, tecnicos: int, registros: int, ejecutadas: int, no_ejecutadas: int, con_errores: int, con_alertas: int, revisadas: int, aprobadas: int, con_correcciones: int, no_aprobadas: int, pct_efectividad: float, pct_errores: float, pct_alertas: float, pct_aprobadas: float, pct_no_aprobadas: float}>
     */
    private function contratistas($consulta): array
    {
        $conclusion = '(select d.conclusion from decisiones_auditoria d where d.survey_registro_id = survey_registros.id order by d.ronda desc limit 1)';
        $aprobadas = "'".ConclusionAuditoria::Aprobada->value."', '".ConclusionAuditoria::AprobadaTrasCorreccion->value."'";

        return $consulta->leftJoin('contratistas', 'contratistas.id', '=', 'survey_registros.contratista_id')
            ->selectRaw(
                "contratistas.nombre as contratista, count(distinct survey_registros.tecnico) as tecnicos, count(*) as total,
                sum(case when survey_registros.suspension_ejecutada = 1 then 1 else 0 end) as ejecutadas,
                sum(case when survey_registros.total_errores > 0 then 1 else 0 end) as con_errores,
                sum(case when survey_registros.total_alertas > 0 then 1 else 0 end) as con_alertas,
                sum(case when survey_registros.suspension_ejecutada = 1 and {$conclusion} is not null then 1 else 0 end) as revisadas,
                sum(case when survey_registros.suspension_ejecutada = 1 and {$conclusion} in ({$aprobadas}) then 1 else 0 end) as aprobadas,
                sum(case when survey_registros.suspension_ejecutada = 1 and {$conclusion} = ? then 1 else 0 end) as con_correcciones,
                sum(case when survey_registros.suspension_ejecutada = 1 and {$conclusion} = ? then 1 else 0 end) as no_aprobadas",
                [ConclusionAuditoria::AprobadaConCorrecciones->value, ConclusionAuditoria::NoAprobada->value]
            )
            ->groupBy('survey_registros.contratista_id', 'contratistas.nombre')
            ->get()
            ->map(function ($fila): array {
                $total = (int) $fila->total;
                $revisadas = (int) $fila->revisadas;
                $sobre = fn (int $parte, int $de): float => $de > 0 ? round($parte * 100 / $de, 1) : 0.0;

                return [
                    'contratista' => $fila->contratista ?? self::SIN_CONTRATISTA,
                    'tecnicos' => (int) $fila->tecnicos,
                    'registros' => $total,
                    'ejecutadas' => (int) $fila->ejecutadas,
                    'no_ejecutadas' => $total - (int) $fila->ejecutadas,
                    'con_errores' => (int) $fila->con_errores,
                    'con_alertas' => (int) $fila->con_alertas,
                    'revisadas' => $revisadas,
                    'aprobadas' => (int) $fila->aprobadas,
                    'con_correcciones' => (int) $fila->con_correcciones,
                    'no_aprobadas' => (int) $fila->no_aprobadas,
                    'pct_efectividad' => $sobre((int) $fila->ejecutadas, $total),
                    'pct_errores' => $sobre((int) $fila->con_errores, $total),
                    'pct_alertas' => $sobre((int) $fila->con_alertas, $total),
                    'pct_aprobadas' => $sobre((int) $fila->aprobadas, $revisadas),
                    'pct_no_aprobadas' => $sobre((int) $fila->no_aprobadas, $revisadas),
                ];
            })
            ->sortBy([fn (array $a, array $b): int => [$a['contratista'] === self::SIN_CONTRATISTA, $b['registros'], $a['contratista']] <=> [$b['contratista'] === self::SIN_CONTRATISTA, $a['registros'], $b['contratista']]])
            ->values()->all();
    }

    /**
     * Lo que encontró el auditor en el predio, por contratista: aquí la no conformidad sí aplica, porque mide si lo
     * que reportó la contratista coincide con lo que hay en campo.
     *
     * @param  Collection<int, array<string, mixed>>  $visitas
     * @return array<int, array{contratista: string, enviadas: int, visitadas: int, conformes: int, no_conformes: int, pct_no_conformes: float}>
     */
    private function contratistasEnCampo(Collection $visitas): array
    {
        return $visitas->groupBy('contratista')
            ->map(function (Collection $ordenes, string $contratista): array {
                $visitadas = $ordenes->where('visitada', true)->count();
                $noConformes = $ordenes->where('comparacion', ResultadoComparacion::NoConforme->value)->count();

                return [
                    'contratista' => $contratista,
                    'enviadas' => $ordenes->count(),
                    'visitadas' => $visitadas,
                    'conformes' => $ordenes->where('comparacion', ResultadoComparacion::Conforme->value)->count(),
                    'no_conformes' => $noConformes,
                    'pct_no_conformes' => $visitadas > 0 ? round($noConformes * 100 / $visitadas, 1) : 0.0,
                ];
            })
            ->sortBy([fn (array $a, array $b): int => [$a['contratista'] === self::SIN_CONTRATISTA, $b['enviadas'], $a['contratista']] <=> [$b['contratista'] === self::SIN_CONTRATISTA, $a['enviadas'], $b['contratista']]])
            ->values()->all();
    }

    /**
     * La efectividad es el porcentaje de registros en los que el técnico sí ejecutó la suspensión.
     *
     * @return array<int, array{tecnico: string, contratista: string, registros: int, con_errores: int, con_alertas: int, ejecutadas: int, no_ejecutadas: int, pct_errores: float, pct_alertas: float, pct_efectividad: float}>
     */
    private function tecnicos($consulta): array
    {
        return $consulta->selectRaw(
            'tecnico, max(contratistas.nombre) as contratista, count(*) as total,
            sum(case when total_errores > 0 then 1 else 0 end) as con_errores,
            sum(case when total_alertas > 0 then 1 else 0 end) as con_alertas,
            sum(case when suspension_ejecutada = 1 then 0 else 1 end) as no_ejecutadas'
        )->leftJoin('contratistas', 'contratistas.id', '=', 'survey_registros.contratista_id')
            ->groupBy('tecnico')->orderByDesc('total')->orderBy('tecnico')->get()
            ->map(fn ($fila): array => [
                'tecnico' => $fila->tecnico ?: '(sin técnico)',
                'contratista' => $fila->contratista ?? self::SIN_CONTRATISTA,
                'registros' => (int) $fila->total,
                'con_errores' => (int) $fila->con_errores,
                'con_alertas' => (int) $fila->con_alertas,
                'ejecutadas' => (int) $fila->total - (int) $fila->no_ejecutadas,
                'no_ejecutadas' => (int) $fila->no_ejecutadas,
                'pct_errores' => round((int) $fila->con_errores * 100 / max(1, (int) $fila->total), 1),
                'pct_alertas' => round((int) $fila->con_alertas * 100 / max(1, (int) $fila->total), 1),
                'pct_efectividad' => round(((int) $fila->total - (int) $fila->no_ejecutadas) * 100 / max(1, (int) $fila->total), 1),
            ])->all();
    }
}
