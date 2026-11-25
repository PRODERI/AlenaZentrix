<?php

namespace App\Http\Controllers;

use App\Models\SurveyRegistro;
use App\Services\survey123\DatosPdfAuditoria;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * PDF de un registro de la auditoría de suspensiones. El registro llega por route model binding, así que
 * el CompanyScope impide descargar el de otra empresa.
 */
class SurveyRegistroPdfController extends Controller
{
    public function __invoke(Request $request, SurveyRegistro $registro, DatosPdfAuditoria $datos): Response
    {
        abort_unless($request->user()?->can('ordenes.ver'), 403);

        ini_set('memory_limit', '512M');

        $pdf = Pdf::loadView('pdf.auditoria-suspension', $datos->armar($registro))->setPaper('A4', 'portrait');

        return $pdf->download('auditoria-suspension-'.Str::slug((string) $registro->orden_trabajo).'.pdf');
    }
}
