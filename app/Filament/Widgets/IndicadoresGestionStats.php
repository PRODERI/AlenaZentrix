<?php

namespace App\Filament\Widgets;

use App\Enums\EstadoOrden;
use App\Filament\Widgets\Concerns\CalculaPeriodoDashboard;
use App\Filament\Widgets\Concerns\FiltraPorDashboard;
use App\Models\OrdenJob;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Indicadores de gestión de las órdenes completadas en el periodo, comparados con el periodo anterior de igual duración.
 */
class IndicadoresGestionStats extends BaseWidget
{
    use CalculaPeriodoDashboard;
    use FiltraPorDashboard;

    protected ?string $pollingInterval = null;

    /** @return array<string, int> */
    protected function getColumns(): array
    {
        return ['default' => 2, '@xl' => 4, '!@lg' => 4];
    }

    protected function getHeading(): ?string
    {
        return 'Gestión del '.$this->etiquetaPeriodo();
    }

    protected function getStats(): array
    {
        [$desde, $hasta] = $this->periodo();
        $dias = (int) $desde->diffInDays($hasta) + 1;

        $actual = $this->medir($this->completadas($desde, $hasta));
        $anterior = $this->medir($this->completadas($desde->copy()->subDays($dias), $hasta->copy()->subDays($dias)));

        return [
            $this->indicador('Cerradas en el periodo', $actual['completadas'], $anterior['completadas'], '', 'Órdenes completadas', true),
            $this->indicador('Completadas a tiempo', $actual['a_tiempo'], $anterior['a_tiempo'], ' %', 'De las que tenían fecha límite', true),
            $this->indicador('Días promedio para cerrar', $actual['dias'], $anterior['dias'], ' días', 'Desde la asignación', false),
            $this->indicador('Resultados positivos', $actual['positivos'], $anterior['positivos'], ' %', 'De las que tenían resultado', true),
        ];
    }

    /** @return Collection<int, OrdenJob> */
    private function completadas(Carbon $desde, Carbon $hasta): Collection
    {
        return $this->aplicarCriteriosOrdenJob(OrdenJob::query())
            ->where('estado', EstadoOrden::Completada)
            ->whereBetween('fecha_completado', [$desde, $hasta])
            ->get(['id', 'created_at', 'fecha_asignacion', 'fecha_limite', 'fecha_completado', 'resultado']);
    }

    /**
     * @param  Collection<int, OrdenJob>  $ordenes
     * @return array{completadas: int, a_tiempo: ?float, dias: ?float, positivos: ?float}
     */
    private function medir(Collection $ordenes): array
    {
        $conLimite = $ordenes->whereNotNull('fecha_limite');
        $conResultado = $ordenes->whereIn('resultado', ['positivo', 'negativo']);
        $porcentaje = fn (int $parte, int $total): ?float => $total > 0 ? round($parte * 100 / $total, 1) : null;
        $dias = $ordenes->avg(fn (OrdenJob $o): float => abs(($o->fecha_asignacion ?? $o->created_at)->diffInHours($o->fecha_completado)) / 24);
        $aTiempo = $conLimite->filter(fn (OrdenJob $o): bool => $o->fecha_completado->toDateString() <= $o->fecha_limite->toDateString());

        return [
            'completadas' => $ordenes->count(),
            'a_tiempo' => $porcentaje($aTiempo->count(), $conLimite->count()),
            'dias' => $dias === null ? null : round($dias, 1),
            'positivos' => $porcentaje($conResultado->where('resultado', 'positivo')->count(), $conResultado->count()),
        ];
    }

    private function indicador(string $titulo, int|float|null $actual, int|float|null $anterior, string $unidad, string $ayuda, bool $subirEsBueno): Stat
    {
        $stat = Stat::make($titulo, $actual === null ? 'Sin datos' : $actual.$unidad);

        if ($actual === null || $anterior === null) {
            return $stat->description($ayuda)->color('gray');
        }

        $diferencia = round($actual - $anterior, 1);
        $mejora = $diferencia == 0 ? null : ($diferencia > 0) === $subirEsBueno;

        return $stat
            ->description($ayuda.' · antes: '.$anterior.$unidad)
            ->descriptionIcon($diferencia >= 0 ? 'heroicon-m-arrow-trending-up' : 'heroicon-m-arrow-trending-down')
            ->color(match ($mejora) {
                true => 'success',
                false => 'danger',
                null => 'gray',
            });
    }
}
