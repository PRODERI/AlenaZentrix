<?php

namespace App\Models;

use App\Models\Scopes\CompanyScope;
use App\Services\TenantService;
use Database\Factories\PreoperacionalMotoFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * Preoperacional de motocicleta del SG-SST. El de inicio se llena antes de usar las órdenes del día;
 * el de cierre apunta a su inicio (inicio_id) y guarda los kilómetros recorridos. Un inicio sin cierre es una jornada abierta.
 *
 * @property array<string, array<string, bool>>|null $revision
 * @property array<int, string>|null $fotos
 */
class PreoperacionalMoto extends Model
{
    /** @use HasFactory<PreoperacionalMotoFactory> */
    use HasFactory;

    use HasUuids;

    public const INICIO = 'inicio';

    public const CIERRE = 'cierre';

    public const ZONA_HORARIA = 'America/Bogota';

    public const DECLARACION = 'Certifico que he realizado la inspección preoperacional de la motocicleta y que se encuentra en condiciones óptimas para su operación. Me comprometo a reportar cualquier novedad de manera inmediata al responsable SST.';

    /**
     * Puntos de la revisión del formulario de inicio, tal como están en el formulario de Microsoft Forms.
     *
     * @var array<string, array{nombre: string, puntos: array<string, string>}>
     */
    public const REVISION = [
        'documental' => ['nombre' => 'Revisión documental', 'puntos' => [
            'licencia_conduccion' => 'Licencia de conducción vigente',
            'soat' => 'SOAT vigente',
            'tecnico_mecanica' => 'Revisión técnico-mecánica vigente',
            'licencia_transito' => 'Licencia de tránsito',
            'runt' => 'Validación en sistema RUNT',
        ]],
        'frenos' => ['nombre' => 'Sistema de frenos', 'puntos' => [
            'freno_delantero' => 'Freno delantero',
            'freno_trasero' => 'Freno trasero',
            'liquido_frenos' => 'Nivel líquido de frenos',
        ]],
        'electrico' => ['nombre' => 'Sistema eléctrico', 'puntos' => [
            'luces_delanteras' => 'Luces delanteras (alta/baja)',
            'luz_trasera_stop' => 'Luz trasera y stop',
            'direccionales' => 'Direccionales',
            'bocina' => 'Bocina',
        ]],
        'llantas' => ['nombre' => 'Llantas y ruedas', 'puntos' => [
            'labrado' => 'Labrado adecuado',
            'presion' => 'Presión correcta',
            'sin_objetos' => 'Sin objetos incrustados',
        ]],
        'motor' => ['nombre' => 'Motor y transmisión', 'puntos' => [
            'aceite' => 'Niveles de aceite',
            'bateria' => 'Batería',
            'sin_fugas' => 'Sin fugas',
            'cadena' => 'Cadena en buen estado',
        ]],
        'estructurales' => ['nombre' => 'Estructurales', 'puntos' => [
            'retrovisores' => 'Retrovisores',
            'espejos_ajustados' => 'Espejos ajustados',
            'sillin_soportes' => 'Sillín y soportes',
        ]],
        'epp' => ['nombre' => 'Elementos de protección personal', 'puntos' => [
            'casco' => 'Casco certificado',
            'gafas_visor' => 'Gafas o visor',
            'chaqueta_reflectiva' => 'Chaqueta manga larga reflectiva',
            'guantes' => 'Guantes',
            'botas' => 'Botas de seguridad',
        ]],
    ];

    protected $table = 'preoperacionales_moto';

    protected $fillable = [
        'company_id', 'user_id', 'inicio_id', 'tipo', 'nombre_completo', 'cedula', 'cargo_empresa', 'fecha', 'hora',
        'latitud', 'longitud', 'placa', 'kilometraje', 'km_recorridos', 'revision', 'con_novedades', 'observaciones', 'fotos', 'firma',
        'cierre_forzado_at', 'cierre_forzado_por', 'motivo_cierre_forzado',
    ];

