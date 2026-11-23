<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Punto del contrato según el GIS de Surtigas (se consulta una vez y se reutiliza). Sin CompanyScope a propósito:
 * siempre se busca por empresa y contrato.
 */
class UbicacionContrato extends Model
{
    use HasUuids;

    protected $table = 'ubicaciones_contrato';

    protected $fillable = ['company_id', 'contrato', 'latitud', 'longitud', 'encontrada', 'consultada_en'];

    protected function casts(): array
    {
        return ['latitud' => 'float', 'longitud' => 'float', 'encontrada' => 'boolean', 'consultada_en' => 'datetime'];
    }
}
