<?php

namespace App\Http\Controllers\Sst;

use App\Http\Controllers\Controller;
use App\Models\PreoperacionalMoto;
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
            abort_unless($disco->exists($ruta), 404);
            $tipo = $disco->mimeType($ruta) ?: 'image/jpeg';
        } catch (Throwable) {
            abort(404);
        }

        abort_unless(str_starts_with($tipo, 'image/'), 404);

        return response()->stream(fn () => fpassthru($disco->readStream($ruta)), 200, [
            'Content-Type' => $tipo,
            'Cache-Control' => 'max-age=1800, private',
            'Content-Disposition' => 'inline; filename="'.basename($ruta).'"',
        ]);
    }
}
