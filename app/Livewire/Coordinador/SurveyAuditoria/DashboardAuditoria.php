<?php

namespace App\Livewire\Coordinador\SurveyAuditoria;

use App\Enums\ConclusionAuditoria;
use App\Enums\EstadoSurveyRegistro;
use App\Exports\SurveyAuditoria\FiltrosSurveyExportacion;
use App\Models\Contratista;
use App\Models\SurveyRegistro;
use App\Models\TecnicoSurvey;
use App\Services\survey123\EstadisticasAuditoria;
use App\Services\TenantService;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
#[Title('Dashboard de Auditoría de Suspensiones')]
/**
 * Indicadores, gráficos y tablas de la auditoría de suspensiones, con filtros combinables y exportación a PDF.
 */
class DashboardAuditoria extends Component
{
    use WithPagination;

    /** Filas por página de las tablas de técnicos. */
    public const FILAS_POR_PAGINA = 10;

    public string $desde = '';

    public string $hasta = '';

    public string $estado = '';

    public string $decision = '';

    public string $revisionIa = '';

    public string $tecnico = '';

    /** Id de la contratista, o FiltrosSurveyExportacion::SIN_CONTRATISTA. */
    public string $contratista = '';

    public string $categoria = '';

    public string $metodo = '';

    /** '' = todas, '1' = ejecutadas, '0' = no ejecutadas */
    public string $ejecutada = '';

    public bool $conErrores = false;

    public bool $conAlertas = false;

    /** Pestaña visible: 'escritorio' o 'campo'. */
    #[Url(as: 'pestana')]
    public string $pestana = 'escritorio';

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

    /** Al cambiar un filtro o la pestaña, las tablas vuelven a la primera página. */
    public function updated(string $propiedad): void
    {
        if ($propiedad === 'pestana' && ! in_array($this->pestana, ['escritorio', 'campo'], true)) {
            $this->pestana = 'escritorio';
        }

        $this->resetPage('tecnicos');
        $this->resetPage('tecnicosCampo');
        $this->resetPage('municipios');
    }

    public function ordenarTecnicos(string $columna): void
    {
        if (! in_array($columna, ['tecnico', 'contratista', 'registros', 'pct_errores', 'pct_alertas', 'no_ejecutadas', 'pct_efectividad', 'visitas', 'pct_positivas', 'riesgo_orden'], true)) {
            return;
        }

        $this->resetPage('tecnicos');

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
            ->values();

        return view('livewire.coordinador.survey-auditoria.dashboard-auditoria', [
            'datos' => $datos,
            'tecnicos' => $this->paginar($tecnicos, 'tecnicos'),
            'municipios' => $this->paginar(collect($datos['municipios']), 'municipios'),
            'tecnicosCampo' => $this->paginar(collect($datos['campo']['auditores']), 'tecnicosCampo'),
            'enlacePdf' => route('operaciones.survey-auditoria.dashboard.pdf', array_filter($this->filtrosComoArreglo(), fn ($v) => $v !== '' && $v !== false)),
            'listaDeTecnicos' => SurveyRegistro::query()->withoutGlobalScopes()->where('company_id', $empresa)->whereNotNull('tecnico')->distinct()->orderBy('tecnico')->pluck('tecnico'),
            'listaDeContratistas' => Contratista::query()->withoutGlobalScopes()->where('company_id', $empresa)->orderBy('nombre')->pluck('nombre', 'id'),
            'tecnicosSinContratista' => auth()->user()?->can('contratistas.asignar')
                ? TecnicoSurvey::query()->withoutGlobalScopes()->where('company_id', $empresa)->whereNull('contratista_id')->count()
                : 0,
            'listaDeCategorias' => SurveyRegistro::query()->withoutGlobalScopes()->where('company_id', $empresa)->whereNotNull('categoria')->distinct()->orderBy('categoria')->pluck('categoria'),
            'opcionesDeDecision' => FiltrosSurveyExportacion::DECISIONES_ESPECIALES + ConclusionAuditoria::opciones(),
            'opcionesDeEstado' => collect(EstadoSurveyRegistro::cases())->mapWithKeys(fn (EstadoSurveyRegistro $e) => [$e->value => $e->label()])->all(),
        ]);
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $filas
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    private function paginar(Collection $filas, string $nombre): LengthAwarePaginator
    {
        $pagina = max(1, min($this->getPage($nombre), (int) ceil(max(1, $filas->count()) / self::FILAS_POR_PAGINA)));

        return new LengthAwarePaginator(
            $filas->forPage($pagina, self::FILAS_POR_PAGINA)->values(),
            $filas->count(),
            self::FILAS_POR_PAGINA,
            $pagina,
            ['path' => Paginator::resolveCurrentPath(), 'pageName' => $nombre],
        );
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
            'contratista' => $this->contratista,
            'categoria' => $this->categoria,
            'metodo' => $this->metodo,
            'ejecutada' => $this->ejecutada,
            'con_errores' => $this->conErrores,
            'con_alertas' => $this->conAlertas,
        ];
    }

    private function restablecer(): void
    {
        $this->reset(['estado', 'decision', 'revisionIa', 'tecnico', 'contratista', 'categoria', 'metodo', 'ejecutada', 'conErrores', 'conAlertas']);
        $this->hasta = Carbon::today()->format('Y-m-d');
        $this->desde = Carbon::today()->subDays(29)->format('Y-m-d');
    }

    private function empresaId(): ?string
    {
        return app(TenantService::class)->id() ?? auth()->user()?->company_id;
    }
}
