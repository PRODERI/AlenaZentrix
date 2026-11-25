<?php

namespace App\Livewire\Coordinador\SurveyAuditoria;

use App\Enums\ConclusionAuditoria;
use App\Models\DecisionAuditoria;
use App\Models\RevisionFotosIA;
use App\Models\SurveyRegistro;
use App\Services\survey123\ArmaDetalleDeRegistro;
use App\Services\survey123\ControlDeCorrecciones;
use App\Services\survey123\EliminadorDeRegistros;
use App\Services\survey123\RegistradorDeDecision;
use App\Services\survey123\RevisorFotosIA;
use App\Services\survey123\SugerenciaDeDecision;
use Filament\Notifications\Notification;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\MessageBag;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Throwable;

#[Layout('layouts.app')]
#[Title('Detalle del registro')]
/**
 * Detalle de un registro de suspensión: datos reportados, hallazgos de la auditoría y fotos,
 * con una lista de verificación de las fotos requeridas.
 */
class SurveyRegistroShow extends Component
{
    use ArmaDetalleDeRegistro;

    public SurveyRegistro $registro;

    public string $comentarioEvaluacion = '';

    /** Conclusión que se está eligiendo para registrar. */
    public string $conclusion = '';

    /** @var array<int, string> llaves de los hallazgos que se piden corregir */
    public array $correccionesElegidas = [];

    public string $comentarioDecision = '';

    /** Con una decisión final el formulario queda oculto hasta que se pide cambiarla. */
    public bool $cambiandoDecision = false;

    public function mount(SurveyRegistro $registro): void
    {
        $this->registro = $registro;
        $this->correccionesElegidas = $this->hallazgosCorregibles()->where('severidad', '!=', 'error')->keys()->values()->all();
    }

    /** Elimina el registro con sus fotos y vuelve a la lista. Solo con el permiso de eliminar. */
    public function eliminar(EliminadorDeRegistros $eliminador): mixed
    {
        abort_unless(auth()->user()?->can('survey.eliminar'), 403);

        $resumen = $eliminador->eliminar(collect([$this->registro]), auth()->id());

        if ($resumen['con_orden'] > 0) {
            Flux::toast(heading: 'No se eliminó', text: 'Este registro tiene una orden de trabajo vinculada. Resuelve primero esa orden.', variant: 'danger');

            return null;
        }

        Notification::make()->title('El registro y sus fotos se eliminaron')->success()->send();

        return $this->redirectRoute('operaciones.survey-auditoria.index', navigate: true);
    }

    public function cambiarDecision(): void
    {
        abort_unless(auth()->user()?->can('ordenes.revisar'), 403);

        $this->cambiandoDecision = true;
    }

    public function cancelarCambioDeDecision(): void
    {
        $this->reset('conclusion', 'comentarioDecision', 'cambiandoDecision');
        $this->resetErrorBag();
    }

    /** Registra la decisión como una ronda nueva del historial. */
    public function registrarDecision(RegistradorDeDecision $registrador): void
    {
        abort_unless(auth()->user()?->can('ordenes.revisar'), 403);

        $this->validate([
            'conclusion' => ['required', 'in:'.implode(',', array_keys(ConclusionAuditoria::opciones()))],
            'comentarioDecision' => ['nullable', 'string', 'max:1000'],
        ], ['conclusion.required' => 'Elige una conclusión.', 'conclusion.in' => 'Elige una conclusión de la lista.']);

        $conclusion = ConclusionAuditoria::from($this->conclusion);
        $hallazgos = $this->hallazgosCorregibles();
        $correcciones = collect($this->correccionesElegidas)
            ->filter(fn (string $llave): bool => $hallazgos->has($llave))
            ->map(fn (string $llave): array => ['regla' => $hallazgos[$llave]['regla'] ?? null, 'mensaje' => $hallazgos[$llave]['mensaje']])
            ->values()->all();

        try {
            $registrador->registrar($this->registro, $conclusion, $correcciones, $this->comentarioDecision, auth()->id());
        } catch (ValidationException $e) {
            $this->setErrorBag(new MessageBag(collect($e->errors())->mapWithKeys(fn (array $m, string $campo): array => [
                ['correcciones' => 'correccionesElegidas', 'comentario' => 'comentarioDecision'][$campo] ?? $campo => $m,
            ])->all()));

            return;
        }

        $this->reset('conclusion', 'comentarioDecision', 'cambiandoDecision');
        $this->resetErrorBag();
        $this->registro->unsetRelation('decisiones');
        $this->correccionesElegidas = $this->hallazgosCorregibles()->where('severidad', '!=', 'error')->keys()->values()->all();

        Flux::toast(text: 'Decisión registrada.', variant: 'success');
    }

