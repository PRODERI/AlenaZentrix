<?php

namespace App\Models;

use App\Enums\EstadoSurveyRegistro;
use App\Models\Scopes\CompanyScope;
use App\Services\TenantService;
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
}
