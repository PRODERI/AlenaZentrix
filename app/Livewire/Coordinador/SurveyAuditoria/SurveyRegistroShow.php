<?php

namespace App\Livewire\Coordinador\SurveyAuditoria;

use App\Enums\ConclusionAuditoria;
use App\Models\DecisionAuditoria;
use App\Models\RevisionFotosIA;
use App\Models\SurveyAdjunto;
use App\Models\SurveyRegistro;
use App\Services\survey123\ControlDeCorrecciones;
use App\Services\survey123\EliminadorDeRegistros;
use App\Services\survey123\Geografia;
use App\Services\survey123\RegistradorDeDecision;
use App\Services\survey123\RequisitosDeFotos;
use App\Services\survey123\RevisorFotosIA;
use App\Services\survey123\SugerenciaDeDecision;
use App\Services\survey123\UbicacionDelContrato;
use Filament\Notifications\Notification;
use Flux\Flux;
use Illuminate\Contracts\View\View;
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
    public SurveyRegistro $registro;

    public string $comentarioEvaluacion = '';

    /** Conclusión que se está eligiendo para registrar. */
    public string $conclusion = '';

    /** @var array<int, string> llaves de los hallazgos que se piden corregir */
    public array $correccionesElegidas = [];

    public string $comentarioDecision = '';

    /** Orden en que se muestran los tipos de foto. */
    private const ORDEN_DE_FOTOS = [
        'foto_fachada', 'foto_medidor', 'foto_ivt',
        'foto_actividad', 'foto_actividad1', 'foto_actividad2', 'foto_actividad3',
        'foto_sonda_suspension', 'foto_caps_suspension',
    ];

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

        $this->reset('conclusion', 'comentarioDecision');
        $this->resetErrorBag();
        $this->registro->unsetRelation('decisiones');
        $this->correccionesElegidas = $this->hallazgosCorregibles()->where('severidad', '!=', 'error')->keys()->values()->all();

        Flux::toast(text: 'Decisión registrada.', variant: 'success');
    }

    /**
     * A qué distancia de la visita está el punto del contrato según el GIS, si ya lo tenemos guardado.
     *
     * @return array{distancia: string, lejos: bool, url: string}|null
     */
    private function distanciaAlContrato(SurveyRegistro $registro): ?array
    {
        if ($registro->latitud === null || $registro->longitud === null) {
            return null;
        }

        $punto = app(UbicacionDelContrato::class)->registrada($registro->company_id, (string) $registro->contrato);

        if ($punto === null || ! $punto->encontrada) {
            return null;
        }

        $metros = Geografia::distanciaMetros((float) $registro->latitud, (float) $registro->longitud, $punto->latitud, $punto->longitud);

        return [
            'distancia' => Geografia::legible($metros),
            'lejos' => $metros > (float) config('survey_auditoria.parametros.distancia_contrato_max_m'),
            'url' => "https://www.google.com/maps/place/{$punto->latitud},{$punto->longitud}",
        ];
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

    /** Pide a la IA una revisión de las fotos y la guarda como sugerencia; no cambia la auditoría. */
    public function revisarConIA(RevisorFotosIA $revisor): void
    {
        abort_unless(auth()->user()?->can('ordenes.revisar'), 403);

        try {
            $revisor->revisarYGuardar($this->registro, auth()->id());
        } catch (Throwable $e) {
            Flux::toast(heading: 'No se pudo revisar con IA', text: $e->getMessage(), variant: 'danger');

            return;
        }

        Flux::toast(text: 'Revisión con IA guardada.', variant: 'success');
    }

    /** Guarda lo que opina una persona de la última revisión de la IA: de acuerdo o en desacuerdo. */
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
            'decisiones' => $registro->decisiones()->with('usuario')->get(),
            'seguimiento' => $this->seguimientoDeCorrecciones($registro),
            'opcionesDeConclusion' => app(RegistradorDeDecision::class)->opcionesPara($registro),
            'sugerencia' => $this->sugerencia($registro),
            'correccionesPosibles' => $this->hallazgosCorregibles(),
            'puedeDecidir' => auth()->user()?->can('ordenes.revisar') ?? false,
            'ubicacionContrato' => $this->distanciaAlContrato($registro),
            'puedeEliminar' => auth()->user()?->can('survey.eliminar') ?? false,
            'puedeRevisarConIA' => auth()->user()?->can('ordenes.revisar') ?? false,
            'orden' => $registro->ordenes->sortByDesc('created_at')->first(),
        ]);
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

    /** @return array<int, array{campo: string, etiqueta: string, requeridas: int, subidas: int, completa: bool, aplica: bool, mensaje: string}> */
    private function listaDeVerificacion(SurveyRegistro $registro): array
    {
        return app(RequisitosDeFotos::class)->evaluar($registro)['requisitos'];
    }

    /**
     * Fotos agrupadas por tipo, marcando las repetidas dentro del registro y las usadas en otras visitas.
     *
     * @return Collection<string, Collection<int, SurveyAdjunto>>
     */
    private function gruposDeFotos(SurveyRegistro $registro): Collection
    {
        $repetidasAqui = $registro->adjuntos->whereNotNull('hash')->groupBy('hash')->filter(fn ($g) => $g->count() > 1)->keys();

        $usadasEnOtros = SurveyAdjunto::query()
            ->with('registro:id,orden_trabajo,object_id')
            ->whereIn('hash', $registro->adjuntos->pluck('hash')->filter())
            ->where('survey_registro_id', '!=', $registro->id)
            ->get()
            ->groupBy('hash')
            ->map(fn (Collection $adjuntos): Collection => $adjuntos
                ->pluck('registro')
                ->filter()
                ->unique('id')
                ->values());

        return $registro->adjuntos
            ->sortBy('attachment_id')
            ->each(function (SurveyAdjunto $a) use ($repetidasAqui, $usadasEnOtros): void {
                $a->setAttribute('repetida_aqui', $repetidasAqui->contains($a->hash));
                $a->setAttribute('visitas_donde_se_uso', $usadasEnOtros->get($a->hash, collect()));
            })
            ->groupBy(fn (SurveyAdjunto $a): string => $a->campo ?? 'otros')
            ->sortBy(function ($grupo, string $campo): int {
                $posicion = array_search($campo, self::ORDEN_DE_FOTOS, true);

                return $posicion === false ? count(self::ORDEN_DE_FOTOS) : $posicion;
            });
    }

    public function etiquetaFoto(string $campo): string
    {
        return app(RequisitosDeFotos::class)->etiqueta($campo);
    }
}
