<?php

namespace App\Console\Commands;

use App\Models\EnvioExcel;
use App\Services\survey123\EnvioDiarioDeExcel;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Borra las copias de los Excel enviados que ya pasaron el plazo de conservación. La fila del envío queda con sus datos.
 */
class LimpiarEnviosExcel extends Command
{
    protected $signature = 'survey123:limpiar-envios-excel';

    protected $description = 'Borra las copias guardadas de los Excel enviados por correo que ya superaron el plazo de conservación.';

    public function handle(): int
    {
        $dias = max(1, (int) config('services.survey123.envios_excel_dias'));
        $disco = Storage::disk(EnvioDiarioDeExcel::disco());
        $borrados = 0;

        EnvioExcel::query()
            ->whereNotNull('archivo_ruta')
            ->where('created_at', '<', now()->subDays($dias))
            ->each(function (EnvioExcel $envio) use ($disco, &$borrados): void {
                try {
                    $disco->delete($envio->archivo_ruta);
                } catch (Throwable $e) {
                    $this->warn("No se pudo borrar {$envio->archivo_ruta}: {$e->getMessage()}");

                    return;
                }

                $envio->update(['archivo_ruta' => null, 'archivo_tamano' => null]);
                $borrados++;
            });

        $this->info("Copias borradas: {$borrados} (más de {$dias} días).");

        return self::SUCCESS;
    }
}
