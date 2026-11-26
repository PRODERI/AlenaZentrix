<?php

namespace App\Models;

use App\Enums\ConclusionAuditoria;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Una ronda de decisión sobre un registro de Survey123. Las rondas no se editan ni se borran: cada nueva decisión es otra ronda.
 */
class DecisionAuditoria extends Model
{
    use HasUuids;

    protected $table = 'decisiones_auditoria';

    protected $fillable = ['survey_registro_id', 'company_id', 'ronda', 'conclusion', 'correcciones', 'comentario', 'correccion_recibida_en', 'estado_correcciones', 'user_id'];

    protected function casts(): array
    {
        return [
            'conclusion' => ConclusionAuditoria::class,
            'correcciones' => 'array',
            'estado_correcciones' => 'array',
            'correccion_recibida_en' => 'datetime',
            'ronda' => 'integer',
        ];
    }

    /** @return BelongsTo<SurveyRegistro, $this> */
    public function registro(): BelongsTo
    {
        return $this->belongsTo(SurveyRegistro::class, 'survey_registro_id');
    }

    /** @return BelongsTo<User, $this> */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
