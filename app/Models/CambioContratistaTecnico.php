<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Registro de cada asignación o cambio de contratista de un técnico de Survey123: quién lo hizo y cuándo.
 */
class CambioContratistaTecnico extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'cambios_contratista_tecnico';

    protected $fillable = ['tecnico_survey_id', 'contratista_anterior_id', 'contratista_nueva_id', 'corrigio_anteriores', 'registros_actualizados', 'user_id'];

    protected $casts = ['corrigio_anteriores' => 'boolean'];

    /** @return BelongsTo<Contratista, $this> */
    public function contratistaAnterior(): BelongsTo
    {
        return $this->belongsTo(Contratista::class, 'contratista_anterior_id')->withoutGlobalScopes();
    }

    /** @return BelongsTo<Contratista, $this> */
    public function contratistaNueva(): BelongsTo
    {
        return $this->belongsTo(Contratista::class, 'contratista_nueva_id')->withoutGlobalScopes();
    }

    /** @return BelongsTo<User, $this> */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
