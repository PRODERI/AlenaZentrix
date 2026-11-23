<?php

namespace App\Console\Commands;

use App\Jobs\ReauditarRegistrosJob;
use App\Models\SurveyAdjunto;
use App\Models\SurveyRegistro;
use App\Services\survey123\HuellaDeFoto;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Calcula la huella visual de las fotos que todavía no la tienen (las copiadas antes de que existiera) y vuelve a auditar
 * los registros de las empresas afectadas para que la regla de fotos muy parecidas las tenga en cuenta.
 */
class CalcularHuellasDeFotos extends Command
{
    protected $signature = 'survey123:calcular-huellas
        {--empresa= : Solo las fotos de esta empresa (id)}
        {--sin-reauditar : No vuelve a auditar los registros al terminar}';

    protected $description = 'Calcula la huella visual de las fotos de Survey123 que no la tienen y vuelve a auditar los registros.';

    public function handle(): int
    {
        $disco = Storage::disk(config('services.survey123.disco_fotos'));
        $calculadas = 0;
        $sinHuella = 0;
        $registros = [];

        SurveyAdjunto::query()
            ->whereNull('huella')
            ->whereNotNull('ruta')
            ->where(fn ($q) => $q->whereNull('content_type')->orWhere('content_type', 'like', 'image/%'))
            ->when($this->option('empresa'), fn ($q, $empresa) => $q->whereHas('registro', fn ($r) => $r->withoutGlobalScopes()->where('company_id', $empresa)))
            ->chunkById(100, function ($adjuntos) use ($disco, &$calculadas, &$sinHuella, &$registros): void {
                foreach ($adjuntos as $adjunto) {
                    $huella = null;

                    try {
                        $contenido = $disco->get($adjunto->ruta);
                        $huella = is_string($contenido) ? HuellaDeFoto::calcular($contenido) : null;
                    } catch (Throwable $e) {
                        $this->warn("No se pudo leer {$adjunto->ruta}: {$e->getMessage()}");
                    }

                    if ($huella === null) {
                        $sinHuella++;

                        continue;
                    }

                    $adjunto->update(['huella' => $huella]);
                    $registros[$adjunto->survey_registro_id] = true;
                    $calculadas++;
                }
            });

        $this->info("Huellas calculadas: {$calculadas}. Fotos sin huella (no se pudieron leer o no son imagen): {$sinHuella}.");

        if ($registros === [] || $this->option('sin-reauditar')) {
            return self::SUCCESS;
        }

        $empresas = SurveyRegistro::query()->withoutGlobalScopes()->whereIn('id', array_keys($registros))->distinct()->pluck('company_id');

        foreach ($empresas as $empresa) {
            ReauditarRegistrosJob::dispatch($empresa);
        }

        $this->info("Se puso en cola la nueva auditoría de los registros de {$empresas->count()} empresa(s).");

        return self::SUCCESS;
    }
}
