<?php

namespace App\Jobs;

use App\Models\SurveyRegistro;
use App\Models\User;
use Filament\Notifications\Notification as AvisoFilament;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Prepara el ZIP con el PDF de cada registro pedido y lo reparte en una cadena de trabajos cortos: uno por PDF
 * ({@see GenerarPdfParaZipAuditoriaJob}) y uno final que arma el ZIP y avisa ({@see ArmarZipPdfAuditoriasJob}).
 * Así un reinicio del trabajador solo repite un PDF y no tumba el ZIP entero. Solo toma registros de la empresa del usuario.
 */
class GenerarZipPdfAuditoriasJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 120;

    public const CARPETA = 'zips-auditoria';

    /** @param array<int, string> $registroIds */
    public function __construct(
        public array $registroIds,
        private string $userId,
    ) {}

    public function handle(): void
    {
        $usuario = User::query()->withoutGlobalScopes()->find($this->userId);

        if ($usuario === null || $usuario->company_id === null) {
            throw new RuntimeException('El usuario que pidió el ZIP ya no existe.');
        }

        $registros = SurveyRegistro::query()
            ->withoutGlobalScopes()
            ->where('company_id', $usuario->company_id)
            ->whereIn('id', $this->registroIds)
            ->orderBy('orden_trabajo')
            ->get(['id', 'orden_trabajo']);

        if ($registros->isEmpty()) {
            throw new RuntimeException('No hay registros para generar el ZIP.');
        }

        $marca = now()->format('YmdHis').'-'.uniqid();
        $carpeta = self::CARPETA."/{$usuario->id}/partes-{$marca}";
        $rutaZip = self::CARPETA."/{$usuario->id}/auditoria-suspensiones-{$marca}.zip";
        Storage::disk('local')->makeDirectory($carpeta);

        $nombres = [];
        $pasos = $registros
            ->map(fn (SurveyRegistro $registro): GenerarPdfParaZipAuditoriaJob => new GenerarPdfParaZipAuditoriaJob(
                $registro->id, $usuario->id, $carpeta, $this->nombreUnico($registro, $nombres),
            ))
            ->all();

        $userId = $usuario->id;

        Bus::chain([...$pasos, new ArmarZipPdfAuditoriasJob($carpeta, $rutaZip, $userId)])
            ->catch(function (Throwable $e) use ($userId, $carpeta): void {
                GenerarZipPdfAuditoriasJob::avisarFallo($userId, $e, $carpeta);
            })
            ->dispatch();
    }

    public function failed(?Throwable $exception): void
    {
        self::avisarFallo($this->userId, $exception);
    }

    /** Registra el fallo, borra los PDF a medio armar y avisa al usuario que pidió el ZIP. */
    public static function avisarFallo(string $userId, ?Throwable $exception, ?string $carpeta = null): void
    {
        Log::error('Falló el ZIP de PDF de auditoría de suspensiones', ['error' => $exception?->getMessage()]);

        if ($carpeta !== null) {
            Storage::disk('local')->deleteDirectory($carpeta);
        }

        $usuario = User::query()->withoutGlobalScopes()->find($userId);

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
