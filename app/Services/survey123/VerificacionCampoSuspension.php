<?php

namespace App\Services\survey123;

use App\Models\SurveyRegistro;

/**
 * Preguntas de la visita de verificación en campo (Visita de Calidad — Suspensiones): opciones,
 * limpieza de lo que no aplica según las respuestas y resumen legible para revisión, PDF e informes.
 *
 * El auditor no ejecuta la suspensión: verifica en sitio lo que reportó el técnico en Survey123.
 */
class VerificacionCampoSuspension
{
    /** @var array<string, string> */
    public const MOTIVOS_NO_VERIFICADO = [
        'no_ubico_direccion' => 'No se ubicó la dirección',
        'predio_cerrado' => 'Predio cerrado o desocupado',
        'usuario_impide' => 'El usuario impidió la revisión',
        'riesgo_sitio' => 'Riesgo en sitio (perro, altura, etc.)',
        'otro' => 'Otro',
    ];

    /** @var array<string, string> */
    public const MOTIVOS_SIN_ACCESO = [
        'rejas_nadie_atendio' => 'Predio con rejas o cerrado, nadie atendió',
        'medidor_dentro_predio' => 'Medidor dentro del predio',
        'medidor_obstruido' => 'Medidor enterrado u obstruido',
        'usuario_no_permite' => 'El usuario no permitió el acceso',
        'otro' => 'Otro',
    ];

    /** @var array<string, string> */
    public const HALLAZGOS_NO_SUSPENDIDO = [
        'nunca_suspendido' => 'No hay evidencia de que se haya suspendido',
        'reconectado' => 'Se reconectó o se manipuló el dispositivo',
        'mal_ejecutada' => 'La suspensión está mal ejecutada y pasa gas',
        'otro' => 'Otro',
    ];

    /** @var array<string, string> */
    public const METODOS = [
        'sonda_ips' => 'Sonda (Dispositivo IPS)',
        'sonda_cts' => 'Sonda (Dispositivo CTS)',
        'taponamiento_acometida' => 'Taponamiento de acometida',
        'taponamiento_multifamiliar' => 'Taponamiento Multifamiliar',
    ];

    /** @var array<string, string> */
    public const ESTADOS_SELLOS = [
        'integros' => 'Íntegros',
        'rotos' => 'Rotos o violentados',
        'retirados' => 'Retirados',
        'no_tiene' => 'No tiene sellos',
    ];

    /** @var array<string, string> */
    public const QUIEN_ATIENDE = [
        'titular' => 'El titular',
        'familiar' => 'Un familiar',
        'arrendatario' => 'Arrendatario',
        'otro' => 'Otra persona',
        'no_se_identifico' => 'No se identificó',
        'nadie' => 'Nadie atendió',
    ];

    /** @var array<string, string> */
    public const MOTIVOS_SIN_ENTREVISTA = [
        'hostil' => 'El usuario se mostró hostil o conflictivo',
        'prefirio_no_hablar' => 'Prefirió no hablar',
        'no_seguro' => 'No era seguro hablar con él',
        'otro' => 'Otro',
    ];

    /** @var array<string, string> */
    public const SI_NO_NO_SABE = [
        'si' => 'Sí',
        'no' => 'No',
        'no_sabe' => 'No sabe / no responde',
    ];

    /** Motivos sin entrevista que dejan una alerta de riesgo para próximas visitas. */
    public const MOTIVOS_DE_RIESGO = ['hostil', 'no_seguro'];

    /** Campos de archivo que guarda este formulario dentro de datos_servicio. */
    public const CAMPOS_DE_FOTOS = ['fotos_fachada', 'fotos_lectura', 'fotos_dispositivo', 'fotos_suspension', 'fotos_medidor', 'fotos_no_ejecucion'];

    public static function esSonda(?string $metodo): bool
    {
        return in_array($metodo, ['sonda_ips', 'sonda_cts'], true);
    }

    /** El reporte se llenó con este formulario (los anteriores no traen la verificación del predio). */
    public static function esFormatoNuevo(array $datos): bool
    {
        return array_key_exists('predio_verificado', $datos);
    }

