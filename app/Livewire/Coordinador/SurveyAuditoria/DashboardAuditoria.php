<?php

namespace App\Livewire\Coordinador\SurveyAuditoria;

use App\Enums\ConclusionAuditoria;
use App\Enums\EstadoSurveyRegistro;
use App\Exports\SurveyAuditoria\FiltrosSurveyExportacion;
use App\Models\SurveyRegistro;
use App\Services\survey123\EstadisticasAuditoria;
use App\Services\TenantService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Dashboard de Auditoría de Suspensiones')]
/**
 * Indicadores, gráficos y tablas de la auditoría de suspensiones, con filtros combinables y exportación a PDF.
 */
class DashboardAuditoria extends Component
{
    public string $desde = '';

    public string $hasta = '';

    public string $estado = '';

    public string $decision = '';

    public string $revisionIa = '';

    public string $tecnico = '';

    public string $categoria = '';

    public string $metodo = '';

    /** '' = todas, '1' = ejecutadas, '0' = no ejecutadas */
    public string $ejecutada = '';

    public bool $conErrores = false;

    public bool $conAlertas = false;

    public string $ordenTecnicos = 'registros';

    public string $direccionTecnicos = 'desc';

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('ordenes.ver'), 403);

        $this->restablecer();
    }

    /** Vuelve a los últimos 30 días y quita el resto de los filtros. */
    public function limpiarFiltros(): void
    {
        $this->restablecer();
    }

    public function ordenarTecnicos(string $columna): void
    {
        if (! in_array($columna, ['tecnico', 'registros', 'pct_errores', 'pct_alertas', 'no_ejecutadas', 'pct_efectividad'], true)) {
            return;
        }

        $this->direccionTecnicos = $this->ordenTecnicos === $columna && $this->direccionTecnicos === 'desc' ? 'asc' : 'desc';
        $this->ordenTecnicos = $columna;
    }

    public function render(): View
    {
        $empresa = $this->empresaId();
        abort_if($empresa === null, 403);

        $filtros = FiltrosSurveyExportacion::desdeArreglo($empresa, $this->filtrosComoArreglo());
        $datos = app(EstadisticasAuditoria::class)->calcular($filtros);

        $tecnicos = collect($datos['tecnicos'])
            ->sortBy($this->ordenTecnicos, SORT_NATURAL | SORT_FLAG_CASE, $this->direccionTecnicos === 'desc')
            ->values()->all();

        return view('livewire.coordinador.survey-auditoria.dashboard-auditoria', [
            'datos' => $datos,
            'tecnicos' => $tecnicos,
            'enlacePdf' => route('operaciones.survey-auditoria.dashboard.pdf', array_filter($this->filtrosComoArreglo(), fn ($v) => $v !== '' && $v !== false)),
            'listaDeTecnicos' => SurveyRegistro::query()->withoutGlobalScopes()->where('company_id', $empresa)->whereNotNull('tecnico')->distinct()->orderBy('tecnico')->pluck('tecnico'),
            'listaDeCategorias' => SurveyRegistro::query()->withoutGlobalScopes()->where('company_id', $empresa)->whereNotNull('categoria')->distinct()->orderBy('categoria')->pluck('categoria'),
            'opcionesDeDecision' => FiltrosSurveyExportacion::DECISIONES_ESPECIALES + ConclusionAuditoria::opciones(),
            'opcionesDeEstado' => collect(EstadoSurveyRegistro::cases())->mapWithKeys(fn (EstadoSurveyRegistro $e) => [$e->value => $e->label()])->all(),
        ]);
    }

    /** @return array<string, string|bool> */
    private function filtrosComoArreglo(): array
    {
        return [
            'desde' => $this->desde,
            'hasta' => $this->hasta,
            'estado' => $this->estado,
            'decision' => $this->decision,
            'revision_ia' => $this->revisionIa,
            'tecnico' => $this->tecnico,
            'categoria' => $this->categoria,
            'metodo' => $this->metodo,
            'ejecutada' => $this->ejecutada,
            'con_errores' => $this->conErrores,
            'con_alertas' => $this->conAlertas,
        ];
    }

    private function restablecer(): void
    {
        $this->reset(['estado', 'decision', 'revisionIa', 'tecnico', 'categoria', 'metodo', 'ejecutada', 'conErrores', 'conAlertas']);
        $this->hasta = Carbon::today()->format('Y-m-d');
        $this->desde = Carbon::today()->subDays(29)->format('Y-m-d');
    }

    private function empresaId(): ?string
    {
        return app(TenantService::class)->id() ?? auth()->user()?->company_id;
    }
}
