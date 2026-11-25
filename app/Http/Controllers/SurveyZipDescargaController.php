<?php

namespace App\Http\Controllers;

use App\Jobs\GenerarZipPdfAuditoriasJob;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Descarga (una sola vez) el ZIP de PDF que generó el usuario autenticado. La ruta exige URL firmada. */
class SurveyZipDescargaController extends Controller
{
    public function __invoke(Request $request): BinaryFileResponse
    {
        $ruta = (string) $request->query('path', '');
        $usuario = $request->user();

        abort_unless($usuario !== null, 403);
        abort_if($ruta === '' || str_contains($ruta, '..') || str_contains($ruta, '\\'), 403);
        abort_unless(str_starts_with($ruta, GenerarZipPdfAuditoriasJob::CARPETA."/{$usuario->id}/"), 403);

        $disco = Storage::disk('local');
        abort_unless($disco->exists($ruta), 404);

        return response()->download($disco->path($ruta), basename($ruta))->deleteFileAfterSend(true);
    }
}
