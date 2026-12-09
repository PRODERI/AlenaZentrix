<?php

namespace App\Models;

use App\Services\TenantService;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Módulos del menú de Operaciones que una empresa tiene ocultos. Un módulo oculto tampoco se puede abrir por su dirección.
 * Sin fila (o sin el módulo en la lista) está visible.
 */
class AjusteModulos extends Model
{
    use HasUuids;

    protected $table = 'ajustes_modulos';

    public const SST_PREOPERACIONAL = 'sst-preoperacional';

    /** Módulos que se pueden activar o desactivar. Órdenes de Trabajo no está: es la base del sistema. */
    public const MODULOS = [
        'revision-medidores' => ['nombre' => 'Revisión de Medidores', 'detalle' => 'Importar y revisar medidores, y descargar sus informes.'],
        'survey-auditoria' => ['nombre' => 'Auditoría de Suspensiones', 'detalle' => 'Registros de Survey123, decisiones de auditoría y Excel.'],
        self::SST_PREOPERACIONAL => ['nombre' => 'SST — Preoperacional', 'detalle' => 'Preoperacional de motocicleta del técnico (obligatorio para usar sus órdenes) y panel de SST.'],
    ];

    protected $fillable = ['company_id', 'ocultos'];

    /** @var array<string, array<int, string>> módulos ocultos por empresa, para no repetir la consulta en cada petición */
    private static array $ocultosPorEmpresa = [];

    protected function casts(): array
    {
        return ['ocultos' => 'array'];
    }

    protected static function booted(): void
    {
        static::saved(fn () => self::$ocultosPorEmpresa = []);
        static::deleted(fn () => self::$ocultosPorEmpresa = []);
    }

    /** @return array<int, string> */
    public static function ocultosDe(?string $companyId): array
    {
        if ($companyId === null) {
            return [];
        }

        return self::$ocultosPorEmpresa[$companyId] ??= array_values(array_intersect(
            (array) self::query()->where('company_id', $companyId)->value('ocultos'),
            array_keys(self::MODULOS),
        ));
    }

    /** ¿Está visible el módulo para la empresa del usuario en sesión? (sin empresa, por ejemplo el superadmin, siempre sí) */
    public static function activo(string $modulo, ?string $companyId = null): bool
    {
        $companyId ??= app(TenantService::class)->id();

        return ! in_array($modulo, self::ocultosDe($companyId), true);
    }

    public static function olvidar(): void
    {
        self::$ocultosPorEmpresa = [];
    }
}
