<?php

namespace App\Models;

use App\Services\survey123\EnvioDiarioDeExcel;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Constancia de cada envío (o intento de envío) del Excel de la auditoría por correo, con el respaldo del mensaje y del archivo.
 */
class EnvioExcel extends Model
{
    use HasUuids;

    public const ENVIADO = 'enviado';

    public const FALLIDO = 'fallido';

    public const AUTOMATICO = 'automatico';

    public const PRUEBA = 'prueba';

    /** Repite el período de un envío anterior. */
    public const REENVIO = 'reenvio';

    /** Período a elección de quien lo pide. */
    public const MANUAL = 'manual';

    /** @var array<string, string> */
    public const ORIGENES = [
        self::AUTOMATICO => 'automático',
        self::PRUEBA => 'prueba',
        self::REENVIO => 'reenvío',
        self::MANUAL => 'manual',
    ];

    protected $table = 'envios_excel';

    protected $fillable = [
        'company_id', 'origen', 'estado', 'destinatarios', 'desde', 'hasta', 'registros', 'error',
        'asunto', 'mensaje', 'archivo_nombre', 'archivo_ruta', 'archivo_tamano',
    ];

    protected function casts(): array
    {
        return ['destinatarios' => 'array', 'desde' => 'datetime', 'hasta' => 'datetime'];
    }

    /** El correo salió con el Excel adjunto: se envió y había registros. */
    public function llevaAdjunto(): bool
    {
        return $this->estado === self::ENVIADO && $this->registros > 0;
    }

    /** Hay una copia del Excel guardada y todavía existe en el almacenamiento. */
    public function tieneCopia(): bool
    {
        if ($this->archivo_ruta === null) {
            return false;
        }

        try {
            return Storage::disk(EnvioDiarioDeExcel::disco())->exists($this->archivo_ruta);
        } catch (Throwable) {
            return false;
        }
    }
}
