<?php

namespace App\Http\Controllers;

use App\Exports\SurveyAuditoria\FiltrosSurveyExportacion;
use App\Exports\SurveyAuditoria\SurveyAuditoriaExport;
use App\Services\survey123\EstadisticasAuditoria;
use App\Services\TenantService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * PDF del dashboard de la auditoría de suspensiones, con los mismos filtros y cifras de la pantalla.
 */
class DashboardAuditoriaPdfController extends Controller
{
    public function __invoke(Request $request, EstadisticasAuditoria $estadisticas): Response
    {
        abort_unless($request->user()?->can('ordenes.ver'), 403);

        $empresaId = app(TenantService::class)->id() ?? $request->user()->company_id;
        abort_if($empresaId === null, 403);

        SurveyAuditoriaExport::ampliarRecursos();

        $filtros = FiltrosSurveyExportacion::desdeArreglo($empresaId, $request->query());
        $datos = $estadisticas->calcular($filtros);
        $ahora = now()->timezone(config('survey_auditoria.zona_horaria_excel'));

        $pdf = Pdf::loadView('pdf.dashboard-auditoria', [
            'datos' => $datos,
            'tecnicos' => $datos['tecnicos'],
            'visitas' => $datos['campo']['visitas'],
            'filtros' => $filtros->descripcion(),
            'empresa' => $request->user()->company?->nombre,
            'generadoPor' => $request->user()->fullName(),
            'generado' => $ahora->format('d/m/Y h:i a'),
        ])->setPaper('A4', 'landscape');

        return $pdf->download('dashboard-auditoria-suspensiones-'.$ahora->format('Y-m-d-Hi').'.pdf');
    }
}
