<?php

namespace App\Services\survey123;

use App\Enums\ResultadoComparacion;
use App\Models\reportes;

/**
 * Contrasta, campo por campo, lo que encontró el auditor en campo con lo que reportó el técnico
 * en Survey123 (Visita de Calidad — Suspensiones).
 *
 * Un campo crítico que no coincide hace que la orden sea "No conforme"; los demás solo generan alerta.
 */
class ComparacionAuditoriaSuspension
{
    public const COINCIDE = 'coincide';

    public const NO_COINCIDE = 'no_coincide';

    public const SIN_DATO = 'sin_dato';

    /** La serie es la misma salvo unos pocos dígitos: solo genera alerta, no vuelve la orden no conforme. */
    public const PARCIAL = 'parcial';

    /** Dígitos de más que se aceptan al inicio o al final de una serie (año de fabricación, dígito de control…). */
    private const DIGITOS_EXTRA_MAX = 3;

    /** Dígitos distintos que se aceptan entre series del mismo largo (errores de digitación). */
    private const DIGITOS_DISTINTOS_MAX = 2;

    /** Largo mínimo de la serie más corta para aceptar una coincidencia parcial. */
    private const LARGO_MIN_PARCIAL = 5;

    private const METODOS = [
        'sonda_ips' => 'Sonda (Dispositivo IPS)',
        'sonda_cts' => 'Sonda (Dispositivo CTS)',
        'taponamiento_acometida' => 'Taponamiento de acometida',
        'taponamiento_multifamiliar' => 'Taponamiento Multifamiliar',
    ];

    /**
     * @return array{filas: array<int, array<string, mixed>>, resultado: ?string, alertas: int}
     */
    public function comparar(reportes $reporte): array
    {
        $orden = $reporte->ordenJob;
        $registro = $orden?->surveyRegistro;
        $datos = $reporte->datos_servicio ?? [];

        $ejecutadaAuditor = $this->booleano($datos['suspension_ejecutada'] ?? null);
        $ejecutadaTecnico = $registro?->suspension_ejecutada;
        $metodoAuditor = $datos['metodo_suspension'] ?? null;
        $formatoNuevo = VerificacionCampoSuspension::esFormatoNuevo($datos);
        $predioVerificado = $formatoNuevo ? $this->booleano($datos['predio_verificado'] ?? null) : null;

        // El auditor no pudo revisar el predio: no hay nada que contrastar salvo dónde estuvo.
        if ($predioVerificado === false) {
            $filas = array_values(array_filter([$this->filaUbicacion($reporte)]));

            return [
                'filas' => $filas,
                'resultado' => ResultadoComparacion::NoVerificable->value,
                'alertas' => count(array_filter($filas, fn (array $f): bool => ! $f['critico'] && $f['resultado'] !== self::COINCIDE)),
            ];
        }

        // Sin acceso al medidor el auditor no pudo comprobar la suspensión: no hay con qué contrastar lo que reportó el técnico.
        if ($formatoNuevo && $this->booleano($datos['acceso_medidor'] ?? null) === false) {
            $filas = array_values(array_filter([$this->filaFuga($datos, false), $this->filaUbicacion($reporte)]));

            return [
                'filas' => $filas,
                'resultado' => ResultadoComparacion::NoVerificable->value,
                'alertas' => count(array_filter($filas, fn (array $f): bool => ! $f['critico'] && $f['resultado'] !== self::COINCIDE)),
            ];
        }

        $filas = [];

        if ($ejecutadaTecnico !== null) {
            $filas[] = $this->fila('ejecucion', $formatoNuevo ? '¿Servicio suspendido?' : '¿Suspensión ejecutada?', true, $this->siNo($ejecutadaTecnico), $this->siNo($ejecutadaAuditor), $ejecutadaAuditor === null ? null : $ejecutadaTecnico === $ejecutadaAuditor);
        }

        if ($ejecutadaTecnico === false && $formatoNuevo) {
            $posible = $this->booleano($datos['era_posible_ejecutar'] ?? null);
            $filas[] = $this->fila('posible_ejecutar', 'La causa de no ejecución es real', true, 'No se podía ejecutar', $posible === null ? null : ($posible ? 'Sí se podía ejecutar' : 'No se podía ejecutar'), $posible === null ? null : ! $posible);
        }

        if ($ejecutadaTecnico === true && $ejecutadaAuditor === true && $registro?->metodo_suspension !== null) {
            $filas[] = $this->fila('metodo', 'Método de suspensión', true, self::METODOS[$registro->metodo_suspension] ?? $registro->metodo_suspension, self::METODOS[$metodoAuditor] ?? $metodoAuditor, $metodoAuditor === null ? null : $registro->metodo_suspension === $metodoAuditor);
        }

        $serieEncontrada = $datos['serie_medidor'] ?? null;

        if (filled($orden?->serie_medidor_referencia) && ($ejecutadaAuditor === true || filled($serieEncontrada))) {
            $filas[] = $this->filaSerie('serie_medidor', 'Serie del medidor', true, $orden->serie_medidor_referencia, $serieEncontrada);
        }

        // La lectura solo se contrasta si el técnico dijo haber suspendido: sin suspensión, el consumo sigue.
        $lecturaEncontrada = $datos['lectura_medidor'] ?? null;

        if (filled($orden?->lectura_referencia) && $ejecutadaTecnico !== false && ($ejecutadaAuditor === true || filled($lecturaEncontrada))) {
            $filas[] = $this->fila('lectura', 'Lectura del medidor', true, $orden->lectura_referencia, $lecturaEncontrada, blank($lecturaEncontrada) ? null : $orden->lecturaCoincide($lecturaEncontrada));
        }

        $filas[] = $this->filaFuga($datos, $ejecutadaTecnico === true);

        if ($ejecutadaTecnico === true && filled($datos['estado_sellos'] ?? null)) {
            $filas[] = $this->fila('sellos', 'Sellos sin manipulación', false, 'Íntegros', VerificacionCampoSuspension::ESTADOS_SELLOS[$datos['estado_sellos']] ?? $datos['estado_sellos'], in_array($datos['estado_sellos'], ['integros', 'no_tiene'], true));
        }

        if (in_array($datos['confirma_visita_tecnico'] ?? null, ['si', 'no'], true)) {
            $filas[] = $this->fila('confirma_visita', 'El usuario confirma la visita del técnico', false, 'Sí', $datos['confirma_visita_tecnico'] === 'si' ? 'Sí' : 'No', $datos['confirma_visita_tecnico'] === 'si');
        }

        if (VerificacionCampoSuspension::tieneRiesgo($datos)) {
            $filas[] = $this->fila('riesgo', 'Visita sin riesgo para el auditor', false, null, VerificacionCampoSuspension::MOTIVOS_SIN_ENTREVISTA[$datos['motivo_sin_entrevista']], false);
        }

        $filas[] = $this->filaUbicacion($reporte);

        if ($registro?->categoria !== null) {
            $categoria = $datos['categoria_campo'] ?? null;
            $filas[] = $this->fila('categoria', 'Categoría', false, ucfirst($registro->categoria), $categoria ? ucfirst($categoria) : null, $categoria === null ? null : $registro->categoria === $categoria);
        }

        if ($ejecutadaAuditor === true && $registro !== null && in_array($registro->metodo_suspension, ['sonda_ips', 'sonda_cts'], true) && in_array($metodoAuditor, ['sonda_ips', 'sonda_cts'], true)) {
            foreach (['serie_sonda' => 'Serie de la sonda', 'serie_caps' => 'Serie del Caps'] as $campo => $etiqueta) {
                $encontrada = $datos[$campo] ?? null;
                $filas[] = $this->filaSerie($campo, $etiqueta, false, $registro->{$campo}, $encontrada);
            }
        }

        $filas = array_values(array_filter($filas));

        return [
            'filas' => $filas,
            'resultado' => $this->resultadoFinal($filas, $ejecutadaAuditor, $datos['motivo_no_ejecucion'] ?? null)?->value,
            'alertas' => count(array_filter($filas, fn (array $f): bool => $f['resultado'] === self::PARCIAL || (! $f['critico'] && $f['resultado'] !== self::COINCIDE))),
        ];
    }

