<?php

namespace App\Models;

use App\Enums\EstadoOrden;
use App\Enums\EstadoSurveyRegistro;
use App\Enums\TipoServicio;
use App\Models\Scopes\CompanyScope;
use App\Services\TenantService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * Suspensión reportada por un técnico en Survey123, a la espera de ser auditada en campo.
 */
class SurveyRegistro extends Model
{
    use HasFactory;
    use HasUuids;

    protected $table = 'survey_registros';

    public const CAMPO_POSITIVO = 'positivo';

    public const CAMPO_NEGATIVO = 'negativo';

    public const CAMPO_NO_CONCLUYENTE = 'no_concluyente';

    public const CAMPO_PENDIENTE = 'pendiente';

    public const CAMPO_CANCELADA = 'cancelada';

    public const CAMPO_SIN_VISITA = 'sin_visita';

    /** Resultado preliminar de la visita de campo, con su texto para pantalla y Excel. */
    public const RESULTADOS_CAMPO = [
        self::CAMPO_POSITIVO => 'Positivo',
        self::CAMPO_NEGATIVO => 'Negativo',
        self::CAMPO_NO_CONCLUYENTE => 'No concluyente',
        self::CAMPO_PENDIENTE => 'Visita pendiente',
        self::CAMPO_CANCELADA => 'Visita cancelada',
        self::CAMPO_SIN_VISITA => 'Sin asignar a campo',
    ];

    /** Valor del filtro y texto para los contratos que no están en contrato_municipio. */
    public const SIN_MUNICIPIO = 'Sin municipio';

    public const RECONECTADO = 'reconectado';

    public const INTENTO_RECONEXION = 'intento';

    public const SIN_RECONEXION = 'sin_reconexion';

    /** Si el contrato se reconectó después de esta suspensión. */
    public const ESTADOS_RECONEXION = [
        self::RECONECTADO => 'Reconectado',
        self::INTENTO_RECONEXION => 'Intento de reconexión',
        self::SIN_RECONEXION => 'Sin reconexión',
    ];

    /** @var array<string, string> */
    public const METODOS = [
        'sonda_ips' => 'Sonda (Dispositivo IPS)',
        'sonda_cts' => 'Sonda (Dispositivo CTS)',
        'taponamiento_acometida' => 'Taponamiento de acometida',
        'taponamiento_multifamiliar' => 'Taponamiento Multifamiliar',
    ];

    /** @var array<string, string> */
    public const MOTIVOS = [
        'no_ubico_direccion' => 'No se ubicó la dirección',
        'predio_cerrado' => 'Predio cerrado o desocupado',
        'usuario_impide' => 'El usuario impide el procedimiento',
        'riesgo_sitio' => 'Riesgo en sitio (perro, altura, etc.)',
        'redes_terraza' => 'Redes por terraza',
        'usuario_taponado' => 'Se encontró el usuario taponado en campo',
    ];

    protected $fillable = [
        'company_id',
        'object_id',
        'global_id',
        'fecha_registro',
        'tecnico',
        'tecnico_survey_id',
        'contratista_id',
        'contrato',
        'orden_trabajo',
        'categoria',
        'serie_medidor',
        'lectura_medidor',
        'actividad',
        'suspension_ejecutada',
        'metodo_suspension',
        'serie_sonda',
        'serie_caps',
        'motivo_no_ejecucion',
        'justificacion',
        'latitud',
        'longitud',
        'creado_en_origen',
        'editado_en_origen',
        'payload',
        'estado',
    ];

    protected $casts = [
        'fecha_registro' => 'datetime',
        'creado_en_origen' => 'datetime',
        'editado_en_origen' => 'datetime',
        'suspension_ejecutada' => 'boolean',
        'payload' => 'array',
        'hallazgos' => 'array',
        'auditado_en' => 'datetime',
        'correccion_recibida_en' => 'datetime',
        'estado' => EstadoSurveyRegistro::class,
    ];

    protected static function booted(): void
    {
        static::addGlobalScope(new CompanyScope);

        static::creating(function (self $model): void {
            if (empty($model->company_id)) {
                $model->company_id = app(TenantService::class)->id();
            }
        });
    }

