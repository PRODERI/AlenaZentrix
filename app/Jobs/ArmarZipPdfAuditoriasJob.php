<?php

namespace App\Jobs;

use App\Models\User;
use App\Notifications\ZipPdfAuditoriasListoNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/**
 * Último paso de la cadena de {@see GenerarZipPdfAuditoriasJob}: mete en el ZIP los PDF que quedaron en la carpeta temporal,
 * agrega LEEME.txt con los que fallaron, borra la carpeta y avisa al usuario.
 */
class ArmarZipPdfAuditoriasJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 600;

    public function __construct(
        public string $carpeta,
        public string $rutaZip,
        public string $userId,
    ) {}

    public function handle(): void
    {
        $disco = Storage::disk('local');
        $usuario = User::query()->withoutGlobalScopes()->find($this->userId);

        if ($usuario === null) {
            $disco->deleteDirectory($this->carpeta);

            return;
        }

        $pdfs = collect($disco->files($this->carpeta))->filter(fn (string $ruta): bool => Str::endsWith($ruta, '.pdf'))->sort()->values();
        $archivoFallidos = "{$this->carpeta}/".GenerarPdfParaZipAuditoriaJob::ARCHIVO_FALLIDOS;
        $fallidos = $disco->exists($archivoFallidos)
            ? array_values(array_filter(array_map('trim', explode("\n", (string) $disco->get($archivoFallidos)))))
            : [];

        if ($pdfs->isEmpty() && $fallidos === []) {
            $disco->deleteDirectory($this->carpeta);

            throw new RuntimeException('No hay registros para generar el ZIP.');
        }

        $zip = new ZipArchive;

        if ($zip->open($disco->path($this->rutaZip), ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('No se pudo crear el archivo ZIP.');
        }

        foreach ($pdfs as $pdf) {
            $zip->addFile($disco->path($pdf), basename($pdf));
        }

        if ($fallidos !== []) {
            $zip->addFromString('LEEME.txt', implode(PHP_EOL, $fallidos).PHP_EOL);
        }

        if (! $zip->close()) {
            throw new RuntimeException('No se pudo guardar el archivo ZIP.');
        }

        $url = URL::temporarySignedRoute('operaciones.survey-auditoria.zip-descarga', now()->addMinutes(60), ['path' => $this->rutaZip]);
        $usuario->notify(new ZipPdfAuditoriasListoNotification($url, $pdfs->count(), count($fallidos)));

        $disco->deleteDirectory($this->carpeta);
    }
}