    public function compararYGuardar(reportes $reporte): reportes
    {
        $comparacion = $this->comparar($reporte);

        $reporte->forceFill([
            'comparacion' => $comparacion,
            'resultado_comparacion' => $comparacion['resultado'],
        ])->saveQuietly();

        return $reporte;
    }

    /**
     * Compara dos series de equipos. Si no son idénticas pero difieren en unos pocos dígitos
     * (dígitos de más al inicio o al final, o un error de digitación) la fila queda como coincidencia parcial.
     *
     * @return array<string, mixed>
     */
    private function filaSerie(string $campo, string $etiqueta, bool $critico, mixed $reportado, mixed $encontrado): array
    {
        if (blank($encontrado)) {
            return $this->fila($campo, $etiqueta, $critico, $reportado, $encontrado, null);
        }

        $serieReportada = $this->numero($reportado);
        $serieEncontrada = $this->numero($encontrado);
        $fila = $this->fila($campo, $etiqueta, $critico, $reportado, $encontrado, $serieReportada === $serieEncontrada);

        if ($fila['resultado'] === self::NO_COINCIDE && ($detalle = $this->diferenciaMenorDeSerie($serieReportada, $serieEncontrada)) !== null) {
            $fila['resultado'] = self::PARCIAL;
            $fila['detalle'] = $detalle;
        }

        return $fila;
    }

