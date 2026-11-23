<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
    <title>Dashboard de Auditoría de Suspensiones</title>
    <style>
        @page { size: A4 landscape; margin: 28px 32px; }
        body { font-family: 'DejaVu Sans', Arial, sans-serif; font-size: 9pt; line-height: 1.25; color: #17222E; margin: 0; padding: 0; }
        h1 { font-size: 17pt; margin: 0; }
        .franja td { height: 5px; padding: 0; }
        .filtros { margin: 8px 0 4px 0; padding: 6px 10px; background: #F4F5F7; border: 1px solid #D9DCE1; font-size: 9pt; }
        .filtros li { margin: 0 0 2px 0; }
    </style>
</head>

<body>
    <h1>Dashboard de Auditoría de Suspensiones</h1>
    <div style="font-size:10pt;color:#5B6573;margin:2px 0 6px 0;">
        {{ $empresa ?: 'Alena Zentrix' }} &middot; Generado el {{ $generado }} (hora de Colombia)@if ($generadoPor) &middot; por {{ $generadoPor }}@endif
    </div>
    <table class="franja" style="width:100%;border-collapse:collapse;">
        <tr>
            <td style="background:#95C11F;width:25%;"></td>
            <td style="background:#FBBE12;width:25%;"></td>
            <td style="background:#E30613;width:25%;"></td>
            <td style="background:#17222E;width:25%;"></td>
        </tr>
    </table>

    <div class="filtros">
        <strong>Filtros aplicados</strong>
        @if (count($filtros) === 0)
            <div>Sin filtros: todos los registros de la empresa.</div>
        @else
            <ul style="margin:3px 0 0 16px;padding:0;">
                @foreach ($filtros as $linea)
                    <li>{{ $linea }}</li>
                @endforeach
            </ul>
        @endif
    </div>

    @if ($datos['total'] === 0)
        <p style="font-size:11pt;color:#5B6573;margin-top:14px;">No hay registros con estos filtros.</p>
    @endif

    @include('survey-auditoria.dashboard.contenido', ['pdf' => true, 'ordenable' => false])
</body>

</html>
