<?php

namespace App\Http\Controllers\Sst;

use App\Http\Controllers\Controller;
use App\Models\PreoperacionalMoto;
use App\Services\Sst\RegistroPreoperacional;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Muestra una foto de un preoperacional desde el almacenamiento de evidencias. La URL es firmada y temporal, y el
 * registro se resuelve con el filtro de empresa, así que solo se ven fotos de la propia empresa.
 */
class PreoperacionalFotoController extends Controller
{
    public static function urlTemporal(PreoperacionalMoto $preoperacional, int $indice, int $minutos = 30): string
    {
        return URL::temporarySignedRoute(
            'sst.preoperacionales.foto',
            now()->addMinutes($minutos),
            ['preoperacional' => $preoperacional->id, 'indice' => $indice],
        );
    }

    public function __invoke(PreoperacionalMoto $preoperacional, int $indice): StreamedResponse
    {
        $ruta = $preoperacional->fotos[$indice] ?? null;

        abort_unless(is_string($ruta) && str_starts_with($ruta, $preoperacional->company_id.'/sst/'), 404);

        $disco = Storage::disk('s3');

        try {
            $existe = $disco->exists($ruta);
            $tipo = $existe ? $disco->mimeType($ruta) : null;
            $flujo = $existe ? $disco->readStream($ruta) : null;
        } catch (Throwable) {
            $flujo = null;
        }

        abort_unless(is_resource($flujo) && in_array($tipo, RegistroPreoperacional::TIPOS_DE_FOTO, true), 404);

        return response()->stream(fn () => fpassthru($flujo), 200, [
            'Content-Type' => $tipo,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'max-age=1800, private',
            'Content-Disposition' => 'inline; filename="'.basename($ruta).'"',
        ]);
    }
}