    /**
     * Describe la diferencia entre dos series casi iguales, o devuelve null si son series distintas.
     */
    private function diferenciaMenorDeSerie(string $reportada, string $encontrada): ?string
    {
        if (min(strlen($reportada), strlen($encontrada)) < self::LARGO_MIN_PARCIAL) {
            return null;
        }

        if (strlen($reportada) === strlen($encontrada)) {
            $distintos = count(array_diff_assoc(str_split($reportada), str_split($encontrada)));

            return $distintos <= self::DIGITOS_DISTINTOS_MAX
                ? ($distintos === 1 ? 'Difiere en 1 dígito.' : "Difiere en {$distintos} dígitos.")
                : null;
        }

        [$larga, $corta, $quien] = strlen($encontrada) > strlen($reportada)
            ? [$encontrada, $reportada, 'Lo encontrado']
            : [$reportada, $encontrada, 'Lo reportado'];
        $extra = strlen($larga) - strlen($corta);

        if ($extra > self::DIGITOS_EXTRA_MAX) {
            return null;
        }

        $digitos = $extra === 1 ? '1 dígito' : "{$extra} dígitos";

        if (str_starts_with($larga, $corta)) {
            return "{$quien} trae {$digitos} de más al final (".substr($larga, -$extra).').';
        }

        if (str_ends_with($larga, $corta)) {
            return "{$quien} trae {$digitos} de más al inicio (".substr($larga, 0, $extra).').';
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>|null
     */
    private function filaFuga(array $datos, bool $critico): ?array
    {
        $fuga = $this->booleano($datos['hay_fuga_gas'] ?? null);

        if ($fuga === null) {
            return null;
        }

        $fila = $this->fila('fuga', 'Sin fuga de gas', $critico, 'Sin fuga', $fuga ? 'Con fuga' : 'Sin fuga', ! $fuga);
        $fila['detalle'] = $fuga && filled($datos['medicion_fuga'] ?? null) ? "Medición: {$datos['medicion_fuga']}" : null;

        return $fila;
    }

    /** @return array<string, mixed>|null */
    private function filaUbicacion(reportes $reporte): ?array
    {
        $orden = $reporte->ordenJob;

        if ($orden?->latitud_referencia === null || $orden?->longitud_referencia === null) {
            return null;
        }

        $referencia = round((float) $orden->latitud_referencia, 5).', '.round((float) $orden->longitud_referencia, 5);
        $ubicacion = $reporte->ubicacion;

        if ($ubicacion?->latitud === null || $ubicacion?->longitud === null || ! is_numeric($ubicacion->latitud) || ! is_numeric($ubicacion->longitud)) {
            return $this->fila('ubicacion', 'Ubicación de la visita', false, $referencia, null, null);
        }

        $metros = Geografia::distanciaMetros((float) $orden->latitud_referencia, (float) $orden->longitud_referencia, (float) $ubicacion->latitud, (float) $ubicacion->longitud);
        $maximo = (float) config('survey_auditoria.parametros.distancia_auditor_max_m');

        $fila = $this->fila('ubicacion', 'Ubicación de la visita', true, $referencia, round((float) $ubicacion->latitud, 5).', '.round((float) $ubicacion->longitud, 5), $metros <= $maximo);
        $fila['detalle'] = 'A '.round($metros).' m del punto del técnico (máximo '.round($maximo).' m).';

        return $fila;
    }

    /**
     * @param  array<int, array<string, mixed>>  $filas
     */
    private function resultadoFinal(array $filas, ?bool $ejecutadaAuditor, ?string $motivo): ?ResultadoComparacion
    {
        if ($ejecutadaAuditor === false && in_array($motivo, config('survey_auditoria.parametros.motivos_no_verificables'), true)) {
            return ResultadoComparacion::NoVerificable;
        }

        $comparables = array_filter($filas, fn (array $f): bool => in_array($f['resultado'], [self::COINCIDE, self::PARCIAL, self::NO_COINCIDE], true));

        if ($comparables === []) {
            return null;
        }

        $fallaCritica = array_filter($filas, fn (array $f): bool => $f['critico'] && $f['resultado'] === self::NO_COINCIDE);

        return $fallaCritica === [] ? ResultadoComparacion::Conforme : ResultadoComparacion::NoConforme;
    }

    /** @return array<string, mixed> */
    private function fila(string $campo, string $etiqueta, bool $critico, mixed $reportado, mixed $encontrado, ?bool $coincide): array
    {
        return [
            'campo' => $campo,
            'etiqueta' => $etiqueta,
            'critico' => $critico,
            'reportado' => $reportado === null || $reportado === '' ? null : (string) $reportado,
            'encontrado' => $encontrado === null || $encontrado === '' ? null : (string) $encontrado,
            'resultado' => match ($coincide) {
                true => self::COINCIDE,
                false => self::NO_COINCIDE,
                null => self::SIN_DATO,
            },
            'detalle' => null,
        ];
    }

    private function booleano(mixed $valor): ?bool
    {
        return $valor === null || $valor === '' ? null : filter_var($valor, FILTER_VALIDATE_BOOLEAN);
    }

    private function siNo(?bool $valor): ?string
    {
        return $valor === null ? null : ($valor ? 'Sí' : 'No');
    }

    private function numero(mixed $valor): string
    {
        return ltrim(preg_replace('/\D/', '', (string) $valor) ?? '', '0');
    }
}
