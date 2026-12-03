<?php

namespace App\Console\Commands;

use App\Models\reportes;
use App\Services\survey123\ComparacionAuditoriaSuspension;
use Illuminate\Console\Command;

/**
 * Vuelve a contrastar los reportes de auditoría de suspensiones ya guardados con lo reportado en Survey123,
 * para que tomen las reglas de comparación vigentes (por ejemplo, la coincidencia parcial de series).
 */
class RecalcularComparacionesSuspension extends Command
{
    protected $signature = 'survey123:recalcular-comparaciones
        {--empresa= : Solo los reportes de esta empresa (id)}
        {--force : Guarda los cambios; sin esta opción solo informa qué cambiaría}';

    protected $description = 'Recalcula la comparación técnico vs auditor de los reportes de auditoría de suspensiones ya guardados.';

    public function handle(ComparacionAuditoriaSuspension $comparacion): int
    {
        $guardar = (bool) $this->option('force');
        $revisados = 0;
        $cambios = [];

        reportes::query()
            ->withoutGlobalScopes()
            ->whereHas('ordenJob', fn ($q) => $q->withoutGlobalScopes()->where('tipo_auditoria_campo', 'visita_calidad_suspensiones'))
            ->when($this->option('empresa'), fn ($q, $empresa) => $q->where('company_id', $empresa))
            ->chunkById(100, function ($reportes) use ($comparacion, $guardar, &$revisados, &$cambios): void {
                foreach ($reportes as $reporte) {
                    $revisados++;
                    $nueva = $comparacion->comparar($reporte);

                    if ($nueva == $reporte->comparacion && $nueva['resultado'] === $reporte->resultado_comparacion) {
                        continue;
                    }

                    $cambios[] = [
                        $reporte->id,
                        $reporte->numero_orden ?? '—',
                        $reporte->resultado_comparacion ?? '—',
                        $nueva['resultado'] ?? '—',
                    ];

                    if ($guardar) {
                        $reporte->forceFill([
                            'comparacion' => $nueva,
                            'resultado_comparacion' => $nueva['resultado'],
                        ])->saveQuietly();
                    }
                }
            });

        if ($cambios !== []) {
            $this->table(['Reporte', 'Orden', 'Resultado anterior', 'Resultado nuevo'], $cambios);
        }

        $total = count($cambios);

        $this->info($guardar
            ? "Reportes revisados: {$revisados}. Comparaciones actualizadas: {$total}."
            : "Reportes revisados: {$revisados}. Comparaciones que cambiarían: {$total}. Use --force para guardarlas.");

        return self::SUCCESS;
    }
}