    /** Motivo y justificación con que el técnico reportó que no ejecutó la suspensión. */
    public static function reporteDelTecnicoNoEjecutado(?SurveyRegistro $registro): string
    {
        $motivo = SurveyRegistro::MOTIVOS[$registro?->motivo_no_ejecucion] ?? $registro?->motivo_no_ejecucion;

        return collect([
            'No ejecutó la suspensión.',
            filled($motivo) ? "Motivo: {$motivo}." : null,
            filled($registro?->justificacion) ? "Justificación: {$registro->justificacion}" : null,
        ])->filter()->implode(' ');
    }

    public static function tieneRiesgo(array $datos): bool
    {
        return in_array($datos['motivo_sin_entrevista'] ?? null, self::MOTIVOS_DE_RIESGO, true);
    }

    /**
     * Quita las respuestas de las ramas que no aplican, para que cambiar una respuesta
     * no deje guardados valores de la otra rama.
     *
     * @param  array<string, mixed>  $data
     * @param  ?bool  $tecnicoEjecuto  lo que reportó el técnico en Survey123 (null si la orden no viene de Survey123)
     * @return array<string, mixed>
     */
    public static function limpiar(array $data, ?bool $tecnicoEjecuto): array
    {
        $verificado = self::booleano($data['predio_verificado'] ?? null);

        if ($verificado !== true) {
            return array_diff_key($data, array_flip([
                'suspension_ejecutada', 'metodo_suspension', 'serie_sonda', 'serie_caps', 'hallazgo_no_suspendido', 'detalle_hallazgo',
                'era_posible_ejecutar', 'detalle_posible_ejecutar', 'hay_fuga_gas', 'medicion_fuga',
                'acceso_medidor', 'motivo_sin_acceso', 'serie_medidor', 'lectura_medidor', 'estado_sellos', 'condicion_sellos', 'anomalias_medidor', 'elementos_rotos',
                'quien_atiende', 'hablo_con_usuario', 'confirma_visita_tecnico', 'dejaron_aviso', 'motivo_sin_entrevista',
                'fotos_lectura', 'fotos_dispositivo', 'fotos_suspension', 'fotos_medidor', 'fotos_no_ejecucion',
                // Campos del formulario anterior que ya no se usan.
                'motivo_no_ejecucion', 'justificacion_no_ejecucion',
            ]));
        }

        $descartar = ['motivo_no_verificado', 'detalle_no_verificado', 'motivo_no_ejecucion', 'justificacion_no_ejecucion'];
        $conAcceso = self::booleano($data['acceso_medidor'] ?? null) === true;
        $suspendido = self::booleano($data['suspension_ejecutada'] ?? null);

        if (! $conAcceso) {
            // Sin acceso al medidor el auditor no puede comprobar la suspensión: no se guarda ninguna respuesta sobre ella.
            $descartar = [
                ...$descartar,
                'suspension_ejecutada', 'metodo_suspension', 'serie_sonda', 'serie_caps', 'hallazgo_no_suspendido', 'detalle_hallazgo',
                'era_posible_ejecutar', 'detalle_posible_ejecutar', 'fotos_dispositivo', 'fotos_suspension', 'fotos_no_ejecucion',
                'serie_medidor', 'lectura_medidor', 'estado_sellos', 'condicion_sellos', 'anomalias_medidor', 'elementos_rotos', 'fotos_lectura', 'fotos_medidor',
            ];
        } else {
            $descartar[] = 'motivo_sin_acceso';

            if ($suspendido === true) {
                $descartar = [...$descartar, 'hallazgo_no_suspendido', 'detalle_hallazgo', 'fotos_no_ejecucion'];

                if (! self::esSonda($data['metodo_suspension'] ?? null)) {
                    $descartar = [...$descartar, 'serie_sonda', 'serie_caps', 'fotos_dispositivo'];
                }
            } else {
                $descartar = [...$descartar, 'metodo_suspension', 'serie_sonda', 'serie_caps', 'fotos_dispositivo', 'fotos_suspension'];
            }

            if ($tecnicoEjecuto === false) {
                $descartar = [...$descartar, 'hallazgo_no_suspendido', 'detalle_hallazgo'];
            } else {
                $descartar = [...$descartar, 'era_posible_ejecutar', 'detalle_posible_ejecutar'];
            }
        }

        if (self::booleano($data['hay_fuga_gas'] ?? null) !== true) {
            $descartar[] = 'medicion_fuga';
        }

        if (($data['quien_atiende'] ?? null) === 'nadie') {
            $descartar = [...$descartar, 'hablo_con_usuario', 'confirma_visita_tecnico', 'dejaron_aviso', 'motivo_sin_entrevista'];
        } elseif (self::booleano($data['hablo_con_usuario'] ?? null) === true) {
            $descartar[] = 'motivo_sin_entrevista';
        } else {
            $descartar = [...$descartar, 'confirma_visita_tecnico', 'dejaron_aviso'];
        }

        return array_diff_key($data, array_flip($descartar));
    }

