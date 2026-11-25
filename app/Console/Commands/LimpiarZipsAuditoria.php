<?php

namespace App\Console\Commands;

use App\Jobs\GenerarZipPdfAuditoriasJob;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/** Borra los ZIP de PDF de auditoría que ya pasaron el plazo de descarga (el enlace dura 60 minutos). */
class LimpiarZipsAuditoria extends Command
{
    protected $signature = 'auditoria:limpiar-zips';

    protected $description = 'Borra los ZIP de PDF de auditoría de suspensiones con más de 2 horas.';

    public function handle(): int
    {
        $disco = Storage::disk('local');
        $limite = now()->subHours(2)->getTimestamp();
        $borrados = 0;

        foreach ($disco->allFiles(GenerarZipPdfAuditoriasJob::CARPETA) as $archivo) {
            if (str_ends_with($archivo, '.zip') && $disco->lastModified($archivo) < $limite) {
                $disco->delete($archivo);
                $borrados++;
            }
        }

        $this->info("ZIP borrados: {$borrados}.");

        return self::SUCCESS;
    }
}
