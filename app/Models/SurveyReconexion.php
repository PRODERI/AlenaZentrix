<?php

namespace App\Models;

use App\Models\Scopes\CompanyScope;
use Database\Factories\SurveyReconexionFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Reconexión reportada por un técnico en Survey123. No se audita: se cruza por contrato con las suspensiones.
 */
class SurveyReconexion extends Model
{
    /** @use HasFactory<SurveyReconexionFactory> */
    use HasFactory;

    use HasUuids;

    protected $table = 'survey_reconexiones';

    protected $fillable = [
        'company_id',
        'global_id',
        'object_id',
        'contrato',
        'orden_trabajo',
        'tecnico',
        'fecha_registro',
        'ejecutada',
        'metodo',
        'motivo_no_ejecucion',
        'payload',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'fecha_registro' => 'datetime',
            'ejecutada' => 'boolean',
            'payload' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::addGlobalScope(new CompanyScope);
    }
}
