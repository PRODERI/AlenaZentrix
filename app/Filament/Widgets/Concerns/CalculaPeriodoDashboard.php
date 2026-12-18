<?php

namespace App\Filament\Widgets\Concerns;

use Illuminate\Support\Carbon;

/**
 * Periodo de las secciones de gestión del panel: las fechas elegidas en los filtros o, sin ellas, los últimos 30 días.
 * Se usa junto con FiltraPorDashboard.
 */
trait CalculaPeriodoDashboard
{
    /** @return array{0: Carbon, 1: Carbon} */
    protected function periodo(): array
    {
        $hasta = $this->hasta ? Carbon::parse($this->hasta) : Carbon::today();
        $desde = $this->desde ? Carbon::parse($this->desde) : $hasta->copy()->subDays(29);

        return [$desde->startOfDay(), $hasta->endOfDay()];
    }

    protected function etiquetaPeriodo(): string
    {
        [$desde, $hasta] = $this->periodo();

        return $desde->format('d/m/Y').' al '.$hasta->format('d/m/Y');
    }
}
