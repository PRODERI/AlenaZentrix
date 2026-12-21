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
