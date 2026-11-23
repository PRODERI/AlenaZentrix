<?php

namespace App\Console\Commands;

use App\Jobs\ConsultarUbicacionDelContratoJob;
use App\Models\Company;
use App\Models\SurveyRegistro;
use App\Services\survey123\UbicacionDelContrato;
use Illuminate\Console\Command;

/**
 * Pide al GIS el punto de los contratos de los registros que ya existen y todavía no lo tienen, y vuelve a auditarlos.
 * Un trabajo por contrato, escalonados para no saturar el GIS de Surtigas.
 */
class ConsultarUbicacionesDeContratos extends Command
{
    protected $signature = 'survey123:consultar-ubicaciones-contrato {--empresa= : Solo esta empresa (id)}';

    protected $description = 'Consulta en el GIS el punto de los contratos de los registros que todavía no lo tienen y vuelve a auditarlos.';

    /** Segundos entre una consulta al GIS y la siguiente. */
    private const SEGUNDOS_ENTRE_CONSULTAS = 2;

    public function handle(UbicacionDelContrato $ubicaciones): int
    {
        $empresas = Company::query()
            ->withoutGlobalScopes()
            ->where('gis_habilitado', true)
            ->when($this->option('empresa'), fn ($q, $empresa) => $q->whereKey($empresa))
            ->pluck('id');

        if ($empresas->isEmpty()) {
            $this->warn('No hay empresas con el GIS habilitado.');

            return self::SUCCESS;
        }

        $pedidos = 0;

        foreach ($empresas as $empresa) {
            $contratos = SurveyRegistro::query()
                ->withoutGlobalScopes()
                ->where('company_id', $empresa)
                ->whereNotNull('contrato')
                ->distinct()
                ->pluck('contrato')
                ->map(fn ($contrato): string => (string) $contrato)
                ->filter(fn (string $contrato): bool => UbicacionDelContrato::contratoValido($contrato))
                ->reject(fn (string $contrato): bool => $ubicaciones->vigente($empresa, $contrato) !== null);

            foreach ($contratos as $contrato) {
                ConsultarUbicacionDelContratoJob::dispatch($empresa, $contrato)->delay(now()->addSeconds($pedidos * self::SEGUNDOS_ENTRE_CONSULTAS));
                $pedidos++;
            }
        }

        $this->info("Consultas puestas en cola: {$pedidos}.");

        return self::SUCCESS;
    }
}
