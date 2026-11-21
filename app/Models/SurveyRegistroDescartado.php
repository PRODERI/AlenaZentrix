<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Registro de Survey123 eliminado a propósito: solo recuerda su identificador de origen para que la sincronización no lo traiga de nuevo.
 */
class SurveyRegistroDescartado extends Model
{
    use HasUuids;

    protected $table = 'survey_registros_descartados';

    protected $fillable = ['company_id', 'global_id', 'object_id', 'eliminado_por'];
}
