<?php

namespace App\Jobs;

use App\Models\SurveyRegistro;
use App\Services\survey123\DatosPdfAuditoria;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Genera el PDF de un registro y lo deja en la carpeta temporal del ZIP. Es un paso de la cadena que arma
 * {@see GenerarZipPdfAuditoriasJob}: si el trabajador se reinicia, solo se repite este PDF y no todo el ZIP.
 * Si el PDF no se puede generar, la OT se anota para el LEEME.txt y la cadena sigue.
 */
class GenerarPdfParaZipAuditoriaJob implements ShouldQueue
{
    use Queueable;

    public const ARCHIVO_FALLIDOS = 'fallidos.txt';

    public int $tries = 3;

    public int $timeout = 300;

    /** @return array<int, int> */
    public function backoff(): array
    {
        return [10, 30];
    }

    public function __construct(
        public string $registroId,
        public string $userId,
        public string $carpeta,
        public string $nombre,
    ) {}

    public function handle(DatosPdfAuditoria $datos): void
    {
        ini_set('memory_limit', '512M');

        $disco = Storage::disk('local');
        $registro = SurveyRegistro::query()->withoutGlobalScopes()->find($this->registroId);

        if ($registro === null) {
            $disco->append("{$this->carpeta}/".self::ARCHIVO_FALLIDOS, 'No se pudo generar: el registro ya no existe');

            return;
        }

        try {
            $contenido = Pdf::loadView('pdf.auditoria-suspension', $datos->armar($registro))
                ->setPaper('A4', 'portrait')
                ->output();

            $disco->put("{$this->carpeta}/{$this->nombre}", $contenido);
        } catch (Throwable $e) {
            $disco->append("{$this->carpeta}/".self::ARCHIVO_FALLIDOS, "No se pudo generar: OT {$registro->orden_trabajo}");
            Log::warning("No se pudo generar el PDF de la OT {$registro->orden_trabajo}", ['error' => $e->getMessage()]);
        }
    }
}
