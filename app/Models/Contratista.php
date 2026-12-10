<?php

namespace App\Models;

use App\Models\Scopes\CompanyScope;
use App\Services\TenantService;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Empresa contratista a la que pertenecen los técnicos que reportan suspensiones en Survey123.
 */
class Contratista extends Model
{
    use HasFactory;
    use HasUuids;

    protected $table = 'contratistas';

    protected $fillable = ['company_id', 'nombre', 'activo'];

    protected $casts = ['activo' => 'boolean'];

    protected static function booted(): void
    {
        static::addGlobalScope(new CompanyScope);

        static::creating(function (self $model): void {
            if (empty($model->company_id)) {
                $model->company_id = app(TenantService::class)->id();
            }
        });
    }

    /** @return HasMany<TecnicoSurvey, $this> */
    public function tecnicos(): HasMany
    {
        return $this->hasMany(TecnicoSurvey::class, 'contratista_id');
    }
}
