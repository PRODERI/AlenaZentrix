<?php

namespace App\Jobs;

use App\Models\Company;
use App\Models\SurveyRegistro;
use App\Services\survey123\AuditoriaSurveyRegistro;
use App\Services\survey123\UbicacionDelContrato;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Pregunta al GIS de Surtigas por el punto de un contrato (si no lo tenemos guardado) y vuelve a auditar los registros de ese
 * contrato, para que la regla «Ubicación del contrato» los tenga en cuenta. Solo para empresas con el GIS habilitado.
 */
class ConsultarUbicacionDelContratoJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    public int $timeout = 120;

    /** @return array<int, int> */
    public function backoff(): array
    {
        return [60, 300];
    }

    public function __construct(public readonly string $companyId, public readonly string $contrato) {}

    /** @return array<int, object> */
    public function middleware(): array
    {
        return [(new WithoutOverlapping("{$this->companyId}:{$this->contrato}"))->releaseAfter(60)->expireAfter(300)];
    }

    public function handle(UbicacionDelContrato $ubicaciones): void
    {
        $habilitada = Company::query()->withoutGlobalScopes()->whereKey($this->companyId)->where('gis_habilitado', true)->exists();

        if (! $habilitada || ! UbicacionDelContrato::contratoValido($this->contrato)) {
            return;
        }

        if ($ubicaciones->vigente($this->companyId, $this->contrato) === null) {
            // Si el GIS falla lanza una excepción y la cola reintenta más tarde.
            $ubicaciones->consultar($this->companyId, $this->contrato);
        }

        $auditor = new AuditoriaSurveyRegistro;

        SurveyRegistro::query()
            ->withoutGlobalScopes()
            ->where('company_id', $this->companyId)
            ->where('contrato', $this->contrato)
            ->each(fn (SurveyRegistro $registro) => $auditor->auditarYGuardar($registro));
    }

    public function failed(Throwable $e): void
    {
        Log::warning('No se pudo consultar la ubicación de un contrato en el GIS.', ['empresa' => $this->companyId, 'contrato' => $this->contrato, 'error' => $e->getMessage()]);
    }
}
