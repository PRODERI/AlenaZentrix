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

        $carpetasBorradas = $this->borrarPartesAbandonadas();

        $this->info("ZIP borrados: {$borrados}. Carpetas temporales borradas: {$carpetasBorradas}.");

        return self::SUCCESS;
    }

    /**
     * Borra las carpetas temporales de PDF (partes-*) de cadenas que no terminaron: las que llevan 12 horas sin cambios.
     * Una cadena viva escribe un PDF cada pocos segundos, así que nunca llega a ese plazo.
     */
    private function borrarPartesAbandonadas(): int
    {
        $disco = Storage::disk('local');
        $limite = now()->subHours(12)->getTimestamp();
        $borradas = 0;

        foreach ($disco->allDirectories(GenerarZipPdfAuditoriasJob::CARPETA) as $carpeta) {
            if (! str_starts_with(basename($carpeta), 'partes-')) {
                continue;
            }

            $ultimoCambio = collect($disco->files($carpeta))
                ->map(fn (string $archivo): int => $disco->lastModified($archivo))
                ->push((int) filemtime($disco->path($carpeta)))
                ->max();

            if ($ultimoCambio < $limite) {
                $disco->deleteDirectory($carpeta);
                $borradas++;
            }
        }

        return $borradas;
    }
}
