<?php

namespace App\Models;

use App\Enums\EstadoAuditoria;
use App\Enums\EstadoOrden;
use App\Enums\PrioridadOrden;
use App\Enums\TipoServicio;
use App\Models\Scopes\CompanyScope;
use App\Services\TenantService;
use App\Services\UbicacionDeLaOrden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Orden de trabajo que representa una tarea de campo asignada a un técnico o investigador.
 * Concentra el ciclo de vida completo: desde su creación hasta su completado y posterior auditoría.
 */
class OrdenJob extends Model
{
    use HasFactory;
    use HasUuids;

    protected $table = 'orden_jobs';

    protected $fillable = [
        'personals_id',
        'creado_por_id',
        'company_id',
        'tipo_servicio',
        'numero_orden',
        'contrato',
        'cliente',
        'comentario_usuario',
        'comentario_tecnico',
        'tecnico',
        'direccion',
        'barrio',
        'medidor',
        'tipo_medidor',
        'ciclo',
        'antecedente',
        'objetivo',
        'actividades',
        'numero_noticia_criminal',
        'tipo_investigacion',
        'tipo_gestion_legal',
        'tipo_auditoria_campo',
        'lectura_referencia',
        'serie_medidor_referencia',
        'latitud_referencia',
        'longitud_referencia',
        'documentos',
        'prioridad',
        'estado',
        'estado_servicio',
        'fecha_asignacion',
        'fecha_limite',
        'fecha_completado',
        'fecha_entrega',
        'resultado',
        'proceso_id',
        'origen_informacion_id',
        'survey_registro_id',
        'sincronizado',
    ];

    protected $casts = [
        'tipo_servicio' => TipoServicio::class,
        'prioridad' => PrioridadOrden::class,
        'estado' => EstadoOrden::class,
        'actividades' => 'array',
        'documentos' => 'array',
        'fotos' => 'array',
        'estado_servicio' => 'boolean',
        'fecha_asignacion' => 'datetime',
        'fecha_limite' => 'datetime',
        'fecha_completado' => 'datetime',
        'fecha_entrega' => 'datetime',
        'resultado' => 'string',
        'sincronizado' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::addGlobalScope(new CompanyScope);

        static::creating(function (self $model): void {
            if (empty($model->company_id)) {
                $model->company_id = app(TenantService::class)->id();
            }

            if (empty($model->numero_orden)) {
                $model->numero_orden = self::generateNumeroOrden();
            }

            if (empty($model->creado_por_id) && auth()->check()) {
                $model->creado_por_id = auth()->id();
            }

            if (empty($model->fecha_asignacion)) {
                $model->fecha_asignacion = now();
            }

            // Vigilancia no tiene técnico asignado, arranca directo en progreso
            if ($model->tipo_servicio === TipoServicio::Vigilancia) {
                $model->estado = EstadoOrden::EnProgreso;
            } elseif (! empty($model->personals_id) && $model->estado === EstadoOrden::Pendiente) {
                $model->estado = EstadoOrden::Asignada;
            }
        });

        // El punto del contrato en el GIS se pide en segundo plano para el mapa de la orden.
        static::created(fn (self $model) => app(UbicacionDeLaOrden::class)->pedirSiFalta($model));

        static::updating(function (self $model): void {
            if (
                $model->isDirty('personals_id') &&
                ! empty($model->personals_id) &&
                $model->estado === EstadoOrden::Pendiente
            ) {
                $model->estado = EstadoOrden::Asignada;
            }

            if (
                $model->isDirty('estado') &&
                $model->estado === EstadoOrden::Completada &&
                $model->getOriginal('fecha_completado') === null
            ) {
                $model->fecha_completado = now();
            }
        });

        static::updated(function (self $model): void {
            if ($model->wasChanged('contrato')) {
                app(UbicacionDeLaOrden::class)->pedirSiFalta($model);
            }

            // Genera auditoría automática al completarse solo cuando el resultado es positivo
            if (
                $model->wasChanged('estado') &&
                $model->estado === EstadoOrden::Completada &&
                $model->resultado === 'positivo' &&
                $model->requiereAuditoria()
            ) {
                $reporte = $model->reportes()->latest()->first();

                if ($reporte) {
                    auditoria::create([
                        'reportes_id' => $reporte->id,
                        'estado' => EstadoAuditoria::PendienteAuditoria,
                    ]);
                }
            }
        });
    }

