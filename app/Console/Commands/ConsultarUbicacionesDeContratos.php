<?php

namespace App\Console\Commands;

use App\Enums\EstadoOrden;
use App\Jobs\ConsultarUbicacionDelContratoJob;
use App\Models\Company;
use App\Models\OrdenJob;
use App\Models\SurveyRegistro;
use App\Services\survey123\UbicacionDelContrato;
use Illuminate\Console\Command;

/**
 * Pide al GIS el punto de los contratos de los registros y de las órdenes abiertas que todavía no lo tienen, y vuelve a
 * auditar los registros. Con ese punto las órdenes de los demás servicios muestran el mapa del predio.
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
            $contratosDeOrdenesAbiertas = OrdenJob::query()
                ->withoutGlobalScopes()
                ->where('company_id', $empresa)
                ->whereNull('survey_registro_id')
                ->whereNotIn('estado', [EstadoOrden::Completada, EstadoOrden::Cancelada])
                ->whereNotNull('contrato')
                ->distinct()
                ->pluck('contrato');

            $contratos = SurveyRegistro::query()
                ->withoutGlobalScopes()
                ->where('company_id', $empresa)
                ->whereNotNull('contrato')
                ->distinct()
                ->pluck('contrato')
                ->merge($contratosDeOrdenesAbiertas)
                ->map(fn ($contrato): string => trim((string) $contrato))
                ->unique()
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