    protected function casts(): array
    {
        return [
            'fecha' => 'date',
            'latitud' => 'float',
            'longitud' => 'float',
            'kilometraje' => 'integer',
            'km_recorridos' => 'integer',
            'revision' => 'array',
            'con_novedades' => 'boolean',
            'fotos' => 'array',
            'cierre_forzado_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::addGlobalScope(new CompanyScope);

        static::creating(function (self $model): void {
            if (empty($model->company_id)) {
                $model->company_id = app(TenantService::class)->id();
            }
        });
    }

    /** Fecha de hoy en Colombia, que es la que vale para el preoperacional sin importar la del servidor o la enviada. */
    public static function hoy(): Carbon
    {
        return Carbon::now(self::ZONA_HORARIA)->startOfDay();
    }

    /**
     * Revisión completa a partir de lo respondido: cada punto queda en true o false; uno sin respuesta es No cumple.
     *
     * @param  array<string, mixed>  $respuestas
     * @return array<string, array<string, bool>>
     */
    public static function normalizarRevision(array $respuestas): array
    {
        $revision = [];

        foreach (self::REVISION as $grupo => $definicion) {
            foreach (array_keys($definicion['puntos']) as $punto) {
                $valor = $respuestas[$grupo][$punto] ?? null;
                $revision[$grupo][$punto] = in_array($valor, [true, 1, '1', 'true'], true);
            }
        }

        return $revision;
    }

    /**
     * Puntos marcados No cumple (o sin respuesta), con el nombre de su grupo.
     *
     * @return array<int, array{grupo: string, punto: string}>
     */
    public function puntosNoCumple(): array
    {
        if ($this->tipo !== self::INICIO) {
            return [];
        }

        $revision = $this->revision ?? [];
        $fallas = [];

        foreach (self::REVISION as $grupo => $definicion) {
            foreach ($definicion['puntos'] as $punto => $nombre) {
                if (($revision[$grupo][$punto] ?? false) !== true) {
                    $fallas[] = ['grupo' => $definicion['nombre'], 'punto' => $nombre];
                }
            }
        }

        return $fallas;
    }

    public function tieneUbicacion(): bool
    {
        return $this->latitud !== null && $this->longitud !== null;
    }

    /** Enlace a Google Maps con las coordenadas que dio el celular; null si no las dio. */
    public function urlDelMapa(): ?string
    {
        return $this->tieneUbicacion()
            ? 'https://www.google.com/maps?q='.$this->latitud.','.$this->longitud
            : null;
    }

    /** Hora del envío en formato HH:mm. */
    public function horaCorta(): string
    {
        return substr((string) $this->hora, 0, 5);
    }

    public function esInicio(): bool
    {
        return $this->tipo === self::INICIO;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }

    public function inicio(): BelongsTo
    {
        return $this->belongsTo(self::class, 'inicio_id');
    }

    public function cerradoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cierre_forzado_por');
    }

    public function cierre(): HasOne
    {
        return $this->hasOne(self::class, 'inicio_id');
    }

    /** @param Builder<self> $query */
    public function scopeInicios(Builder $query): void
    {
        $query->where('tipo', self::INICIO);
    }

    /**
     * Inicios sin cierre (jornadas abiertas).
     *
     * @param  Builder<self>  $query
     */
    public function scopeAbiertos(Builder $query): void
    {
        $query->where('tipo', self::INICIO)->whereNull('cierre_forzado_at')->whereDoesntHave('cierre');
    }

    /** ¿Un administrador cerró la jornada sin el cierre del conductor? */
    public function cerradaAFuerza(): bool
    {
        return $this->cierre_forzado_at !== null;
    }

    /** ¿La jornada (de este inicio) sigue abierta? */
    public function estaAbierta(): bool
    {
        return $this->esInicio() && ! $this->cerradaAFuerza() && $this->cierre === null;
    }

    /** Solo el administrador de la empresa (o el superadministrador) puede forzar el cierre de una jornada. */
    public static function puedeForzarCierre(?User $usuario): bool
    {
        return $usuario !== null && ($usuario->is_superadmin || $usuario->hasRole('Administrador'));
    }

    /** Cierra la jornada sin hora ni kilometraje final, dejando quién lo hizo, cuándo y por qué. */
    public function forzarCierre(User $administrador, ?string $motivo = null): void
    {
        abort_unless(self::puedeForzarCierre($administrador), 403);
        abort_unless($this->estaAbierta(), 422, 'La jornada ya está cerrada.');

        $this->update([
            'cierre_forzado_at' => now(),
            'cierre_forzado_por' => $administrador->id,
            'motivo_cierre_forzado' => filled($motivo) ? trim($motivo) : null,
        ]);
    }

    /** ¿El usuario ya envió hoy el preoperacional de inicio? */
    public static function inicioHoy(User $usuario): bool
    {
        return self::query()->inicios()
            ->where('user_id', $usuario->id)
            ->whereDate('fecha', self::hoy()->toDateString())
            ->exists();
    }

    /** Inicio abierto más reciente del usuario, al que se liga el cierre. */
    public static function inicioAbiertoDe(User $usuario): ?self
    {
        return self::query()->abiertos()
            ->where('user_id', $usuario->id)
            ->latest('created_at')
            ->first();
    }
}
