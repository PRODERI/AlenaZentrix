<?php

namespace App\Http\Controllers\Tecnico;

use App\Enums\EstadoOrden;
use App\Enums\TipoServicio;
use App\Http\Controllers\Controller;
use App\Models\OrdenJob;
use App\Models\reportes;
use App\Models\TipoAnomalia;
use App\Models\TipologiaOrden;
use App\Services\RegistroReporteTecnico;
use App\Services\SinSenal\FormularioSinSenal;
use App\Services\survey123\ReglasVerificacionSuspension;
use App\Services\survey123\VerificacionCampoSuspension as Verificacion;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Modo sin señal: reportes de cualquier tipo de orden llenados sin internet.
 *
 * Con señal, el celular descarga las órdenes pendientes del técnico o auditor y los formularios; en el sitio
 * llena el reporte y toma las fotos sin internet, y al recuperar la señal sube los archivos y envía el reporte.
 * Cada envío trae un identificador propio para que reintentarlo no duplique el reporte.
 */
class VisitasSinSenalController extends Controller
{
    /** Estados en los que la orden todavía se puede reportar. */
    private const ESTADOS_REPORTABLES = [EstadoOrden::Asignada, EstadoOrden::EnProgreso];

    /** Archivos que se aceptan como evidencia (Investigación, Gestión y Vigilancia aceptan documentos). */
    private const TIPOS_DE_ARCHIVO = 'jpg,jpeg,png,gif,webp,heic,heif,pdf,doc,docx,xls,xlsx,ppt,pptx';

    /** @var array<string, string> */
    private const SUBTIPOS_AUDITORIA = [
        'visita_calidad_emergencia' => 'Visita de Calidad — Emergencia',
        'visita_calidad_trabajos_varios' => 'Visita de Calidad — Trabajos Varios',
        'visita_calidad_medidores_digitales' => 'Visita de Calidad — Medidores Digitales',
        'visita_calidad_suspensiones' => 'Visita de Calidad — Suspensiones',
    ];

    /** Página que funciona sin señal: no trae datos de clientes, los lee del celular. */
    public function pagina(): View
    {
        return view('tecnico.sin-senal');
    }

    /** Usuario actual y token CSRF fresco, para enviar lo pendiente aunque la página se haya abierto sin señal. */
    public function sesion(Request $request): JsonResponse
    {
        return response()->json([
            'usuario' => (string) $request->user()->id,
            'csrf' => csrf_token(),
        ]);
    }

    /**
     * Órdenes asignadas al usuario que aún se pueden reportar (las de Vigilancia aceptan varios turnos),
     * con los formularios y catálogos para llenarlas sin señal.
     */
    public function visitas(Request $request): JsonResponse
    {
        $user = $request->user();

        $visitas = OrdenJob::query()
            ->with('surveyRegistro')
            ->where('personals_id', $user->personals_id)
            ->whereIn('estado', array_map(fn (EstadoOrden $estado): string => $estado->value, self::ESTADOS_REPORTABLES))
            ->where(fn (Builder $consulta) => $consulta
                ->where('tipo_servicio', TipoServicio::Vigilancia->value)
                ->orWhereDoesntHave('reportes'))
            ->orderBy('fecha_limite')
            ->get()
            ->map(fn (OrdenJob $orden): array => $this->visita($orden))
            ->values();

        return response()->json([
            'usuario' => (string) $user->id,
            'actualizado' => now()->toIso8601String(),
            'visitas' => $visitas,
            'catalogos' => [
                'categorias' => ['comercial' => 'Comercial', 'residencial' => 'Residencial', 'industrial' => 'Industrial'],
                'motivos_no_verificado' => Verificacion::MOTIVOS_NO_VERIFICADO,
                'motivos_sin_acceso' => Verificacion::MOTIVOS_SIN_ACCESO,
                'hallazgos_no_suspendido' => Verificacion::HALLAZGOS_NO_SUSPENDIDO,
                'metodos' => Verificacion::METODOS,
                'estados_sellos' => Verificacion::ESTADOS_SELLOS,
                'quien_atiende' => Verificacion::QUIEN_ATIENDE,
                'motivos_sin_entrevista' => Verificacion::MOTIVOS_SIN_ENTREVISTA,
                'si_no_no_sabe' => Verificacion::SI_NO_NO_SABE,
                'anomalias' => TipoAnomalia::query()->where('activo', true)->orderBy('nombre')->get(['id', 'nombre'])
                    ->map(fn (TipoAnomalia $anomalia): array => ['id' => (string) $anomalia->id, 'nombre' => $anomalia->nombre])
                    ->values(),
                'formularios' => FormularioSinSenal::todos(),
            ],
        ]);
    }

