<?php

namespace App\Livewire;

use App\Enums\EstadoOrden;
use App\Filament\Widgets\Concerns\CalculaPeriodoDashboard;
use App\Filament\Widgets\Concerns\FiltraPorDashboard;
use App\Models\OrdenJob;
use App\Models\personals;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Zonas con más hallazgos y desempeño por técnico de las órdenes creadas en el periodo.
 */
class SeguimientoOrdenes extends Component
{
    use CalculaPeriodoDashboard;
    use FiltraPorDashboard;
    use WithPagination;

    public const FILAS_POR_PAGINA = 10;

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('ordenes.ver'), 403);
    }

    #[On('dashboard-filtros-aplicados')]
    public function volverALaPrimeraPagina(): void
    {
        $this->resetPage('seguimiento');
        $this->resetPage('zonas');
    }

    public function render(): View
    {
        return view('livewire.seguimiento-ordenes', [
            'zonas' => $this->paginar($this->zonas(), 'zonas'),
            'tecnicos' => $this->paginar($this->tecnicos(), 'seguimiento'),
            'periodo' => $this->etiquetaPeriodo(),
        ]);
    }

    /**
     * Barrios con al menos un resultado positivo. El barrio es texto libre, así que se agrupa sin
     * distinguir mayúsculas ni espacios sobrantes.
     *
     * @return Collection<int, array{barrio: string, con_resultado: int, positivos: int, efectividad: float}>
     */
    private function zonas(): Collection
    {
        [$desde, $hasta] = $this->periodo();

        return $this->aplicarCriteriosOrdenJob(OrdenJob::query())
            ->whereBetween('created_at', [$desde, $hasta])
            ->whereIn('resultado', ['positivo', 'negativo'])
            ->get(['id', 'barrio', 'resultado'])
            ->groupBy(fn (OrdenJob $o): string => Str::upper(Str::squish((string) $o->barrio)))
            ->forget('')
            ->map(function (Collection $ordenes, string $barrio): array {
                $positivos = $ordenes->where('resultado', 'positivo')->count();

                return [
                    'barrio' => $barrio,
                    'con_resultado' => $ordenes->count(),
                    'positivos' => $positivos,
                    'efectividad' => round($positivos * 100 / $ordenes->count(), 1),
                ];
            })
            ->where('positivos', '>', 0)
            ->sortBy([['positivos', 'desc'], ['efectividad', 'desc'], ['barrio', 'asc']])
            ->values();
    }

    /** @return Collection<int, array<string, mixed>> */
    private function tecnicos(): Collection
    {
        [$desde, $hasta] = $this->periodo();

        $ordenes = $this->aplicarCriteriosOrdenJob(OrdenJob::query())
            ->whereNotNull('personals_id')
            ->whereBetween('created_at', [$desde, $hasta])
            ->get(['id', 'personals_id', 'estado', 'fecha_limite']);

        $nombres = personals::query()
            ->whereIn('id', $ordenes->pluck('personals_id')->unique())
            ->get(['id', 'nombres', 'apellidos'])
            ->mapWithKeys(fn (personals $p) => [$p->id => "{$p->nombres} {$p->apellidos}"]);

        return $ordenes->groupBy('personals_id')
            ->map(function (Collection $propias, string $id) use ($nombres): array {
                $completadas = $propias->where('estado', EstadoOrden::Completada)->count();

                return [
                    'id' => $id,
                    'tecnico' => $nombres[$id] ?? '—',
                    'asignadas' => $propias->count(),
                    'completadas' => $completadas,
                    'vencidas' => $propias->filter(fn (OrdenJob $o): bool => $o->vencimiento() === 'vencida')->count(),
                    'avance' => round($completadas * 100 / $propias->count(), 1),
                ];
            })
            ->sortBy([['vencidas', 'desc'], ['avance', 'asc']])
            ->values();
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $filas
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    private function paginar(Collection $filas, string $nombre): LengthAwarePaginator
    {
        $ultima = (int) ceil(max(1, $filas->count()) / self::FILAS_POR_PAGINA);
        $pagina = max(1, min($this->getPage($nombre), $ultima));

        return new LengthAwarePaginator(
            $filas->forPage($pagina, self::FILAS_POR_PAGINA)->values(),
            $filas->count(),
            self::FILAS_POR_PAGINA,
            $pagina,
            ['pageName' => $nombre],
        );
    }
}
