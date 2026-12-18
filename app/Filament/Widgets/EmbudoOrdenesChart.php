<?php

namespace App\Filament\Widgets;

use App\Enums\EstadoAuditoria;
use App\Enums\EstadoOrden;
use App\Filament\Widgets\Concerns\CalculaPeriodoDashboard;
use App\Filament\Widgets\Concerns\FiltraPorDashboard;
use App\Models\OrdenJob;
use Filament\Widgets\ChartWidget;

/**
 * Recorrido de las órdenes creadas en el periodo: cuántas llegan a cada paso hasta el fraude confirmado.
 */
class EmbudoOrdenesChart extends ChartWidget
{
    use CalculaPeriodoDashboard;
    use FiltraPorDashboard;

    protected ?string $pollingInterval = null;

    protected ?string $maxHeight = '280px';

    protected int|string|array $columnSpan = 'full';

    public function getHeading(): ?string
    {
        return 'Recorrido de las órdenes creadas';
    }

    public function getDescription(): ?string
    {
        return 'Del '.$this->etiquetaPeriodo();
    }

    protected function getData(): array
    {
        [$desde, $hasta] = $this->periodo();
        $creadas = fn () => $this->aplicarCriteriosOrdenJob(OrdenJob::query())->whereBetween('created_at', [$desde, $hasta]);

        return [
            'datasets' => [
                [
                    'label' => 'Órdenes',
                    'data' => [
                        $creadas()->count(),
                        $creadas()->whereNotNull('personals_id')->count(),
                        $creadas()->whereIn('estado', [EstadoOrden::EnRevision, EstadoOrden::Completada])->count(),
                        $creadas()->where('estado', EstadoOrden::Completada)->count(),
                        $creadas()->whereHas('reportes.auditoria', fn ($q) => $q->where('estado', EstadoAuditoria::Confirmado))->count(),
                    ],
                    'backgroundColor' => 'rgba(59,130,246,0.7)',
                    'borderColor' => 'rgb(59,130,246)',
                    'borderWidth' => 1,
                    'borderRadius' => 4,
                ],
            ],
            'labels' => ['Creadas', 'Asignadas', 'Enviadas a revisión', 'Completadas', 'Fraude confirmado'],
        ];
    }

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getOptions(): array
    {
        return [
            'indexAxis' => 'y',
            'plugins' => ['legend' => ['display' => false]],
            'scales' => ['x' => ['beginAtZero' => true, 'ticks' => ['precision' => 0]]],
        ];
    }
}
