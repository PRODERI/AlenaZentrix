<?php

namespace App\Services\SinSenal;

use App\Enums\TipoServicio;
use App\Models\Convencion;
use App\Models\MarcaMedidor;
use App\Models\MarcaRegulador;
use App\Models\OrdenJob;
use App\Models\ResultadoReporte;
use App\Models\TipoAnomalia;
use App\Models\TipoComercio;
use App\Models\TipoImposibilidad;
use App\Models\TipoNotificacionAlerta;
use App\Models\TipoRegulador;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Formularios del modo sin señal: las mismas preguntas del formulario web (ReporteCreate) escritas como datos,
 * para que el celular las muestre sin internet y el servidor las valide igual al recibir el reporte.
 *
 * Cada campo dice su tipo, cuándo se ve (`visible`) y cuándo es obligatorio (`requerido`). Una condición es
 * un mapa campo => valor que se cumple cuando todas las respuestas coinciden, p. ej. ['hay_fuga_gas' => true].
 * Si cambias el formulario web, cambia también este archivo.
 *
 * La Visita de Calidad — Suspensiones tiene su propio formulario (ReglasVerificacionSuspension).
 */
class FormularioSinSenal
{
    public const SUSPENSIONES = 'suspensiones';

    public const MAXIMO_ARCHIVOS = 10;

    /** Tamaño máximo de una firma (imagen PNG en base64). */
    private const MAXIMO_FIRMA = 700_000;

    /** Clave del formulario que corresponde a la orden. */
    public static function clave(OrdenJob $orden): string
    {
        return match ($orden->tipo_servicio) {
            TipoServicio::Fraudes,
            TipoServicio::RevisionMedidores => 'fraudes',
            TipoServicio::Investigacion => 'investigacion',
            TipoServicio::GestionLegal => 'gestion_legal',
            TipoServicio::Gestion_Riesgo => 'gestion_riesgo',
            TipoServicio::Vigilancia => 'vigilancia',
            TipoServicio::AuditoriaCampo => match ($orden->tipo_auditoria_campo) {
                'visita_calidad_suspensiones' => self::SUSPENSIONES,
                'visita_calidad_medidores_digitales' => 'auditoria_medidores',
                default => 'auditoria_campo',
            },
        };
    }

    /**
     * Todos los formularios (menos Suspensiones), para guardarlos en el celular.
     *
     * @return array<string, array{secciones: array<int, array<string, mixed>>}>
     */
    public static function todos(): array
    {
        $catalogos = self::catalogos();

        return [
            'fraudes' => ['secciones' => self::fraudes($catalogos)],
            'investigacion' => ['secciones' => self::investigacion($catalogos)],
            'gestion_legal' => ['secciones' => self::gestionLegal()],
            'gestion_riesgo' => ['secciones' => self::gestionRiesgo()],
            'vigilancia' => ['secciones' => self::vigilancia($catalogos)],
            'auditoria_campo' => ['secciones' => self::auditoriaCampo(false)],
            'auditoria_medidores' => ['secciones' => self::auditoriaCampo(true)],
        ];
    }

    /** @return array<int, array<string, mixed>> */
    public static function secciones(string $clave): array
    {
        return self::todos()[$clave]['secciones'] ?? [];
    }

    // ─── Validación y limpieza en el servidor ───────────────────────────────────────────