    /**
     * Si la última decisión pidió correcciones: cada una con si ya quedó resuelta en los hallazgos actuales y cuándo llegó
     * el último cambio del técnico (las correcciones se hacen en Survey123 y llegan con la sincronización).
     *
     * @return array{decision: DecisionAuditoria, correcciones: array<int, array{mensaje: string, regla: ?string, resuelta: bool}>, recibida_en: ?Carbon}|null
     */
    private function seguimientoDeCorrecciones(SurveyRegistro $registro): ?array
    {
        $control = app(ControlDeCorrecciones::class);
        $decision = $control->decisionVigente($registro);

        if ($decision?->conclusion !== ConclusionAuditoria::AprobadaConCorrecciones) {
            return null;
        }

        return [
            'decision' => $decision,
            'correcciones' => $control->estadoDeCorrecciones($registro, $decision),
            'recibida_en' => $registro->correccion_recibida_en,
        ];
    }

    /**
     * Hallazgos del registro con una llave estable (no cambia al reordenarlos), para elegir cuáles se piden corregir.
     *
     * @return Collection<string, array<string, string>>
     */
    private function hallazgosCorregibles(): Collection
    {
        return collect($this->registro->hallazgos ?? [])
            ->mapWithKeys(fn (array $h): array => [md5(($h['regla'] ?? '').'|'.($h['campo'] ?? '').'|'.($h['mensaje'] ?? '')) => $h]);
    }

    /** Pide una revisión automática de las fotos y la guarda como sugerencia; no cambia la auditoría. */
    public function revisarConIA(RevisorFotosIA $revisor): void
    {
        abort_unless(auth()->user()?->can('ordenes.revisar'), 403);

        try {
            $revisor->revisarYGuardar($this->registro, auth()->id());
        } catch (Throwable $e) {
            Flux::toast(heading: 'No se pudo revisar las fotos', text: $e->getMessage(), variant: 'danger');

            return;
        }

        Flux::toast(text: 'Revisión de fotos guardada.', variant: 'success');
    }

    /** Guarda lo que opina una persona de la última revisión: de acuerdo o en desacuerdo. */
    public function evaluarRevisionIA(string $evaluacion): void
    {
        abort_unless(auth()->user()?->can('ordenes.revisar'), 403);

        $this->validate(['comentarioEvaluacion' => ['nullable', 'string', 'max:1000']]);

        if (! in_array($evaluacion, [RevisionFotosIA::DE_ACUERDO, RevisionFotosIA::EN_DESACUERDO], true)) {
            return;
        }

        $revision = $this->registro->revisionesIA()->latest()->first();

        if ($revision === null) {
            return;
        }

        $revision->update([
            'evaluacion' => $evaluacion,
            'comentario_evaluacion' => filled($this->comentarioEvaluacion) ? trim($this->comentarioEvaluacion) : null,
            'evaluado_por' => auth()->id(),
            'evaluado_en' => now(),
        ]);

        $this->comentarioEvaluacion = '';

        Flux::toast(text: 'Tu opinión quedó guardada.', variant: 'success');
    }

    /** Deja elegida en el desplegable la conclusión sugerida; no registra nada. */
    public function usarSugerencia(): void
    {
        abort_unless(auth()->user()?->can('ordenes.revisar'), 403);

        $this->conclusion = $this->sugerencia($this->registro)['conclusion']->value;
    }

