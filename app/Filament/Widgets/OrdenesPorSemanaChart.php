<?php

namespace App\Filament\Widgets;

use App\Enums\EstadoOrden;
use App\Filament\Widgets\Concerns\FiltraPorDashboard;
use App\Models\OrdenJob;
use Filament\Widgets\ChartWidget;
use Illuminate\Support\Carbon;

/**
 * Órdenes creadas y completadas por semana (lunes a domingo). Sin fechas en los filtros muestra las últimas 12 semanas.
 */
class OrdenesPorSemanaChart extends ChartWidget
{
    use FiltraPorDashboard;

    private const SEMANAS_POR_DEFECTO = 12;

    private const MAXIMO_DE_SEMANAS = 53;

    protected ?string $heading = 'Órdenes por semana';

    protected ?string $description = 'Creadas frente a completadas. La fecha es el lunes de cada semana.';

    protected ?string $pollingInterval = null;

    protected ?string $maxHeight = '300px';

    protected int|string|array $columnSpan = 'full';

    protected function getData(): array
    {
        $hasta = ($this->hasta ? Carbon::parse($this->hasta) : Carbon::today())->endOfDay();
        $desde = $this->desde
            ? Carbon::parse($this->desde)->startOfDay()
            : $hasta->copy()->startOfWeek(Carbon::MONDAY)->subWeeks(self::SEMANAS_POR_DEFECTO - 1);
        $desde = $desde->max($hasta->copy()->startOfWeek(Carbon::MONDAY)->subWeeks(self::MAXIMO_DE_SEMANAS - 1));

        $semanas = [];
        for ($lunes = $desde->copy()->startOfWeek(Carbon::MONDAY); $lunes->lte($hasta); $lunes->addWeek()) {
            $semanas[$lunes->toDateString()] = 0;
        }

        $porSemana = function (string $columna, ?EstadoOrden $estado = null) use ($desde, $hasta, $semanas): array {
            $conteo = $this->aplicarCriteriosOrdenJob(OrdenJob::query())
                ->when($estado, fn ($q) => $q->where('estado', $estado))
                ->whereBetween($columna, [$desde, $hasta])
                ->pluck($columna)
                ->countBy(fn ($fecha): string => Carbon::parse($fecha)->startOfWeek(Carbon::MONDAY)->toDateString())
                ->all();

            return array_values(array_replace($semanas, $conteo));
        };

        return [
            'datasets' => [
                [
                    'label' => 'Creadas',
                    'data' => $porSemana('created_at'),
                    'backgroundColor' => 'rgba(59,130,246,0.7)',
                    'borderColor' => 'rgb(59,130,246)',
                ],
                [
                    'label' => 'Completadas',
                    'data' => $porSemana('fecha_completado', EstadoOrden::Completada),
                    'backgroundColor' => 'rgba(16,185,129,0.7)',
                    'borderColor' => 'rgb(16,185,129)',
                ],
            ],
            'labels' => array_map(fn (string $lunes): string => Carbon::parse($lunes)->format('d/m'), array_keys($semanas)),
        ];
    }

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getOptions(): array
    {
        return [
            'plugins' => ['legend' => ['position' => 'bottom']],
            'scales' => ['y' => ['beginAtZero' => true, 'ticks' => ['precision' => 0]]],
        ];
    }
}
