{{-- Resumen común a las dos pestañas: tarjetas KPI del reporte de Survey123 y de la auditoría de campo. Usa las variables de contenido.blade.php. --}}
    <h3 style="{{ $seccion }} margin-top:4px;">Resumen</h3>
    <div data-test="kpis-reporte">
        <p style="{{ $ayuda }}margin-top:8px;"><strong>Reporte del técnico (Survey123)</strong></p>
        @include('survey-auditoria.dashboard.tarjetas', ['tarjetas' => $resumenReporte, 'porFila' => 5])
    </div>
    <div data-test="kpis-campo">
        <p style="{{ $ayuda }}"><strong>Auditoría de campo</strong></p>
        @include('survey-auditoria.dashboard.tarjetas', ['tarjetas' => $resumenCampo, 'porFila' => 5])
    </div>