    /**
     * Convierte las respuestas que llegan del celular al tipo de cada campo (Sí/No a booleano, etc.).
     * Los valores que no se pueden convertir se dejan como vienen para que la validación los rechace.
     *
     * @param  array<int, array<string, mixed>>  $secciones
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    public static function convertir(array $secciones, array $datos): array
    {
        $valores = [];

        foreach (self::campos($secciones) as $campo) {
            $nombre = $campo['campo'];

            if (! array_key_exists($nombre, $datos)) {
                continue;
            }

            $valor = $datos[$nombre];

            $valores[$nombre] = match ($campo['tipo']) {
                'sino' => is_bool($valor) ? $valor : (filter_var($valor, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? $valor),
                'texto', 'tel', 'area', 'url', 'select', 'fecha', 'hora', 'fecha_hora', 'firma' => is_string($valor) ? (trim($valor) === '' ? null : trim($valor)) : $valor,
                default => $valor,
            };
        }

        // Los Sí/No que se ven y no se respondieron quedan en No, como en el formulario web.
        foreach (self::campos($secciones) as $campo) {
            if ($campo['tipo'] === 'sino' && ! isset($valores[$campo['campo']])) {
                $valores[$campo['campo']] = false;
            }
        }

        return $valores;
    }

    /**
     * Reglas de validación de las preguntas que se ven con estas respuestas.
     *
     * @param  array<int, array<string, mixed>>  $secciones
     * @param  array<string, mixed>  $valores  respuestas ya convertidas
     * @return array<string, array<int, mixed>>
     */
    public static function reglas(array $secciones, array $valores, OrdenJob $orden): array
    {
        $reglas = [];

        foreach (self::camposVisibles($secciones, $valores) as $campo) {
            $nombre = $campo['campo'];
            $requerido = self::cumple($campo['requerido'] ?? false, $valores);
            $base = [$requerido ? 'required' : 'nullable'];

            switch ($campo['tipo']) {
                case 'texto':
                case 'tel':
                    $reglas[$nombre] = [...$base, 'string', 'max:'.($campo['maximo'] ?? 255)];
                    break;

                case 'area':
                    $reglas[$nombre] = [...$base, 'string', 'max:10000'];
                    break;

                case 'url':
                    $reglas[$nombre] = [...$base, 'url', 'max:500'];
                    break;

                case 'urls':
                    $reglas[$nombre] = [...$base, 'array', 'max:20'];
                    $reglas[$nombre.'.*'] = ['string', 'url', 'max:500'];
                    break;

                case 'select':
                    $reglas[$nombre] = [...$base, Rule::in(self::valoresDeOpciones($campo))];
                    break;

                case 'multiple':
                    $reglas[$nombre] = [...$base, 'array'];
                    $reglas[$nombre.'.*'] = [Rule::in(self::valoresDeOpciones($campo))];
                    break;

                case 'sino':
                    $reglas[$nombre] = ($campo['aceptado'] ?? false) ? ['accepted'] : ['required', 'boolean'];
                    break;

                case 'fecha':
                    $reglas[$nombre] = [...$base, 'date_format:Y-m-d'];
                    break;

                case 'hora':
                    $reglas[$nombre] = [...$base, 'date_format:H:i,H:i:s'];
                    break;

                case 'fecha_hora':
                    $reglas[$nombre] = [...$base, 'date_format:Y-m-d\TH:i,Y-m-d\TH:i:s,Y-m-d H:i,Y-m-d H:i:s'];
                    break;

                case 'firma':
                    $reglas[$nombre] = [...$base, 'string', 'starts_with:data:image/png;base64,', 'max:'.self::MAXIMO_FIRMA];
                    break;

                case 'archivos':
                    $maximo = ($campo['unico'] ?? false) ? 1 : ($campo['maximo'] ?? self::MAXIMO_ARCHIVOS);
                    $reglas[$nombre] = [...$base, 'array', 'max:'.$maximo];
                    $reglas[$nombre.'.*'] = ['string', 'max:500', self::reglaArchivoDeLaOrden($orden)];
                    break;

                case 'actividades':
                    if (collect($orden->actividades ?? [])->isNotEmpty()) {
                        $reglas[$nombre] = ['required', 'array', 'size:'.count($orden->actividades)];
                        $reglas[$nombre.'.*.actividades'] = ['required', 'string', 'max:10000'];
                    }
                    break;
            }
        }

        return $reglas;
    }

    /** @return array<string, string> mensajes propios (p. ej. la autorización del usuario) */
    public static function mensajes(array $secciones): array
    {
        $mensajes = [
            'actividades.*.actividades.required' => 'Escribe lo que hiciste o encontraste en cada actividad.',
        ];

        foreach (self::campos($secciones) as $campo) {
            if (isset($campo['mensaje'])) {
                $mensajes[$campo['campo'].'.accepted'] = $campo['mensaje'];
            }
        }

        return $mensajes;
    }

    /** @return array<string, string> nombres de los campos para los mensajes de error */
    public static function nombres(array $secciones): array
    {
        return collect(self::campos($secciones))
            ->mapWithKeys(fn (array $campo): array => [$campo['campo'] => Str::lower($campo['etiqueta'])])
            ->all();
    }