    /**
     * Respuestas del auditor en frases cortas, agrupadas por tema. Solo incluye lo que se respondió.
     *
     * @param  array<string, mixed>  $datos
     * @return array<string, array<int, array{etiqueta: string, valor: string}>>
     */
    public static function resumen(array $datos): array
    {
        if (! self::esFormatoNuevo($datos)) {
            return [];
        }

        $grupos = [
            'Verificación del predio' => [
                ['¿Se pudo verificar el predio?', self::siNo($datos['predio_verificado'] ?? null)],
                ['Motivo', self::MOTIVOS_NO_VERIFICADO[$datos['motivo_no_verificado'] ?? ''] ?? null],
                ['Detalle', $datos['detalle_no_verificado'] ?? null],
            ],
            'Medidor' => [
                ['¿Hubo acceso al medidor?', self::siNo($datos['acceso_medidor'] ?? null)],
                ['Motivo por el que no hubo acceso', self::MOTIVOS_SIN_ACCESO[$datos['motivo_sin_acceso'] ?? ''] ?? null],
                ['Serie del medidor', $datos['serie_medidor'] ?? null],
                ['Lectura', $datos['lectura_medidor'] ?? null],
                ['Estado de los sellos', self::ESTADOS_SELLOS[$datos['estado_sellos'] ?? ''] ?? null],
                ['Detalle de los sellos', $datos['condicion_sellos'] ?? null],
                ['Elementos rotos', $datos['elementos_rotos'] ?? null],
            ],
            'Estado del servicio' => [
                ['¿El servicio está suspendido?', self::siNo($datos['suspension_ejecutada'] ?? null)],
                ['Método encontrado', self::METODOS[$datos['metodo_suspension'] ?? ''] ?? null],
                ['Serie de la sonda', $datos['serie_sonda'] ?? null],
                ['Serie del CAPS', $datos['serie_caps'] ?? null],
                ['Lo que se encontró', self::HALLAZGOS_NO_SUSPENDIDO[$datos['hallazgo_no_suspendido'] ?? ''] ?? null],
                ['Detalle de lo encontrado', $datos['detalle_hallazgo'] ?? null],
                ['¿Era posible ejecutar la suspensión?', self::siNo($datos['era_posible_ejecutar'] ?? null)],
                ['Explicación', $datos['detalle_posible_ejecutar'] ?? null],
                ['¿Hay fuga de gas?', self::siNo($datos['hay_fuga_gas'] ?? null)],
                ['Medición de la fuga', $datos['medicion_fuga'] ?? null],
            ],
            'Contacto con el usuario' => [
                ['¿Quién atendió?', self::QUIEN_ATIENDE[$datos['quien_atiende'] ?? ''] ?? null],
                ['¿Se pudo hablar con el usuario?', self::siNo($datos['hablo_con_usuario'] ?? null)],
                ['¿Confirma que el técnico vino?', self::SI_NO_NO_SABE[$datos['confirma_visita_tecnico'] ?? ''] ?? null],
                ['¿Le dejaron aviso de suspensión?', self::SI_NO_NO_SABE[$datos['dejaron_aviso'] ?? ''] ?? null],
                ['Motivo por el que no se habló', self::MOTIVOS_SIN_ENTREVISTA[$datos['motivo_sin_entrevista'] ?? ''] ?? null],
            ],
        ];

        $resumen = [];

        foreach ($grupos as $titulo => $filas) {
            $filas = array_values(array_filter(
                array_map(fn (array $fila): ?array => filled($fila[1]) ? ['etiqueta' => $fila[0], 'valor' => (string) $fila[1]] : null, $filas),
            ));

            if ($filas !== []) {
                $resumen[$titulo] = $filas;
            }
        }

        return $resumen;
    }

    public static function booleano(mixed $valor): ?bool
    {
        if ($valor === null || $valor === '') {
            return null;
        }

        return filter_var($valor, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
    }

    private static function siNo(mixed $valor): ?string
    {
        return match (self::booleano($valor)) {
            true => 'Sí',
            false => 'No',
            null => null,
        };
    }
}
