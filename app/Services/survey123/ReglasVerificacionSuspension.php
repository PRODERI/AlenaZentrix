<?php

namespace App\Services\survey123;

use App\Models\OrdenJob;
use App\Models\TipoAnomalia;
use Closure;
use Illuminate\Validation\Rule;

/**
 * Reglas de validación de la Visita de Calidad — Suspensiones cuando el reporte llega del modo sin señal.
 *
 * Replican lo que exige el formulario web (FormularioVerificacionSuspension): qué preguntas son
 * obligatorias depende de las respuestas anteriores, igual que las secciones que se muestran.
 */
class ReglasVerificacionSuspension
{
    /** Campos de respuesta que acepta el envío; cualquier otro se descarta. */
    public const CAMPOS = [
        'categoria_campo', 'actividades',
        'predio_verificado', 'motivo_no_verificado', 'detalle_no_verificado',
        'suspension_ejecutada', 'metodo_suspension', 'serie_sonda', 'serie_caps',
        'hallazgo_no_suspendido', 'detalle_hallazgo', 'era_posible_ejecutar', 'detalle_posible_ejecutar',
        'hay_fuga_gas', 'medicion_fuga',
        'acceso_medidor', 'motivo_sin_acceso', 'serie_medidor', 'lectura_medidor', 'estado_sellos', 'condicion_sellos', 'anomalias_medidor', 'elementos_rotos',
        'quien_atiende', 'hablo_con_usuario', 'confirma_visita_tecnico', 'dejaron_aviso', 'motivo_sin_entrevista',
        'observaciones',
        ...VerificacionCampoSuspension::CAMPOS_DE_FOTOS,
    ];

    /**
     * @param  array<string, mixed>  $datos  respuestas del auditor
     * @return array<string, mixed>
     */
    public static function reglas(array $datos, OrdenJob $orden): array
    {
        $si = fn (string $campo): bool => VerificacionCampoSuspension::booleano($datos[$campo] ?? null) === true;
        $no = fn (string $campo): bool => VerificacionCampoSuspension::booleano($datos[$campo] ?? null) === false;

        $tecnicoEjecuto = $orden->surveyRegistro?->suspension_ejecutada;
        $verificado = $si('predio_verificado');
        $conAcceso = $verificado && $si('acceso_medidor');
        $sinAcceso = $verificado && $no('acceso_medidor');
        $suspendido = $conAcceso && $si('suspension_ejecutada');
        $noSuspendido = $conAcceso && $no('suspension_ejecutada');
        $conSonda = $suspendido && VerificacionCampoSuspension::esSonda($datos['metodo_suspension'] ?? null);
        $alguienAtendio = $verificado && filled($datos['quien_atiende'] ?? null) && $datos['quien_atiende'] !== 'nadie';

        $obligatorio = fn (bool $aplica): string => $aplica ? 'required' : 'nullable';
        $opcion = fn (array $opciones): string => Rule::in(array_keys($opciones))->__toString();
        $foto = fn (bool $aplica, bool $exigida = true): array => [$aplica && $exigida ? 'required' : 'nullable', 'array', $aplica && $exigida ? 'min:1' : 'min:0', 'max:10'];
        $soloDigitos = ['string', 'regex:/^\d+$/', 'max:50'];

        $reglas = [
            'categoria_campo' => ['required', Rule::in(['comercial', 'residencial', 'industrial'])],
            'predio_verificado' => ['required', 'boolean'],
            'motivo_no_verificado' => [$obligatorio($no('predio_verificado')), $opcion(VerificacionCampoSuspension::MOTIVOS_NO_VERIFICADO)],
            'detalle_no_verificado' => [$obligatorio($no('predio_verificado')), 'string', 'max:2000'],

            'suspension_ejecutada' => [$obligatorio($conAcceso), 'boolean'],
            'metodo_suspension' => [$obligatorio($suspendido), $opcion(VerificacionCampoSuspension::METODOS)],
            'serie_sonda' => ['nullable', ...$soloDigitos],
            'serie_caps' => ['nullable', ...$soloDigitos],
            'hallazgo_no_suspendido' => [$obligatorio($noSuspendido && $tecnicoEjecuto !== false), $opcion(VerificacionCampoSuspension::HALLAZGOS_NO_SUSPENDIDO)],
            'detalle_hallazgo' => [$obligatorio($noSuspendido && $tecnicoEjecuto !== false), 'string', 'max:2000'],
            'era_posible_ejecutar' => [$obligatorio($conAcceso && $tecnicoEjecuto === false), 'boolean'],
            'detalle_posible_ejecutar' => [$obligatorio($conAcceso && $tecnicoEjecuto === false), 'string', 'max:2000'],
            'hay_fuga_gas' => [$obligatorio($verificado), 'boolean'],
            'medicion_fuga' => ['nullable', 'string', 'max:100'],

            'acceso_medidor' => [$obligatorio($verificado), 'boolean'],
            'motivo_sin_acceso' => [$obligatorio($sinAcceso), $opcion(VerificacionCampoSuspension::MOTIVOS_SIN_ACCESO)],
            'serie_medidor' => [$obligatorio($conAcceso && filled($orden->serie_medidor_referencia)), ...$soloDigitos],
            'lectura_medidor' => [$obligatorio($conAcceso), 'numeric'],
            'estado_sellos' => [$obligatorio($conAcceso), $opcion(VerificacionCampoSuspension::ESTADOS_SELLOS)],
            'condicion_sellos' => ['nullable', 'string', 'max:2000'],
            'anomalias_medidor' => ['nullable', 'array'],
            'anomalias_medidor.*' => ['string', Rule::in(TipoAnomalia::query()->where('activo', true)->pluck('id')->map(fn ($id): string => (string) $id)->all())],
            'elementos_rotos' => ['nullable', 'string', 'max:2000'],

            'quien_atiende' => [$obligatorio($verificado), $opcion(VerificacionCampoSuspension::QUIEN_ATIENDE)],
            'hablo_con_usuario' => [$obligatorio($alguienAtendio), 'boolean'],
            'confirma_visita_tecnico' => ['nullable', $opcion(VerificacionCampoSuspension::SI_NO_NO_SABE)],
            'dejaron_aviso' => ['nullable', $opcion(VerificacionCampoSuspension::SI_NO_NO_SABE)],
            'motivo_sin_entrevista' => [$obligatorio($alguienAtendio && $no('hablo_con_usuario')), $opcion(VerificacionCampoSuspension::MOTIVOS_SIN_ENTREVISTA)],

            'observaciones' => ['nullable', 'string', 'max:5000'],

            'fotos_fachada' => $foto(true),
            'fotos_lectura' => $foto($conAcceso),
            'fotos_dispositivo' => $foto($conSonda, exigida: false),
            'fotos_suspension' => $foto($suspendido),
            'fotos_medidor' => $foto($conAcceso),
            'fotos_no_ejecucion' => $foto($noSuspendido),
        ];

        foreach (VerificacionCampoSuspension::CAMPOS_DE_FOTOS as $campo) {
            $reglas[$campo.'.*'] = ['string', self::reglaFotoDeLaOrden($orden)];
        }

        $actividades = $orden->actividades ?? [];

        if ($actividades !== []) {
            $reglas['actividades'] = ['required', 'array', 'size:'.count($actividades)];
            $reglas['actividades.*.actividades'] = ['required', 'string', 'max:5000'];
        }

        return $reglas;
    }

