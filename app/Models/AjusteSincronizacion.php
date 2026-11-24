<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Interruptor de la sincronización automática de Survey123 por empresa, para pausarla cuando Survey123 está en mantenimiento.
 * Sin fila está activa. La sincronización manual no se ve afectada.
 */
class AjusteSincronizacion extends Model
{
    use HasUuids;

    protected $table = 'ajustes_sincronizacion';

    protected $fillable = ['company_id', 'automatica'];

    protected function casts(): array
    {
        return ['automatica' => 'boolean'];
    }

    public static function automaticaActiva(?string $companyId): bool
    {
        if ($companyId === null) {
            return true;
        }

        return (bool) (self::query()->where('company_id', $companyId)->value('automatica') ?? true);
    }
}
