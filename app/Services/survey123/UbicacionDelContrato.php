<?php

namespace App\Services\survey123;

use App\Models\UbicacionContrato;
use App\Services\coordinador\DataGisServices;
use InvalidArgumentException;
use RuntimeException;

/**
 * Punto de cada contrato según el GIS de Surtigas (el mismo servicio de «CS Ubicación»), guardado en la base para no
 * consultarlo en cada auditoría. La auditoría solo lee lo guardado; consultar al GIS lo hace un trabajo en segundo plano.
 */
class UbicacionDelContrato
{
    /** Un punto encontrado se renueva pasado este tiempo (los puntos casi no cambian). */
    public const DIAS_DE_VIGENCIA = 90;

    /** Si el GIS no tenía el contrato, se vuelve a preguntar pasado este tiempo. */
    public const DIAS_PARA_REINTENTAR = 7;

    /**
     * El contrato lo escribe el técnico y va dentro de la consulta al GIS: solo se aceptan números.
     */
    public static function contratoValido(?string $contrato): bool
    {
        return $contrato !== null && preg_match('/^\d{1,12}$/', $contrato) === 1;
    }

    /** Lo guardado para el contrato (encontrado o no), sin importar qué tan viejo sea. */
    public function registrada(string $companyId, ?string $contrato): ?UbicacionContrato
    {
        if (! self::contratoValido($contrato)) {
            return null;
        }

        return UbicacionContrato::query()->where('company_id', $companyId)->where('contrato', $contrato)->first();
    }

    /** Lo guardado, solo si todavía no toca volver a preguntar. */
    public function vigente(string $companyId, ?string $contrato): ?UbicacionContrato
    {
        $guardada = $this->registrada($companyId, $contrato);

        if ($guardada === null) {
            return null;
        }

        $dias = $guardada->encontrada ? self::DIAS_DE_VIGENCIA : self::DIAS_PARA_REINTENTAR;

        return $guardada->consultada_en->gt(now()->subDays($dias)) ? $guardada : null;
    }

    /**
     * Pregunta al GIS y guarda el resultado. Si el GIS no tiene el contrato, lo recuerda. Si el GIS falla (token, red) lanza
     * una excepción y no guarda nada, para que el trabajo se reintente.
     */
    public function consultar(string $companyId, string $contrato): UbicacionContrato
    {
        if (! self::contratoValido($contrato)) {
            throw new InvalidArgumentException('El contrato debe ser numérico.');
        }

        $respuesta = app(DataGisServices::class)->consultarContrato($contrato);

        if (isset($respuesta['error'])) {
            if (! str_contains((string) $respuesta['error'], 'No se encontraron datos')) {
                throw new RuntimeException('El GIS no respondió: '.$respuesta['error']);
            }

            return $this->guardar($companyId, $contrato, null, null);
        }

        $lat = $respuesta['coordenadas']['lat'] ?? null;
        $lng = $respuesta['coordenadas']['lng'] ?? null;

        return $this->guardar($companyId, $contrato, is_numeric($lat) ? (float) $lat : null, is_numeric($lng) ? (float) $lng : null);
    }

    private function guardar(string $companyId, string $contrato, ?float $lat, ?float $lng): UbicacionContrato
    {
        // Un punto fuera de Colombia no sirve para comparar: se trata como que el GIS no lo tiene.
        $limites = config('survey_auditoria.parametros.limites');
        $valido = $lat !== null && $lng !== null
            && $lat >= $limites['lat_min'] && $lat <= $limites['lat_max']
            && $lng >= $limites['lon_min'] && $lng <= $limites['lon_max'];

        return UbicacionContrato::query()->updateOrCreate(
            ['company_id' => $companyId, 'contrato' => $contrato],
            ['latitud' => $valido ? $lat : null, 'longitud' => $valido ? $lng : null, 'encontrada' => $valido, 'consultada_en' => now()],
        );
    }
}