    /**
     * Deja solo las respuestas de las preguntas que se ven, en el formato que guarda el formulario web.
     *
     * @param  array<int, array<string, mixed>>  $secciones
     * @param  array<string, mixed>  $valores  respuestas ya validadas
     * @return array<string, mixed>
     */
    public static function normalizar(array $secciones, array $valores, OrdenJob $orden): array
    {
        $datos = [];

        foreach (self::camposVisibles($secciones, $valores) as $campo) {
            $nombre = $campo['campo'];
            $valor = $valores[$nombre] ?? null;

            switch ($campo['tipo']) {
                case 'actividades':
                    $respuestas = array_values(is_array($valor) ? $valor : []);
                    $datos[$nombre] = collect($orden->actividades ?? [])
                        ->values()
                        ->map(fn (array $actividad, int $indice): array => [
                            'descripcion_orden' => (string) ($actividad['descripcion'] ?? ''),
                            'actividades' => trim((string) ($respuestas[$indice]['actividades'] ?? '')),
                            'uuid' => (string) Str::uuid(),
                        ])
                        ->all();
                    break;

                case 'archivos':
                    $rutas = array_values(array_filter((array) $valor, 'is_string'));
                    $datos[$nombre] = ($campo['unico'] ?? false) ? ($rutas[0] ?? null) : $rutas;
                    break;

                case 'hora':
                    $datos[$nombre] = filled($valor) ? Carbon::parse($valor)->format('H:i:s') : null;
                    break;

                case 'fecha_hora':
                    $datos[$nombre] = filled($valor) ? Carbon::parse(str_replace('T', ' ', $valor))->format('Y-m-d H:i:s') : null;
                    break;

                case 'urls':
                    $datos[$nombre] = array_values(array_filter((array) $valor, 'filled'));
                    break;

                case 'sino':
                    $datos[$nombre] = (bool) $valor;
                    break;

                default:
                    $datos[$nombre] = $valor;
            }
        }

        return $datos;
    }

    // ─── Formularios (mismas preguntas que ReporteCreate) ───────────────────────────────────────────

    /**
     * @param  array<string, array<int, array{0: string, 1: string}>>  $c
     * @return array<int, array<string, mixed>>
     */
    private static function fraudes(array $c): array
    {
        $fuga = ['hay_fuga_gas' => true];

        return [
            self::seccion('1. Datos de la Orden', [
                self::campo('nombre_comercio', 'texto', 'Nombre del Comercio', ['requerido' => true]),
                self::campo('tipo_comercio_id', 'select', 'Tipo de Comercio Encontrado', ['opciones' => $c['tipos_comercio'], 'requerido' => true]),
            ]),
            self::seccion('2. Información del Medidor', [
                self::campo('numero_medidor', 'texto', 'Número de Medidor Encontrado', ['ayuda' => 'Ingresa el número del medidor que encontraste en el sitio']),
                self::campo('coincide_medidor', 'sino', '¿Coincide con el medidor asignado?'),
                self::campo('lectura', 'texto', 'Lectura del Medidor'),
                self::campo('marca_regulador_id', 'select', 'Descripción del Medidor', ['opciones' => $c['marcas_regulador']]),
            ]),
            self::seccion('3. Configuración Técnica', [
                self::campo('tipo_regulador_id', 'select', 'Tipo de Presión', ['opciones' => $c['tipos_regulador']]),
                self::campo('marca_medidor_id', 'select', 'Marca del Medidor', ['opciones' => $c['marcas_medidor']]),
                self::campo('tipo_notificacion_alerta_id', 'select', 'Notificación de Alertas', ['opciones' => $c['notificaciones_alerta'], 'vacio' => 'Sin Alertas']),
            ]),
            self::seccion('4. Detección de Anomalías', [
                self::campo('anomalia', 'multiple', 'Anomalías Detectadas', ['opciones' => $c['anomalias']]),
                self::campo('tipo_imposibilidad_id', 'select', '¿Hubo Imposibilidad?', ['opciones' => $c['imposibilidades'], 'vacio' => 'Ninguna']),
            ]),
            self::seccion('5. Incidencias Detectadas', [
                self::campo('hay_fuga_gas', 'sino', 'Hay Fuga de Gas', ['ayuda' => 'Detecta fugas o escapes de gas', 'colores' => ['si' => 'rojo', 'no' => 'verde']]),
                self::campo('foto_detector_fuga', 'archivos', 'Foto del detector de fuga', ['ayuda' => 'Toma o sube una foto del detector cuando se detecte fuga de gas', 'unico' => true, 'visible' => $fuga, 'requerido' => $fuga]),
                self::campo('excede_capacidad', 'sino', 'Excede Capacidad', ['ayuda' => 'La instalación supera capacidad permitida', 'colores' => ['si' => 'rojo', 'no' => 'verde']]),
            ]),
            self::seccion('6. Observaciones', [
                self::campo('observaciones', 'area', 'Comentarios Adicionales', ['placeholder' => 'Agrega aquí cualquier observación importante sobre la inspección...', 'filas' => 4]),
            ]),
            self::seccion('7. Fotos Evidencias', [
                self::campo('imagenes', 'archivos', 'Imágenes'),
                self::campo('video', 'url', 'URL del Video'),
            ]),
        ];
    }