    /** Sube una foto o documento del reporte a la carpeta de la orden y devuelve su ruta. */
    public function subirFoto(Request $request, OrdenJob $orden): JsonResponse
    {
        $this->autorizar($request, $orden);

        // "foto" es el nombre que usaba la primera versión de la página; se acepta para no perder envíos guardados.
        $campo = $request->hasFile('archivo') ? 'archivo' : 'foto';

        $request->validate([
            $campo => ['required', 'file', 'mimes:'.self::TIPOS_DE_ARCHIVO, 'max:10240'],
        ]);

        $path = $request->file($campo)->store('reportes/'.$orden->numero_orden, 's3');

        abort_if($path === false, 500, 'No se pudo guardar el archivo.');

        return response()->json(['path' => $path], 201);
    }

    /** Recibe el reporte llenado sin señal. Reenviar el mismo envío no lo duplica. */
    public function enviar(Request $request, OrdenJob $orden, RegistroReporteTecnico $registro): JsonResponse
    {
        $this->autorizar($request, $orden);

        $request->validate([
            'envio_id' => ['required', 'uuid'],
            'datos' => ['required', 'array'],
            'latitud' => ['nullable', 'numeric', 'between:-90,90'],
            'longitud' => ['nullable', 'numeric', 'between:-180,180'],
        ]);

        $envioId = Str::lower((string) $request->input('envio_id'));

        return DB::transaction(function () use ($request, $orden, $registro, $envioId): JsonResponse {
            $orden = OrdenJob::query()->with('surveyRegistro')->lockForUpdate()->findOrFail($orden->id);

            $yaRecibido = reportes::query()->withoutGlobalScopes()->where('envio_sin_senal_id', $envioId)->first();

            if ($yaRecibido !== null) {
                return (string) $yaRecibido->orden_job_id === (string) $orden->id
                    ? response()->json(['reporte' => $yaRecibido->id, 'ya_recibido' => true])
                    : response()->json(['message' => 'Este envío ya se usó en otra orden. No se envió.'], 409);
            }

            if ($orden->tipo_servicio !== TipoServicio::Vigilancia && $orden->reportes()->exists()) {
                return response()->json(['message' => 'Esta orden ya tiene un reporte. No se envió de nuevo.'], 409);
            }

            if (! in_array($orden->estado, self::ESTADOS_REPORTABLES, true)) {
                return response()->json(['message' => 'La orden ya no está pendiente ('.$orden->estado->label().'). No se envió.'], 409);
            }

            $datos = (array) $request->input('datos');
            $clave = FormularioSinSenal::clave($orden);
            $secciones = [];

            if ($clave === FormularioSinSenal::SUSPENSIONES) {
                $validador = Validator::make($datos, ReglasVerificacionSuspension::reglas($datos, $orden), [], $this->nombresDeCamposSuspensiones());
            } else {
                $secciones = FormularioSinSenal::secciones($clave);
                $datos = FormularioSinSenal::convertir($secciones, $datos);
                $validador = Validator::make(
                    $datos,
                    FormularioSinSenal::reglas($secciones, $datos, $orden),
                    FormularioSinSenal::mensajes($secciones),
                    FormularioSinSenal::nombres($secciones),
                );
            }

            if ($validador->fails()) {
                return response()->json(['message' => 'Faltan datos o hay datos inválidos.', 'errors' => $validador->errors()], 422);
            }

            $datos = $clave === FormularioSinSenal::SUSPENSIONES
                ? ReglasVerificacionSuspension::normalizar($datos, $orden)
                : FormularioSinSenal::normalizar($secciones, $datos, $orden);

            $reporte = $registro->registrar(
                $orden,
                $datos,
                $request->user()->personals_id,
                $this->coordenada($request->input('latitud')),
                $this->coordenada($request->input('longitud')),
                $envioId,
            );

            return response()->json(['reporte' => $reporte->id, 'ya_recibido' => false], 201);
        });
    }

