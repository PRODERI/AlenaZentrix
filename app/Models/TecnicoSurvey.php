<?php

namespace App\Models;

use App\Models\Scopes\CompanyScope;
use App\Services\TenantService;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Técnico tal como reporta en Survey123: uno por nombre, con su propio UUID y la contratista a la que pertenece.
 */
class TecnicoSurvey extends Model
{
    use HasFactory;
    use HasUuids;

    protected $table = 'tecnicos_survey';

    protected $fillable = ['company_id', 'nombre', 'contratista_id'];

    protected static function booted(): void
    {
        static::addGlobalScope(new CompanyScope);

        static::creating(function (self $model): void {
            if (empty($model->company_id)) {
                $model->company_id = app(TenantService::class)->id();
            }
        });
    }

    /** @return BelongsTo<Contratista, $this> */
    public function contratista(): BelongsTo
    {
        return $this->belongsTo(Contratista::class, 'contratista_id')->withoutGlobalScopes();
    }

    /** @return HasMany<SurveyRegistro, $this> */
    public function registros(): HasMany
    {
        return $this->hasMany(SurveyRegistro::class, 'tecnico_survey_id');
    }

    /** @return HasMany<CambioContratistaTecnico, $this> */
    public function cambios(): HasMany
    {
        return $this->hasMany(CambioContratistaTecnico::class, 'tecnico_survey_id')->latest('id');
    }
}