    /**
     * Reconexiones que corresponden a cada suspensión de la consulta externa: mismo contrato, posteriores a ella
     * y anteriores a la siguiente suspensión ejecutada del contrato (esas ya son de la siguiente).
     *
     * @return Builder<SurveyReconexion>
     */
    private static function reconexionesDelCiclo(): Builder
    {
        return SurveyReconexion::query()
            ->withoutGlobalScopes()
            ->whereColumn('survey_reconexiones.company_id', 'survey_registros.company_id')
            ->whereColumn('survey_reconexiones.contrato', 'survey_registros.contrato')
            ->whereColumn('survey_reconexiones.fecha_registro', '>', 'survey_registros.fecha_registro')
            ->whereNotExists(fn (QueryBuilder $q) => $q->from('survey_registros as siguiente')
                ->whereColumn('siguiente.company_id', 'survey_registros.company_id')
                ->whereColumn('siguiente.contrato', 'survey_registros.contrato')
                ->whereColumn('siguiente.fecha_registro', '>', 'survey_registros.fecha_registro')
                ->whereColumn('siguiente.fecha_registro', '<=', 'survey_reconexiones.fecha_registro')
                ->where(fn (QueryBuilder $q) => $q->where('siguiente.suspension_ejecutada', true)->orWhereNull('siguiente.suspension_ejecutada')));
    }

    /**
     * Agrega `reconectado_en` e `intento_reconexion_en` sin consultar fila a fila.
     *
     * @param  Builder<SurveyRegistro>  $query
     */
    public function scopeConReconexion(Builder $query): void
    {
        $query->addSelect([
            'reconectado_en' => self::reconexionesDelCiclo()->where('ejecutada', true)->selectRaw('min(survey_reconexiones.fecha_registro)'),
            'intento_reconexion_en' => self::reconexionesDelCiclo()->selectRaw('max(survey_reconexiones.fecha_registro)'),
        ])->withCasts(['reconectado_en' => 'datetime', 'intento_reconexion_en' => 'datetime']);
    }

    /**
     * @param  Builder<SurveyRegistro>  $query
     * @return Builder<SurveyRegistro>
     */
    public static function filtrarPorReconexion(Builder $query, string $estado): Builder
    {
        $ejecutada = self::reconexionesDelCiclo()->where('ejecutada', true);

        return match ($estado) {
            self::RECONECTADO => $query->whereExists($ejecutada),
            self::INTENTO_RECONEXION => $query->whereExists(self::reconexionesDelCiclo())->whereNotExists($ejecutada),
            self::SIN_RECONEXION => $query->whereNotExists(self::reconexionesDelCiclo()),
            default => $query,
        };
    }

    /** Requiere haber cargado el registro con `conReconexion()`; si no, lo consulta. */
    public function estadoDeReconexion(): string
    {
        if (! array_key_exists('reconectado_en', $this->attributes)) {
            $cargado = self::query()->withoutGlobalScopes()->conReconexion()->find($this->getKey());

            $this->mergeCasts(['reconectado_en' => 'datetime', 'intento_reconexion_en' => 'datetime']);
            $this->attributes['reconectado_en'] = $cargado?->getRawOriginal('reconectado_en');
            $this->attributes['intento_reconexion_en'] = $cargado?->getRawOriginal('intento_reconexion_en');
            $this->syncOriginalAttributes(['reconectado_en', 'intento_reconexion_en']);
        }

        return match (true) {
            $this->reconectado_en !== null => self::RECONECTADO,
            $this->intento_reconexion_en !== null => self::INTENTO_RECONEXION,
            default => self::SIN_RECONEXION,
        };
    }

    /** Texto para pantalla y Excel, con la fecha cuando hubo reconexión o intento. */
    public function textoDeReconexion(): string
    {
        $estado = $this->estadoDeReconexion();
        $fecha = match ($estado) {
            self::RECONECTADO => $this->reconectado_en,
            self::INTENTO_RECONEXION => $this->intento_reconexion_en,
            default => null,
        };

        return trim(self::ESTADOS_RECONEXION[$estado].' '.$fecha?->format('d/m/Y h:i a'));
    }

    /**
     * Agrega `municipio` según el contrato, sin consultar fila a fila.
     *
     * @param  Builder<SurveyRegistro>  $query
     */
    public function scopeConMunicipio(Builder $query): void
    {
        $query->addSelect(['municipio' => self::municipioDelContrato()->select('contrato_municipio.municipio')->limit(1)]);
    }

    /**
     * @param  Builder<SurveyRegistro>  $query
     * @param  string  $municipio  nombre del municipio, o SIN_MUNICIPIO para los contratos que no cruzan
     * @return Builder<SurveyRegistro>
     */
    public static function filtrarPorMunicipio(Builder $query, string $municipio): Builder
    {
        return $municipio === self::SIN_MUNICIPIO
            ? $query->whereNotExists(self::municipioDelContrato()->whereNotNull('contrato_municipio.municipio'))
            : $query->whereExists(self::municipioDelContrato()->where('contrato_municipio.municipio', $municipio));
    }

    private static function municipioDelContrato(): QueryBuilder
    {
        return DB::table('contrato_municipio')->whereColumn('contrato_municipio.contrato', 'survey_registros.contrato');
    }