    /** Quita la opinión para poder darla de nuevo. */
    public function reabrirEvaluacionIA(): void
    {
        abort_unless(auth()->user()?->can('ordenes.revisar'), 403);

        $this->registro->revisionesIA()->latest()->first()?->update([
            'evaluacion' => null, 'comentario_evaluacion' => null, 'evaluado_por' => null, 'evaluado_en' => null,
        ]);
    }

    public function render(): View
    {
        $registro = $this->registro->load(['adjuntos', 'ordenes.reportes']);

        return view('livewire.coordinador.survey-auditoria.survey-registro-show', [
            'registro' => $registro,
            'metodo' => SurveyRegistro::METODOS[$registro->metodo_suspension] ?? $registro->metodo_suspension,
            'motivo' => SurveyRegistro::MOTIVOS[$registro->motivo_no_ejecucion] ?? $registro->motivo_no_ejecucion,
            'hallazgos' => collect($registro->hallazgos ?? [])->sortBy(fn (array $h): int => $h['severidad'] === 'error' ? 0 : 1),
            'listaFotos' => $this->listaDeVerificacion($registro),
            'grupos' => $this->gruposDeFotos($registro),
            'revisionIA' => $registro->revisionesIA()->with(['usuario.personal', 'evaluador.personal'])->latest()->first(),
            'decisiones' => $registro->decisiones()->with('usuario.personal')->get(),
            'seguimiento' => $this->seguimientoDeCorrecciones($registro),
            'opcionesDeConclusion' => app(RegistradorDeDecision::class)->opcionesPara($registro),
            'sugerencia' => $this->sugerencia($registro),
            'correccionesPosibles' => $this->hallazgosCorregibles(),
            'puedeDecidir' => auth()->user()?->can('ordenes.revisar') ?? false,
            'cerrado' => app(RegistradorDeDecision::class)->estaCerrado($registro),
            'ubicacionContrato' => $this->distanciaAlContrato($registro),
            'puedeEliminar' => auth()->user()?->can('survey.eliminar') ?? false,
            'puedeRevisarConIA' => auth()->user()?->can('ordenes.revisar') ?? false,
            'orden' => $registro->ordenes->sortByDesc('created_at')->first(),
            'anteriorId' => $this->vecino($registro, true),
            'siguienteId' => $this->vecino($registro, false),
        ]);
    }

    /**
     * Id del registro vecino en la lista de su misma vista (fecha de registro descendente, luego id descendente).
     * "Anterior" es el que aparece justo arriba en la lista y "siguiente" el de justo abajo. Solo trae el id.
     */
    private function vecino(SurveyRegistro $registro, bool $anterior): ?string
    {
        $vista = $registro->suspension_ejecutada === false ? SurveyRegistrosIndex::NO_EJECUTADAS : SurveyRegistrosIndex::EJECUTADAS;
        $fecha = $registro->fecha_registro;
        $consulta = SurveyRegistrosIndex::deLaVista(SurveyRegistro::query(), $vista);

        $consulta->where(function (Builder $q) use ($registro, $fecha, $anterior): void {
            if ($fecha === null) {
                $q->whereNull('fecha_registro')->where('id', $anterior ? '>' : '<', $registro->id);

                return;
            }

            $q->where('fecha_registro', $anterior ? '>' : '<', $fecha)
                ->orWhere(fn (Builder $mismo) => $mismo->where('fecha_registro', $fecha)->where('id', $anterior ? '>' : '<', $registro->id));
        });

        $direccion = $anterior ? 'asc' : 'desc';

        return $consulta->orderBy('fecha_registro', $direccion)->orderBy('id', $direccion)->value('id');
    }

    /** @return array<string, mixed> */
    private function sugerencia(SurveyRegistro $registro): array
    {
        return app(SugerenciaDeDecision::class)->sugerir(
            $registro,
            $registro->revisionesIA()->latest()->first(),
            array_keys(app(RegistradorDeDecision::class)->opcionesPara($registro)),
        );
    }
}