    /**
     * Genera el siguiente número de orden correlativo en formato ODT-XXXXXX.
     * Busca el máximo existente para evitar duplicados en inserciones concurrentes.
     */
    protected static function generateNumeroOrden(): string
    {
        $last = static::query()
            ->where('numero_orden', 'like', 'ODT-%')
            ->max('numero_orden');

        $sequence = $last ? ((int) substr($last, 4)) + 1 : 1;

        return 'ODT-'.str_pad((string) $sequence, 6, '0', STR_PAD_LEFT);
    }

    /**
     * Limita las órdenes a las que el usuario tiene asignadas por servicio y por proceso.
     * Cada criterio vacío no restringe; si ambos tienen valores, la orden debe cumplir los dos.
     */
    #[Scope]
    protected function visiblesPara(Builder $query, ?User $user): void
    {
        if (! $user) {
            return;
        }

        $servicios = $user->servicios_visibles ?? [];
        $procesoIds = $user->procesosVisibles()->pluck('procesos.id')->all();

        $query
            ->when($servicios !== [], fn (Builder $q) => $q->whereIn('tipo_servicio', $servicios))
            ->when($procesoIds !== [], fn (Builder $q) => $q->whereIn('proceso_id', $procesoIds));
    }

    public function proceso(): BelongsTo
    {
        return $this->belongsTo(Proceso::class, 'proceso_id');
    }

    public function origenInformacion(): BelongsTo
    {
        return $this->belongsTo(OrigenInformacion::class, 'origen_informacion_id');
    }

    /** Registro de Survey123 que originó la auditoría, si lo hubo. */
    public function surveyRegistro(): BelongsTo
    {
        return $this->belongsTo(SurveyRegistro::class, 'survey_registro_id');
    }

    /** Técnico o investigador asignado a ejecutar la orden. */
    public function personal(): BelongsTo
    {
        return $this->belongsTo(personals::class, 'personals_id');
    }

    /** Usuario (coordinador/admin) que creó la orden. */
    public function creadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creado_por_id');
    }

    public function reportes(): HasMany
    {
        return $this->hasMany(reportes::class, 'orden_job_id');
    }

    /**
     * Compara la lectura de referencia con la registrada en campo.
     * Devuelve null si alguna está vacía o no es numérica.
     */
    public function lecturaCoincide(mixed $lecturaRegistrada): ?bool
    {
        $normalizar = function (mixed $valor): ?float {
            if (! is_scalar($valor)) {
                return null;
            }
            $texto = str_replace(',', '.', preg_replace('/\s+/', '', (string) $valor));

            return $texto !== '' && is_numeric($texto) ? (float) $texto : null;
        };

        $referencia = $normalizar($this->lectura_referencia);
        $registrada = $normalizar($lecturaRegistrada);

        if ($referencia === null || $registrada === null) {
            return null;
        }

        return abs($referencia - $registrada) < 0.0001;
    }

    /**
     * Si al completarse la orden se debe registrar una auditoría. La Visita de Calidad de
     * Suspensiones ya es en sí una auditoría de la suspensión, así que auditarla sería redundante.
     */
    public function requiereAuditoria(): bool
    {
        return $this->tipo_auditoria_campo !== 'visita_calidad_suspensiones';
    }

    /**
     * Qué tan cerca está la fecha límite, solo para órdenes que el técnico aún debe atender:
     * 'vencida' si ya pasó, 'proxima' si vence hoy o mañana, null en otro caso.
     */
    public function vencimiento(): ?string
    {
        $porAtender = [EstadoOrden::Pendiente, EstadoOrden::Asignada, EstadoOrden::EnProgreso, EstadoOrden::Rechazada];

        if (! $this->fecha_limite || ! in_array($this->estado, $porAtender, true)) {
            return null;
        }

        $fechaLimite = $this->fecha_limite->copy()->startOfDay();

        if ($fechaLimite->lt(today())) {
            return 'vencida';
        }

        return $fechaLimite->lte(today()->addDay()) ? 'proxima' : null;
    }

    public function subtipoLabel(): string
    {
        return match ($this->tipo_servicio) {
            TipoServicio::GestionLegal => TipologiaOrden::find($this->tipo_gestion_legal ?? null)?->nombre ?? ($this->tipo_gestion_legal ?? '—'),
            TipoServicio::Investigacion => $this->tipo_investigacion ?? '—',
            TipoServicio::AuditoriaCampo => match ($this->tipo_auditoria_campo) {
                'visita_calidad_emergencia' => 'Visita de Calidad — Emergencia',
                'visita_calidad_trabajos_varios' => 'Visita de Calidad — Trabajos Varios',
                'visita_calidad_medidores_digitales' => 'Visita de Calidad — Medidores Digitales',
                'visita_calidad_suspensiones' => 'Visita de Calidad — Suspensiones',
                default => '—',
            },
            default => '—',
        };
    }
}
