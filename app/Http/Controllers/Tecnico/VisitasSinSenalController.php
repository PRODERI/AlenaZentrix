<?php

namespace App\Http\Controllers\Tecnico;

use App\Enums\EstadoOrden;
use App\Http\Controllers\Controller;
use App\Models\OrdenJob;
use App\Models\reportes;
use App\Models\TipoAnomalia;
use App\Services\RegistroReporteAuditoriaCampo;
use App\Services\survey123\ReglasVerificacionSuspension;
use App\Services\survey123\VerificacionCampoSuspension as Verificacion;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Modo sin señal de la Visita de Calidad — Suspensiones.
 *
 * Con señal, el celular del auditor descarga sus visitas pendientes; en el sitio llena el formulario y toma
 * las fotos sin internet, y al recuperar la señal sube las fotos y envía el reporte. El envío trae un
 * identificador propio para que reintentarlo no duplique el reporte.
 */
class VisitasSinSenalController extends Controller
{
    public const SUBTIPO = 'visita_calidad_suspensiones';

    /** Estados en los que la visita todavía se puede reportar. */
    private const ESTADOS_REPORTABLES = [EstadoOrden::Asignada, EstadoOrden::EnProgreso];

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

    /** Visitas de Suspensiones asignadas al auditor que aún no tienen reporte, con lo necesario para llenarlas. */
    public function visitas(Request $request): JsonResponse
    {
        $user = $request->user();

        $visitas = OrdenJob::query()
            ->with('surveyRegistro')
            ->where('personals_id', $user->personals_id)
            ->where('tipo_auditoria_campo', self::SUBTIPO)
            ->whereIn('estado', array_map(fn (EstadoOrden $estado): string => $estado->value, self::ESTADOS_REPORTABLES))
            ->whereDoesntHave('reportes')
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
                'hallazgos_no_suspendido' => Verificacion::HALLAZGOS_NO_SUSPENDIDO,
                'metodos' => Verificacion::METODOS,
                'estados_sellos' => Verificacion::ESTADOS_SELLOS,
                'quien_atiende' => Verificacion::QUIEN_ATIENDE,
                'motivos_sin_entrevista' => Verificacion::MOTIVOS_SIN_ENTREVISTA,
                'si_no_no_sabe' => Verificacion::SI_NO_NO_SABE,
                'anomalias' => TipoAnomalia::query()->where('activo', true)->orderBy('nombre')->get(['id', 'nombre'])
                    ->map(fn (TipoAnomalia $anomalia): array => ['id' => (string) $anomalia->id, 'nombre' => $anomalia->nombre])
                    ->values(),
            ],
        ]);
    }

    /** Sube una foto de la visita a la carpeta de la orden y devuelve su ruta. */
    public function subirFoto(Request $request, OrdenJob $orden): JsonResponse
    {
        $this->autorizar($request, $orden);

        $request->validate([
            'foto' => ['required', 'file', 'image', 'max:10240'],
        ]);

        $path = $request->file('foto')->store('reportes/'.$orden->numero_orden, 's3');

        abort_if($path === false, 500, 'No se pudo guardar la foto.');

        return response()->json(['path' => $path], 201);
    }

    /** Recibe el reporte llenado sin señal. Reenviar el mismo envío no lo duplica. */
    public function enviar(Request $request, OrdenJob $orden, RegistroReporteAuditoriaCampo $registro): JsonResponse
    {
        $this->autorizar($request, $orden);

        $request->validate([
            'envio_id' => ['required', 'uuid'],
            'datos' => ['required', 'array'],
            'latitud' => ['nullable', 'numeric', 'between:-90,90'],
            'longitud' => ['nullable', 'numeric', 'between:-180,180'],
        ]);

        $envioId = (string) $request->input('envio_id');

        return DB::transaction(function () use ($request, $orden, $registro, $envioId): JsonResponse {
            $orden = OrdenJob::query()->with('surveyRegistro')->lockForUpdate()->findOrFail($orden->id);

            $existente = reportes::query()->where('orden_job_id', $orden->id)->latest()->first();

            if ($existente !== null) {
                if (($existente->datos_servicio['envio_sin_senal_id'] ?? null) === $envioId) {
                    return response()->json(['reporte' => $existente->id, 'ya_recibido' => true]);
                }

                return response()->json(['message' => 'Esta orden ya tiene un reporte. No se envió de nuevo.'], 409);
            }

            if (! in_array($orden->estado, self::ESTADOS_REPORTABLES, true)) {
                return response()->json(['message' => 'La orden ya no está pendiente ('.$orden->estado->label().'). No se envió.'], 409);
            }

            $datos = (array) $request->input('datos');
            $validador = Validator::make($datos, ReglasVerificacionSuspension::reglas($datos, $orden), [], $this->nombresDeCampos());

            if ($validador->fails()) {
                return response()->json(['message' => 'Faltan datos o hay datos inválidos.', 'errors' => $validador->errors()], 422);
            }

            $datos = ReglasVerificacionSuspension::normalizar($datos, $orden);
            $datos['envio_sin_senal_id'] = $envioId;

            $reporte = $registro->registrar(
                $orden,
                $datos,
                $request->user()->personals_id,
                $this->coordenada($request->input('latitud')),
                $this->coordenada($request->input('longitud')),
            );

            return response()->json(['reporte' => $reporte->id, 'ya_recibido' => false], 201);
        });
    }

    /**
     * Datos de la orden que ve el auditor. Por ser una verificación a ciegas, no incluye la lectura,
     * la serie ni el método que reportó el técnico.
     *
     * @return array<string, mixed>
     */
    private function visita(OrdenJob $orden): array
    {
        $registro = $orden->surveyRegistro;
        $vieneDeSurvey = $orden->survey_registro_id !== null;
        $mostrar = fn (?string $valor): bool => ! $vieneDeSurvey || filled($valor);

        return [
            'id' => (string) $orden->id,
            'numero_orden' => $orden->numero_orden,
            'subtipo' => 'Visita de Calidad — Suspensiones',
            'estado' => $orden->estado->label(),
            'fecha_limite' => $orden->fecha_limite?->format('d/m/Y'),
            'ot_original' => $vieneDeSurvey ? ($registro?->orden_trabajo ?? '—') : null,
            'contrato' => $orden->contrato,
            'tecnico' => $orden->tecnico,
            'cliente' => $mostrar($orden->cliente) ? $orden->cliente : null,
            'direccion' => $mostrar($orden->direccion) ? $orden->direccion : null,
            'barrio' => $mostrar($orden->barrio) ? $orden->barrio : null,
            'comentario_usuario' => $orden->comentario_usuario,
            'comentario_tecnico' => $mostrar($orden->comentario_tecnico) ? ($orden->comentario_tecnico ?: '—') : null,
            'tecnico_ejecuto' => $registro?->suspension_ejecutada,
            'reporte_del_tecnico' => $registro?->suspension_ejecutada === false ? Verificacion::reporteDelTecnicoNoEjecutado($registro) : null,
            'exige_serie_medidor' => filled($orden->serie_medidor_referencia),
            'actividades' => collect($orden->actividades ?? [])->map(fn (array $actividad): string => (string) ($actividad['descripcion'] ?? ''))->values(),
        ];
    }

    /** Solo el auditor asignado puede subir fotos o enviar el reporte de una visita de Suspensiones. */
    private function autorizar(Request $request, OrdenJob $orden): void
    {
        abort_unless(
            $orden->tipo_auditoria_campo === self::SUBTIPO && (string) $orden->personals_id === (string) $request->user()->personals_id,
            403,
            'Esta orden no está asignada a ti.',
        );
    }

    private function coordenada(mixed $valor): ?string
    {
        return is_numeric($valor) ? Str::limit((string) $valor, 20, '') : null;
    }

    /** @return array<string, string> */
    private function nombresDeCampos(): array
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
