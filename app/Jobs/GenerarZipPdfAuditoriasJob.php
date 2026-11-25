<?php

namespace App\Jobs;

use App\Models\SurveyRegistro;
use App\Models\User;
use App\Notifications\ZipPdfAuditoriasListoNotification;
use App\Services\survey123\DatosPdfAuditoria;
use Barryvdh\DomPDF\Facade\Pdf;
use Filament\Notifications\Notification as AvisoFilament;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * Genera un ZIP con el PDF de cada registro pedido y avisa al usuario cuando está listo.
 * Solo toma registros de la empresa del usuario que lo pidió.
 */
class GenerarZipPdfAuditoriasJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 1800;

    public const CARPETA = 'zips-auditoria';

    /** @param array<int, string> $registroIds */
    public function __construct(
        public array $registroIds,
        private string $userId,
    ) {}

    public function handle(DatosPdfAuditoria $datos): void
    {
        ini_set('memory_limit', '512M');

        $usuario = User::query()->withoutGlobalScopes()->find($this->userId);

        if ($usuario === null || $usuario->company_id === null) {
            throw new RuntimeException('El usuario que pidió el ZIP ya no existe.');
        }

        $disco = Storage::disk('local');
        $ruta = self::CARPETA."/{$usuario->id}/auditoria-suspensiones-".now()->format('YmdHis').'-'.uniqid().'.zip';
        $disco->makeDirectory(dirname($ruta));
        $absoluta = $disco->path($ruta);

        $zip = new ZipArchive;

        if ($zip->open($absoluta, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('No se pudo crear el archivo ZIP.');
        }

        $incluidos = 0;
        $fallidos = [];
        $nombres = [];

        SurveyRegistro::query()
            ->withoutGlobalScopes()
            ->where('company_id', $usuario->company_id)
            ->whereIn('id', $this->registroIds)
            ->orderBy('orden_trabajo')
            ->chunk(10, function ($registros) use ($zip, $datos, &$incluidos, &$fallidos, &$nombres): void {
                foreach ($registros as $registro) {
                    try {
                        $contenido = Pdf::loadView('pdf.auditoria-suspension', $datos->armar($registro))
                            ->setPaper('A4', 'portrait')
                            ->output();

                        $zip->addFromString($this->nombreUnico($registro, $nombres), $contenido);
                        $incluidos++;
                    } catch (Throwable $e) {
                        $fallidos[] = (string) $registro->orden_trabajo;
                        Log::warning("No se pudo generar el PDF de la OT {$registro->orden_trabajo}", ['error' => $e->getMessage()]);
                    } finally {
                        unset($contenido);
                        gc_collect_cycles();
                    }
                }
            });

        if ($fallidos !== []) {
            $lineas = array_map(fn (string $ot): string => "No se pudo generar: OT {$ot}", $fallidos);
            $zip->addFromString('LEEME.txt', implode(PHP_EOL, $lineas).PHP_EOL);
        }

        if (! $zip->close()) {
            throw new RuntimeException('No se pudo guardar el archivo ZIP.');
        }

        if ($incluidos === 0 && $fallidos === []) {
            $disco->delete($ruta);
            throw new RuntimeException('No hay registros para generar el ZIP.');
        }

        $url = URL::temporarySignedRoute(
            'operaciones.survey-auditoria.zip-descarga',
            now()->addMinutes(60),
            ['path' => $ruta],
        );

        $usuario->notify(new ZipPdfAuditoriasListoNotification($url, $incluidos, count($fallidos)));
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('Falló el ZIP de PDF de auditoría de suspensiones', ['error' => $exception?->getMessage()]);

        $usuario = User::query()->withoutGlobalScopes()->find($this->userId);

        if ($usuario === null) {
            return;
        }

        AvisoFilament::make()
            ->title('No se pudo generar el ZIP de PDF')
            ->body('Intenta de nuevo; si el problema sigue, avisa a soporte.')
            ->danger()
            ->sendToDatabase($usuario);
    }

    /** @param array<string, true> $usados */
    private function nombreUnico(SurveyRegistro $registro, array &$usados): string
    {
        $base = 'auditoria-suspension-'.Str::slug((string) $registro->orden_trabajo);
        $nombre = "{$base}.pdf";
        $contador = 2;

        while (isset($usados[$nombre])) {
            $nombre = "{$base}-{$contador}.pdf";
            $contador++;
        }

        $usados[$nombre] = true;

        return $nombre;
    }
}