    /**
     * @param  array<string, array<int, array{0: string, 1: string}>>  $c
     * @return array<int, array<string, mixed>>
     */
    private static function investigacion(array $c): array
    {
        $acompanado = ['acompanamiento_tecnico' => true];
        $persona = ['tipo_investigado' => 'persona'];
        $comercio = ['tipo_investigado' => 'comercio'];

        return [
            self::seccion('1. Datos del Reporte', [
                self::campo('convencion_id', 'select', 'Convención', ['opciones' => $c['convenciones'], 'requerido' => true]),
                self::campo('acompanamiento_tecnico', 'sino', '¿Hubo acompañamiento técnico?'),
            ]),
            self::seccion('1b. Datos del Acompañante Técnico', [
                self::campo('acompanante_nombre', 'texto', 'Nombre completo', ['requerido' => true]),
                self::campo('acompanante_identificacion', 'texto', 'Identificación', ['requerido' => true, 'maximo' => 50]),
                self::campo('acompanante_cargo', 'texto', 'Cargo / Empresa', ['requerido' => true]),
                self::campo('acompanante_cuadrilla', 'texto', 'Código de Cuadrilla', ['maximo' => 100]),
            ], $acompanado),
            self::seccion('2. Persona o Comercio Investigado', [
                self::campo('tipo_investigado', 'select', 'Tipo de Investigado', ['opciones' => [['persona', 'Persona'], ['comercio', 'Comercio / Establecimiento']], 'requerido' => true]),
                self::campo('nombre_investigado', 'texto', 'Nombre completo', ['visible' => $persona]),
                self::campo('identificacion', 'texto', 'Identificación (CC / Pasaporte)', ['maximo' => 50, 'visible' => $persona]),
                self::campo('descripcion_fisica', 'area', 'Descripción Física', ['visible' => $persona]),
                self::campo('nombre_comercio_inv', 'texto', 'Nombre del Comercio / Establecimiento', ['visible' => $comercio]),
                self::campo('tipo_comercio_inv_id', 'select', 'Tipo de Comercio', ['opciones' => $c['tipos_comercio'], 'visible' => $comercio]),
            ]),
            self::seccion('3. Actividad Realizada', [
                self::campo('actividades', 'actividades', 'Actividades Realizadas', ['respuesta' => 'Respuesta del investigador']),
            ]),
            self::seccion('4. Resultado', [
                self::campo('resultado_reporte_id', 'select', 'Resultado de la Investigación', ['opciones' => $c['resultados']]),
            ]),
            self::seccion('5. Observaciones', [
                self::campo('observaciones', 'area', 'Novedades / Observaciones', ['placeholder' => 'Describe los hallazgos y novedades de la investigación...', 'filas' => 4]),
            ]),
            self::seccion('6. Evidencias', [
                self::campo('imagenes', 'archivos', 'Imágenes', ['acepta' => 'documentos']),
                self::campo('video', 'url', 'URL del Video'),
            ]),
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private static function gestionLegal(): array
    {
        return [
            self::seccion('1. Datos de la Actividad', [
                self::campo('fecha_ejecucion', 'fecha', 'Fecha de Ejecución', ['requerido' => true]),
                self::campo('departamento', 'texto', 'Departamento'),
                self::campo('municipio', 'texto', 'Municipio'),
                self::campo('radio_objetivo', 'texto', 'Radio del Objetivo'),
            ]),
            self::seccion('2. Actividad Realizada', [
                self::campo('actividades', 'actividades', 'Actividades Por Realizar', ['respuesta' => 'Respuesta del Investigador']),
            ]),
            self::seccion('3. Observaciones', [
                self::campo('observaciones', 'area', 'Novedades / Observaciones', ['placeholder' => 'Describe el desarrollo de la actividad...', 'filas' => 4]),
            ]),
            self::seccion('4. Evidencias', [
                self::campo('imagenes', 'archivos', 'Imágenes / Archivos', ['acepta' => 'documentos']),
                self::campo('video', 'url', 'URL del Video'),
            ]),
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private static function gestionRiesgo(): array
    {
        return [
            self::seccion('1. Actividad Realizada', [
                self::campo('actividades', 'actividades', 'Actividades Realizadas', ['respuesta' => 'Respuesta del técnico']),
            ]),
            self::seccion('2. Observaciones', [
                self::campo('observaciones', 'area', 'Novedades / Observaciones', ['placeholder' => 'Describe los hallazgos y novedades de la gestión de riesgo...', 'filas' => 4]),
            ]),
            self::seccion('3. Evidencias', [
                self::campo('imagenes', 'archivos', 'Archivos / Evidencias', ['acepta' => 'documentos', 'ayuda' => 'Acepta imágenes, PDF, Word, Excel y PowerPoint (máx. 10 MB por archivo)']),
                self::campo('video', 'url', 'URL del Video'),
            ]),
        ];
    }

    /**
     * @param  array<string, array<int, array{0: string, 1: string}>>  $c
     * @return array<int, array<string, mixed>>
     */
    private static function vigilancia(array $c): array
    {
        $novedad = ['hay_novedad' => true];

        return [
            self::seccion('1. Turno', [
                self::campo('fecha_turno', 'fecha', 'Fecha del Turno', ['requerido' => true]),
                self::campo('hora_inicio', 'hora', 'Hora de Inicio', ['requerido' => true]),
                self::campo('hora_fin', 'hora', 'Hora de Fin', ['requerido' => true]),
            ]),
            self::seccion('2. Novedades', [
                self::campo('hay_novedad', 'sino', '¿Hay novedades?', ['ayuda' => 'Indica si hubo novedades durante el turno']),
                self::campo('descripcion_novedad', 'area', 'Descripción de las Novedades', ['placeholder' => 'Detalla las novedades observadas durante el turno...', 'filas' => 4, 'visible' => $novedad, 'requerido' => $novedad]),
                self::campo('hay_reincidencia', 'sino', '¿Hay reincidencia detectada?', ['visible' => $novedad]),
            ]),
            self::seccion('3. Resultado', [
                self::campo('resultado_reporte_id', 'select', 'Resultado del Turno', ['opciones' => $c['resultados']]),
            ]),
            self::seccion('4. Observaciones', [
                self::campo('observaciones', 'area', 'Observaciones Generales', ['placeholder' => 'Observaciones generales del turno...', 'filas' => 4]),
            ]),
            self::seccion('5. Evidencias', [
                self::campo('imagenes', 'archivos', 'Imágenes', ['acepta' => 'documentos']),
                self::campo('video', 'url', 'URL del Video'),
            ]),
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private static function auditoriaCampo(bool $esMedidoresDigitales): array
    {
        $secciones = [
            self::seccion('Datos de Quién Atiende la Visita', [
                self::campo('nombre_atiende', 'texto', 'Nombre', ['requerido' => true]),
                self::campo('vinculo_usuario', 'select', 'Vínculo con el usuario', ['opciones' => [['titular', 'Titular'], ['familiar', 'Familiar'], ['vecino', 'Vecino'], ['otro', 'Otro']]]),
                self::campo('celular_atiende', 'tel', 'Celular', ['maximo' => 20]),
                self::campo('fecha_hora_atencion', 'fecha_hora', 'Fecha y Hora de Atención', ['requerido' => true]),
            ]),
        ];

        if ($esMedidoresDigitales) {
            $secciones[] = self::seccion('Validación y Hallazgos — Medidores Digitales', [
                self::campo('tecnico_atendio_medidor', 'texto', 'Técnico que atendió', ['requerido' => true]),
                self::campo('numero_medidor_instalado', 'texto', 'Número de medidor instalado', ['requerido' => true, 'maximo' => 100]),
                self::campo('resultado_medidor', 'select', 'Resultado de la auditoría', ['opciones' => [['conforme', 'Conforme'], ['no_conforme', 'No conforme'], ['seguimiento_urgente', 'Requiere seguimiento urgente']], 'requerido' => true]),
                self::campo('solicito_dinero_medidor', 'sino', '¿Solicitó, insinuó o recibió dinero?'),
                self::campo('gestion_conforme_medidor', 'sino', '¿Gestión conforme a procedimientos?'),
                self::campo('requiere_seguimiento_medidor', 'sino', '¿Requiere seguimiento?'),
                self::campo('informo_gratuidad_medidor', 'sino', '¿Informó gratuidad medidor/instalación?'),
                self::campo('hallazgos_medidor', 'area', 'Hallazgos / observaciones'),
            ]);
        } else {
            $fuga = ['se_detecto_fuga' => true];
            $materiales = ['se_usaron_materiales' => true];
            $costo = ['usuario_asumio_costo' => true];

            array_push($secciones,
                self::seccion('Validación de la Atención y Ejecución', [
                    self::campo('recibio_visita', 'sino', '¿Recibió la visita del técnico?'),
                    self::campo('se_realizo_revision', 'sino', '¿Se realizó revisión técnica o trabajos?'),
                    self::campo('fecha_ejecucion', 'fecha', 'Fecha de ejecución'),
                    self::campo('tiempo_ejecucion', 'texto', 'Tiempo aproximado de ejecución', ['placeholder' => 'Ej: 2 horas', 'maximo' => 100]),
                    self::campo('descripcion_trabajo', 'area', 'Descripción del trabajo / reparación realizada'),
                ]),
                self::seccion('Hallazgos Técnicos y Validación Física', [
                    self::campo('se_detecto_fuga', 'sino', '¿Se detectó fuga o falla?', ['colores' => ['si' => 'rojo', 'no' => 'verde']]),
                    self::campo('ppm', 'texto', 'Medición PPM', ['maximo' => 50, 'visible' => $fuga]),
                    self::campo('vol_porcentaje', 'texto', 'VOL %', ['maximo' => 50, 'visible' => $fuga]),
                    self::campo('problema_persiste', 'sino', '¿Actualmente el problema persiste?'),
                    self::campo('evidencia_reparacion', 'sino', '¿Se evidencia la reparación en el punto?'),
                    self::campo('servicio_correcto', 'sino', '¿El servicio funciona correctamente?'),
                ]),
                self::seccion('Materiales y Cobros', [
                    self::campo('se_usaron_materiales', 'sino', '¿Se utilizaron materiales?'),
                    self::campo('quien_suministro_materiales', 'select', '¿Quién suministró los materiales?', ['opciones' => [['tecnico', 'Técnico'], ['usuario', 'Usuario'], ['empresa', 'Empresa']], 'visible' => $materiales]),
                    self::campo('usuario_asumio_costo', 'sino', '¿El usuario asumió algún costo?'),
                    self::campo('valor_pagado', 'texto', 'Valor pagado', ['maximo' => 100, 'visible' => $costo]),
                    self::campo('medio_pago', 'select', 'Medio de pago', ['opciones' => [['efectivo', 'Efectivo'], ['transferencia', 'Transferencia']], 'visible' => $costo]),
                    self::campo('entrego_factura', 'sino', '¿Se entregó factura, IVT o soporte de cobro?'),
                ]),
                self::seccion('Trazabilidad y Contradicción', [
                    self::campo('tecnico_dejo_documento', 'texto', '¿El técnico dejó algún documento (IVT, certificado)?'),
                    self::campo('informaron_no_estaba', 'sino', '¿Le informaron erróneamente que no estaba en la vivienda?'),
                ]),
            );
        }

        array_push($secciones,
            self::seccion('Autorización y Firmas', [
                self::campo('autoriza', 'sino', '¿El usuario autoriza la recolección de esta información?', [
                    'aceptado' => true,
                    'mensaje' => 'Debes contar con la autorización del usuario para enviar el reporte.',
                ]),
                self::campo('cedula_usuario', 'texto', 'Cédula del Usuario', ['requerido' => true, 'maximo' => 20]),
                self::campo('cedula_auditor', 'texto', 'Cédula del Auditor', ['requerido' => true, 'maximo' => 20]),
                self::campo('firma_usuario', 'firma', 'Firma del Usuario'),
                self::campo('firma_auditor', 'firma', 'Firma del Auditor'),
            ]),
            self::seccion('Observaciones', [
                self::campo('observaciones', 'area', 'Observaciones', ['placeholder' => 'Observaciones adicionales...', 'filas' => 4]),
            ]),
            self::seccion('Soporte Fotográfico y Evidencias', [
                self::campo('imagenes', 'archivos', 'Fotos'),
                self::campo('urls_evidencia', 'urls', 'URLs de evidencia / documentos', ['ayuda' => 'Escribe un link por línea (documentos, Google Drive, etc.).']),
            ]),
        );

        return $secciones;
    }

    // ─── Utilidades ───────────────────────────────────────────

    /**
     * @param  array<int, array<string, mixed>>  $campos
     * @param  array<string, mixed>|null  $visible
     * @return array<string, mixed>
     */
    private static function seccion(string $titulo, array $campos, ?array $visible = null): array
    {
        return array_filter(['titulo' => $titulo, 'visible' => $visible, 'campos' => $campos], fn (mixed $valor): bool => $valor !== null);
    }

    /**
     * @param  array<string, mixed>  $opciones
     * @return array<string, mixed>
     */
    private static function campo(string $campo, string $tipo, string $etiqueta, array $opciones = []): array
    {
        return ['campo' => $campo, 'tipo' => $tipo, 'etiqueta' => $etiqueta, ...$opciones];
    }

    /** @return array<string, array<int, array{0: string, 1: string}>> */
    private static function catalogos(): array
    {
        return [
            'tipos_comercio' => self::catalogo(TipoComercio::class),
            'marcas_regulador' => self::catalogo(MarcaRegulador::class),
            'tipos_regulador' => self::catalogo(TipoRegulador::class),
            'marcas_medidor' => self::catalogo(MarcaMedidor::class),
            'notificaciones_alerta' => self::catalogo(TipoNotificacionAlerta::class),
            'anomalias' => self::catalogo(TipoAnomalia::class),
            'imposibilidades' => self::catalogo(TipoImposibilidad::class),
            'convenciones' => self::catalogo(Convencion::class),
            'resultados' => self::catalogo(ResultadoReporte::class),
        ];
    }

    /**
     * Opciones activas de un catálogo, ordenadas por nombre: [[id, nombre], ...].
     *
     * @param  class-string<Model>  $modelo
     * @return array<int, array{0: string, 1: string}>
     */
    private static function catalogo(string $modelo): array
    {
        return $modelo::query()
            ->where('activo', true)
            ->orderBy('nombre')
            ->get(['id', 'nombre'])
            ->map(fn (Model $registro): array => [(string) $registro->getKey(), (string) $registro->getAttribute('nombre')])
            ->values()
            ->all();
    }

    /**
     * @param  array<int, array<string, mixed>>  $secciones
     * @return array<int, array<string, mixed>>
     */
    private static function campos(array $secciones): array
    {
        return collect($secciones)->flatMap(fn (array $seccion): array => $seccion['campos'])->values()->all();
    }

    /**
     * @param  array<int, array<string, mixed>>  $secciones
     * @param  array<string, mixed>  $valores
     * @return array<int, array<string, mixed>>
     */
    private static function camposVisibles(array $secciones, array $valores): array
    {
        return collect($secciones)
            ->filter(fn (array $seccion): bool => self::cumple($seccion['visible'] ?? true, $valores))
            ->flatMap(fn (array $seccion): array => $seccion['campos'])
            ->filter(fn (array $campo): bool => self::cumple($campo['visible'] ?? true, $valores))
            ->values()
            ->all();
    }

    /**
     * @param  bool|array<string, mixed>  $condicion
     * @param  array<string, mixed>  $valores
     */
    private static function cumple(bool|array $condicion, array $valores): bool
    {
        if (is_bool($condicion)) {
            return $condicion;
        }

        foreach ($condicion as $campo => $esperado) {
            if (($valores[$campo] ?? null) !== $esperado) {
                return false;
            }
        }

        return true;
    }

    /** @return array<int, string> */
    private static function valoresDeOpciones(array $campo): array
    {
        return array_map(fn (array $opcion): string => $opcion[0], $campo['opciones'] ?? []);
    }

    /** Los archivos deben haberse subido a la carpeta de la propia orden. */
    private static function reglaArchivoDeLaOrden(OrdenJob $orden): \Closure
    {
        $carpeta = 'reportes/'.$orden->numero_orden.'/';

        return function (string $atributo, mixed $valor, \Closure $falla) use ($carpeta): void {
            if (! is_string($valor) || ! str_starts_with($valor, $carpeta) || str_contains($valor, '..')) {
                $falla('El archivo no pertenece a esta orden.');
            }
        };
    }
}