    /** @return BelongsTo<TecnicoSurvey, $this> */
    public function tecnicoSurvey(): BelongsTo
    {
        return $this->belongsTo(TecnicoSurvey::class, 'tecnico_survey_id')->withoutGlobalScopes();
    }

    /**
     * Contratista del técnico cuando llegó el registro (o la corregida después).
     *
     * @return BelongsTo<Contratista, $this>
     */
    public function contratista(): BelongsTo
    {
        return $this->belongsTo(Contratista::class, 'contratista_id')->withoutGlobalScopes();
    }

    /** @return HasMany<SurveyAdjunto, $this> */
    public function adjuntos(): HasMany
    {
        return $this->hasMany(SurveyAdjunto::class, 'survey_registro_id');
    }

    /** @return HasMany<RevisionFotosIA, $this> */
    public function revisionesIA(): HasMany
    {
        return $this->hasMany(RevisionFotosIA::class, 'survey_registro_id');
    }

    /** @return HasOne<RevisionFotosIA, $this> */
    public function ultimaRevisionIA(): HasOne
    {
        return $this->hasOne(RevisionFotosIA::class, 'survey_registro_id')->latestOfMany();
    }

    /** @return HasMany<DecisionAuditoria, $this> */
    public function decisiones(): HasMany
    {
        return $this->hasMany(DecisionAuditoria::class, 'survey_registro_id')->orderBy('ronda');
    }

    /** @return HasOne<DecisionAuditoria, $this> */
    public function ultimaDecision(): HasOne
    {
        return $this->hasOne(DecisionAuditoria::class, 'survey_registro_id')->ofMany('ronda', 'max');
    }

    /** @return HasMany<OrdenJob, $this> */
    public function ordenes(): HasMany
    {
        return $this->hasMany(OrdenJob::class, 'survey_registro_id');
    }

    /**
     * La orden de auditoría de campo más reciente del registro: la que se crea al asignarlo a un auditor.
     *
     * @return HasOne<OrdenJob, $this>
     */
    public function ultimaOrdenCampo(): HasOne
    {
        return $this->hasOne(OrdenJob::class, 'survey_registro_id')
            ->ofMany(['created_at' => 'max', 'id' => 'max'], fn (Builder $q) => $q->where('tipo_servicio', TipoServicio::AuditoriaCampo->value));
    }

    /**
     * Resultado preliminar de la visita de campo, según la orden más reciente: positivo, negativo o no concluyente si el auditor ya
     * lo registró, cancelada si la orden se canceló sin resultado, pendiente mientras no haya resultado y sin_visita
     * si el registro nunca se asignó a campo. Requiere `ultimaOrdenCampo` cargada para no consultar fila a fila.
     */
    public function resultadoDeCampo(): string
    {
        $orden = $this->ultimaOrdenCampo;

        return match (true) {
            $orden === null => self::CAMPO_SIN_VISITA,
            in_array($orden->resultado, [self::CAMPO_POSITIVO, self::CAMPO_NEGATIVO, self::CAMPO_NO_CONCLUYENTE], true) => $orden->resultado,
            $orden->estado === EstadoOrden::Cancelada => self::CAMPO_CANCELADA,
            default => self::CAMPO_PENDIENTE,
        };
    }

    /**
     * Acota la consulta a los registros cuyo resultado de campo es el indicado (mismas reglas que resultadoDeCampo()).
     *
     * @param  Builder<SurveyRegistro>  $query
     * @return Builder<SurveyRegistro>
     */
    public static function filtrarPorResultadoDeCampo(Builder $query, string $resultado): Builder
    {
        $conResultado = [self::CAMPO_POSITIVO, self::CAMPO_NEGATIVO, self::CAMPO_NO_CONCLUYENTE];

        return match ($resultado) {
            self::CAMPO_SIN_VISITA => $query->whereDoesntHave('ultimaOrdenCampo'),
            self::CAMPO_POSITIVO, self::CAMPO_NEGATIVO, self::CAMPO_NO_CONCLUYENTE => $query->whereHas('ultimaOrdenCampo', fn (Builder $q) => $q->where('resultado', $resultado)),
            self::CAMPO_CANCELADA => $query->whereHas('ultimaOrdenCampo', fn (Builder $q) => $q
                ->where('estado', EstadoOrden::Cancelada->value)->whereNotIn('resultado', $conResultado)),
            self::CAMPO_PENDIENTE => $query->whereHas('ultimaOrdenCampo', fn (Builder $q) => $q
                ->where('estado', '!=', EstadoOrden::Cancelada->value)->whereNotIn('resultado', $conResultado)),
            default => $query,
        };
    }
}