    /**
     * Deja solo las respuestas conocidas, con el mismo formato que guarda el formulario web:
     * las descripciones de las actividades salen de la orden y no del envío.
     *
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    public static function normalizar(array $datos, OrdenJob $orden): array
    {
        $datos = array_intersect_key($datos, array_flip(self::CAMPOS));

        foreach (['predio_verificado', 'suspension_ejecutada', 'era_posible_ejecutar', 'hay_fuga_gas', 'acceso_medidor', 'hablo_con_usuario'] as $campo) {
            if (array_key_exists($campo, $datos)) {
                $datos[$campo] = VerificacionCampoSuspension::booleano($datos[$campo]);
            }
        }

        foreach (['serie_sonda', 'serie_caps', 'serie_medidor', 'lectura_medidor'] as $campo) {
            if (array_key_exists($campo, $datos)) {
                $datos[$campo] = filled($datos[$campo]) ? (string) $datos[$campo] : null;
            }
        }

        $actividades = $orden->actividades ?? [];

        if ($actividades === []) {
            unset($datos['actividades']);
        } else {
            $datos['actividades'] = array_map(fn (array $actividad, int $indice): array => [
                'descripcion_orden' => $actividad['descripcion'] ?? '',
                'actividades' => (string) ($datos['actividades'][$indice]['actividades'] ?? ''),
            ], array_values($actividades), array_keys(array_values($actividades)));
        }

        $datos = array_filter($datos, fn (mixed $valor): bool => $valor !== null && $valor !== '' && $valor !== []);

        return VerificacionCampoSuspension::limpiar($datos, $orden->surveyRegistro?->suspension_ejecutada);
    }

    /** Las fotos deben haberse subido a la carpeta de esta orden. */
    private static function reglaFotoDeLaOrden(OrdenJob $orden): Closure
    {
        $prefijo = 'reportes/'.$orden->numero_orden.'/';

        return function (string $atributo, mixed $valor, Closure $fallar) use ($prefijo): void {
            if (! is_string($valor) || ! str_starts_with($valor, $prefijo) || ! preg_match('/^[A-Za-z0-9._\-\/]+$/D', $valor) || str_contains($valor, '..')) {
                $fallar('La foto no pertenece a esta orden.');
            }
        };
    }
}