    /**
     * Datos de la orden que ve quien la reporta. En Suspensiones, por ser una verificación a ciegas,
     * no se incluye la lectura, la serie ni el método que reportó el técnico.
     *
     * @return array<string, mixed>
     */
    private function visita(OrdenJob $orden): array
    {
        $clave = FormularioSinSenal::clave($orden);
        $registro = $orden->surveyRegistro;
        $vieneDeSurvey = $orden->survey_registro_id !== null;
        $mostrar = fn (?string $valor): bool => ! $vieneDeSurvey || filled($valor);

        $visita = [
            'id' => (string) $orden->id,
            'numero_orden' => $orden->numero_orden,
            'formulario' => $clave,
            'varios_reportes' => $orden->tipo_servicio === TipoServicio::Vigilancia,
            'tipo' => $orden->tipo_servicio->label(),
            'subtipo' => self::SUBTIPOS_AUDITORIA[$orden->tipo_auditoria_campo] ?? $orden->tipo_servicio->label(),
            'estado' => $orden->estado->label(),
            'fecha_limite' => $orden->fecha_limite?->format('d/m/Y'),
            'contrato' => $orden->contrato,
            'tecnico' => $orden->tecnico,
            'cliente' => $mostrar($orden->cliente) ? $orden->cliente : null,
            'direccion' => $mostrar($orden->direccion) ? $orden->direccion : null,
            'barrio' => $mostrar($orden->barrio) ? $orden->barrio : null,
            'comentario_usuario' => $orden->comentario_usuario,
            'comentario_tecnico' => $mostrar($orden->comentario_tecnico) ? ($orden->comentario_tecnico ?: null) : null,
            'tipo_gestion_legal' => $orden->tipo_servicio === TipoServicio::GestionLegal
                ? (TipologiaOrden::find($orden->tipo_gestion_legal)?->nombre ?? $orden->tipo_gestion_legal)
                : null,
            'actividades' => collect($orden->actividades ?? [])->map(fn (array $actividad): string => (string) ($actividad['descripcion'] ?? ''))->values(),
        ];

        if ($clave !== FormularioSinSenal::SUSPENSIONES) {
            return $visita;
        }

        return [
            ...$visita,
            'ot_original' => $vieneDeSurvey ? ($registro?->orden_trabajo ?? '—') : null,
            'comentario_tecnico' => $mostrar($orden->comentario_tecnico) ? ($orden->comentario_tecnico ?: '—') : null,
            'tecnico_ejecuto' => $registro?->suspension_ejecutada,
            'reporte_del_tecnico' => $registro?->suspension_ejecutada === false ? Verificacion::reporteDelTecnicoNoEjecutado($registro) : null,
            'exige_serie_medidor' => filled($orden->serie_medidor_referencia),
        ];
    }

    /** Solo quien tiene asignada la orden puede subir archivos o enviar su reporte. */
    private function autorizar(Request $request, OrdenJob $orden): void
    {
        abort_unless(
            $orden->personals_id !== null && (string) $orden->personals_id === (string) $request->user()->personals_id,
            403,
            'Esta orden no está asignada a ti.',
        );
    }

    private function coordenada(mixed $valor): ?string
    {
        return is_numeric($valor) ? Str::limit((string) $valor, 20, '') : null;
    }

    /** @return array<string, string> */
    private function nombresDeCamposSuspensiones(): array
    {
        return [
            'categoria_campo' => 'categoría',
            'predio_verificado' => '¿pudiste verificar el predio?',
            'motivo_no_verificado' => 'motivo por el que no se pudo verificar',
            'detalle_no_verificado' => 'explicación',
            'suspension_ejecutada' => '¿el servicio está suspendido?',
            'metodo_suspension' => 'método de suspensión',
            'serie_sonda' => 'serie de la sonda',
            'serie_caps' => 'serie del CAPS',
            'hallazgo_no_suspendido' => '¿qué encontraste?',
            'detalle_hallazgo' => 'descripción de lo encontrado',
            'era_posible_ejecutar' => '¿era posible ejecutar la suspensión?',
            'detalle_posible_ejecutar' => 'explicación',
            'hay_fuga_gas' => '¿detectaste fuga de gas?',
            'acceso_medidor' => '¿tuviste acceso al medidor?',
            'motivo_sin_acceso' => 'motivo por el que no tuviste acceso',
            'serie_medidor' => 'serie del medidor',
            'lectura_medidor' => 'lectura del medidor',
            'estado_sellos' => 'estado de los sellos',
            'quien_atiende' => '¿quién atendió?',
            'hablo_con_usuario' => '¿fue posible hablar con el usuario?',
            'motivo_sin_entrevista' => '¿por qué no fue posible?',
            'fotos_fachada' => 'fotos de la fachada',
            'fotos_lectura' => 'foto de la lectura',
            'fotos_suspension' => 'fotos de la suspensión',
            'fotos_medidor' => 'fotos de los sellos y del medidor',
            'fotos_no_ejecucion' => 'evidencia fotográfica',
        ];
    }
}
