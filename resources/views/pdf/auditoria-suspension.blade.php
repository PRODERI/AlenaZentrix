<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
    <title>Informe de Auditoría de Suspensión - {{ $registro->orden_trabajo }}</title>
    <style>
        @page {
            size: A4;
            margin: 155px 50px 110px 50px;
        }

        body {
            font-family: 'DejaVu Sans', Arial, sans-serif;
            font-size: 9pt;
            line-height: 1.2;
            color: #333;
            margin: 0;
            padding: 0;
        }

        .header {
            position: fixed;
            top: -143px;
            left: 0;
            right: 0;
            height: 133px;
            background: white;
            padding: 10px 50px 6px 50px;
            z-index: 1000;
        }

        .header-inner {
            width: 100%;
            border-collapse: collapse;
        }

        .header-td-center {
            text-align: left;
            vertical-align: middle;
        }

        .header-td-proderi {
            width: 140px;
            text-align: right;
            vertical-align: middle;
        }

        .logo-proderi {
            width: 130px;
            height: auto;
        }

        .header h1 {
            color: #003E72;
            font-size: 13pt;
            margin: 0 0 3px 0;
            font-weight: bold;
        }

        .header h2 {
            color: #64748b;
            font-size: 9pt;
            margin: 0 0 4px 0;
            font-weight: normal;
        }

        .header-meta {
            font-size: 7.5pt;
            color: #64748b;
            margin-top: 3px;
        }

        .header-separator {
            position: fixed;
            top: -10px;
            left: 50px;
            right: 50px;
            height: 0;
            border-top: 2px solid #003E72;
            z-index: 999;
        }

        .footer {
            position: fixed;
            bottom: -95px;
            left: 0;
            right: 0;
            height: 75px;
            background: white;
            border-top: 2px solid #003E72;
            padding: 10px 50px;
            font-size: 7pt;
            color: #64748b;
            text-align: center;
        }

        .footer-line {
            font-weight: bold;
            margin-bottom: 2px;
        }

        .footer-legal {
            font-size: 6pt;
            line-height: 1.25;
            text-align: justify;
        }

        .hallazgos-box {
            border: 2px solid #003E72;
            border-radius: 8px;
            padding: 10px 12px;
            margin: 6px 0;
            background-color: #f0f4f9;
        }

        .hallazgos-contadores {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 8px;
        }

        .hallazgos-contadores td {
            width: 50%;
            text-align: center;
            padding: 4px;
        }

        .contador-numero {
            font-size: 22pt;
            font-weight: bold;
        }

        .contador-etiqueta {
            font-size: 7.5pt;
            font-weight: bold;
            color: #64748b;
        }

        .hallazgo-item {
            width: 100%;
            border-collapse: collapse;
            background-color: #ffffff;
            border: 1px solid #e5e7eb;
            border-left: 4px solid #64748b;
            margin-bottom: 6px;
            page-break-inside: avoid;
        }

        .hallazgo-item td {
            padding: 7px 10px;
            vertical-align: top;
        }

        .hallazgo-item .hallazgo-badge {
            width: 52px;
            padding-right: 0;
        }

        .hallazgo-item .hallazgo-texto {
            font-size: 8.5pt;
            line-height: 1.4;
            color: #1f2937;
            word-wrap: break-word;
        }

        .hallazgo-origen {
            font-size: 6.5pt;
            font-weight: bold;
            color: #64748b;
            text-transform: uppercase;
            margin-bottom: 2px;
        }

        .hallazgo-item-error {
            background-color: #fef2f2;
            border-color: #fecaca;
            border-left-color: #ef4444;
        }

        .hallazgo-item-alerta {
            background-color: #fff7ed;
            border-color: #fed7aa;
            border-left-color: #f97316;
        }

        /* Con muchos hallazgos el recuadro se compacta para que no ocupe páginas enteras. */
        .hallazgos-compacto .hallazgos-contadores {
            margin-bottom: 4px;
        }

        .hallazgos-compacto .hallazgos-contadores td {
            padding: 2px;
        }

        .hallazgos-compacto .contador-numero {
            font-size: 15pt;
        }

        .hallazgos-compacto .hallazgo-item {
            border-left-width: 3px;
            margin-bottom: 3px;
        }

        .hallazgos-compacto .hallazgo-item td {
            padding: 3px 8px;
            vertical-align: middle;
        }

        .hallazgos-compacto .hallazgo-item .hallazgo-badge {
            width: 44px;
        }

        .hallazgos-compacto .badge {
            padding: 1px 6px;
            font-size: 6.5pt;
        }

        .hallazgos-compacto .hallazgo-texto {
            font-size: 7.5pt;
            line-height: 1.25;
        }

        .hallazgos-compacto .hallazgo-origen {
            display: inline;
            margin: 0 4px 0 0;
        }

        .hallazgo-sin {
            font-size: 9pt;
            font-weight: bold;
            color: #047857;
            text-align: center;
            padding: 6px;
        }

        .content {
            margin-top: 10px;
        }

        .section {
            margin: 10px 0;
            page-break-inside: avoid;
        }

        .section-largo {
            margin: 10px 0;
        }

        .section-title {
            color: #003E72;
            font-size: 10pt;
            font-weight: bold;
            margin: 12px 0 5px 0;
            padding-bottom: 3px;
            border-bottom: 1px solid #e5e7eb;
            page-break-after: avoid;
        }

        .sub-title {
            color: #003E72;
            font-size: 8.5pt;
            font-weight: bold;
            margin: 10px 0 3px 0;
            page-break-after: avoid;
        }

        .info-box {
            border: 1px solid #003E72;
            border-radius: 6px;
            padding: 8px 10px;
            margin: 5px 0;
            background-color: #f8f9fa;
            page-break-inside: avoid;
        }

        .tabla-tecnica {
            width: 100%;
            border-collapse: collapse;
        }

        .tabla-tecnica td,
        .tabla-tecnica th {
            border: 1px solid #ccc;
            padding: 5px 8px;
            font-size: 8pt;
            vertical-align: middle;
            text-align: left;
        }

        .tabla-tecnica th {
            background-color: #e8edf5;
            font-weight: bold;
            color: #003E72;
        }

        .tabla-tecnica .lbl {
            background-color: #e8edf5;
            font-weight: bold;
            color: #003E72;
            width: 22%;
        }

        .tabla-tecnica .val {
            width: 28%;
            color: #222;
            word-wrap: break-word;
        }

        .tabla-tecnica .center {
            text-align: center;
        }

        .tabla-checks .lbl {
            width: 20%;
        }

        .tabla-checks .val {
            width: 24%;
        }

        .tabla-checks .chk {
            width: 6%;
            text-align: center;
            font-size: 10pt;
            font-weight: bold;
            padding: 3px 2px;
        }

        .tabla-checks .subtitulo {
            background-color: #003E72;
            color: white;
            font-weight: bold;
            font-size: 8pt;
            letter-spacing: 1px;
        }

        .chk-ok {
            color: #16a34a;
        }

        .chk-error {
            color: #ef4444;
        }

        .chk-alerta {
            color: #f97316;
        }

        .chk-na {
            color: #9ca3af;
        }

        .leyenda-checks {
            font-size: 7pt;
            color: #64748b;
            margin-top: 4px;
        }

        .badge {
            display: inline-block;
            padding: 2px 8px;
            border-radius: 10px;
            font-size: 7pt;
            font-weight: bold;
            color: white;
        }

        .badge-red {
            background-color: #ef4444;
        }

        .badge-orange {
            background-color: #f97316;
        }

        .badge-green {
            background-color: #10b981;
        }

        .badge-gray {
            background-color: #64748b;
        }

        .badge-blue {
            background-color: #003E72;
        }

        .badge-grande {
            font-size: 9pt;
            padding: 4px 12px;
            border-radius: 12px;
        }

        .content-box {
            border: 1px solid #003E72;
            border-radius: 6px;
            background-color: #f8f9fa;
            padding: 8px 10px;
            margin: 5px 0;
            word-wrap: break-word;
            font-size: 8pt;
            line-height: 1.4;
        }

        .muted {
            color: #64748b;
            font-style: italic;
        }

        .resumen-tabla {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 6px;
        }

        .resumen-tabla td {
            padding: 2px 10px 2px 0;
            font-size: 8pt;
            color: #003E72;
            font-weight: bold;
        }

        .evidencias-tabla {
            width: 100%;
            border-collapse: collapse;
            margin-top: 4px;
            page-break-inside: avoid;
        }

        .evidencia-marco {
            width: 33.33%;
            height: 190px;
            padding: 4px;
            vertical-align: middle;
            text-align: center;
        }

        .evidencia-pie {
            width: 33.33%;
            padding: 2px 4px 8px 4px;
            vertical-align: top;
            text-align: center;
        }

        .evidencia-img {
            max-width: 100%;
            max-height: 182px;
            border: 1px solid #e5e7eb;
            border-radius: 4px;
        }

        .evidencia-tipo {
            font-size: 7.5pt;
            font-weight: bold;
            color: #003E72;
        }

        .evidencia-num {
            font-size: 6.5pt;
            color: #64748b;
        }

        .evidencia-aviso {
            font-size: 6.5pt;
            color: #b45309;
            margin-top: 1px;
        }

        .decision-box {
            border: 2px solid #003E72;
            border-radius: 8px;
            padding: 10px 14px;
            margin: 6px 0;
            background-color: #f0f4f9;
            page-break-inside: avoid;
        }

        .decision-meta {
            font-size: 7.5pt;
            color: #64748b;
            margin: 4px 0;
        }

        .decision-meta strong {
            color: #333;
        }

        .firma-section {
            margin-top: 20px;
            page-break-inside: avoid;
        }

        .firma-box {
            border: 2px solid #003E72;
            border-radius: 8px;
            padding: 14px 18px;
            margin: 6px 0;
            background-color: #f0f4f9;
        }

        .firma-badge {
            display: inline-block;
            background-color: #10b981;
            color: white;
            padding: 3px 10px;
            border-radius: 10px;
            font-size: 8pt;
            font-weight: bold;
            margin-bottom: 10px;
        }

        .firma-linea {
            border-top: 1.5px solid #003E72;
            margin: 14px 0 8px 0;
            width: 220px;
        }

        .firma-nombre {
            font-weight: bold;
            font-size: 10pt;
            color: #003E72;
            margin-bottom: 2px;
        }

        .firma-meta {
            font-size: 7.5pt;
            color: #64748b;
            margin: 2px 0;
        }

        .firma-meta strong {
            color: #333;
        }
    </style>
</head>

<body>
    @php
        $n = 0;
        $badgeDecision = static fn (?string $color): string => match ($color) {
            'success' => 'background-color:#10b981;',
            'warning' => 'background-color:#f97316;',
            'danger' => 'background-color:#ef4444;',
            default => 'background-color:#64748b;',
        };
        $fechaRegistro = $registro->fecha_registro?->format('d/m/Y h:i a');
    @endphp

    <div class="header">
        <table class="header-inner">
            <tr>
                <td class="header-td-center">
                    <h1>INFORME DE AUDITORÍA DE SUSPENSIÓN</h1>
                    <h2>{{ $empresa }}</h2>
                    <div class="header-meta">
                        OT: <strong>{{ $registro->orden_trabajo ?? '—' }}</strong>
                        &nbsp;&nbsp;|&nbsp;&nbsp;
                        Contrato: <strong>{{ $registro->contrato ?? '—' }}</strong>
                        &nbsp;&nbsp;|&nbsp;&nbsp;
                        Fecha: <strong>{{ $generado }}</strong>
                    </div>
                </td>
                <td class="header-td-proderi">
                    <img src="{{ $logoProderi }}" class="logo-proderi" alt="PRODERI">
                </td>
            </tr>
        </table>
    </div>

    <div class="header-separator"></div>

    <div class="footer">
        <div class="footer-line">PRODERI S.A.S. — Documento confidencial de uso exclusivo para la finalidad con que fue entregado</div>
        <div class="footer-legal">Contiene información y datos personales protegidos por la Ley 1581 de 2012 (protección de datos personales) y por la Ley 23 de 1982 (derechos de autor). Se prohíbe su reproducción, divulgación, cesión o uso para fines distintos, total o parcial, sin autorización escrita de PRODERI S.A.S. El uso indebido de esta información genera responsabilidad civil y penal.</div>
        <div class="footer-legal">© {{ date('Y') }} PRODERI S.A.S. Todos los derechos reservados.</div>
    </div>

    <script type="text/php">
        if (isset($pdf)) {
            $text = "Página {PAGE_NUM} de {PAGE_COUNT}";
            $size = 7;
            $font = $fontMetrics->getFont("DejaVu Sans");
            $width = $fontMetrics->get_text_width($text, $font, $size);
            $pageWidth = $pdf->get_width();
            $x = ($pageWidth - $width) / 2;
            $y = $pdf->get_height() - 90;
            $pdf->page_text($x, $y, $text, $font, $size, array(0.4, 0.45, 0.53));
        }
    </script>

    <div class="content">

        {{-- Datos del registro --}}
        <div class="section">
            <div class="section-title">{{ ++$n }}. DATOS REGISTRADOS POR EL TÉCNICO</div>
            @php
                $iconos = ['ok' => '✔', 'error' => '✖', 'alerta' => '⚠', 'na' => '—'];
                $celdaCheck = fn (string $estado): string => '<td class="chk chk-'.$estado.'">'.$iconos[$estado].'</td>';
            @endphp
            <table class="tabla-tecnica tabla-checks">
                <tr>
                    <td class="lbl">Orden de trabajo</td>
                    <td class="val">{{ $registro->orden_trabajo ?? '—' }}</td>
                    {!! $celdaCheck($checks->dato('orden_trabajo')) !!}
                    <td class="lbl">Contrato</td>
                    <td class="val">{{ $registro->contrato ?? '—' }}</td>
                    {!! $celdaCheck($checks->dato('contrato')) !!}
                </tr>
                <tr>
                    <td class="lbl">ObjectID</td>
                    <td class="val" colspan="5">{{ $registro->object_id ?? '—' }}</td>
                </tr>
                <tr>
                    <td class="lbl">Fecha de registro</td>
                    <td class="val">{{ $fechaRegistro ?? '—' }}</td>
                    {!! $celdaCheck($checks->dato('fecha_registro')) !!}
                    <td class="lbl">Técnico</td>
                    <td class="val">{{ $registro->tecnico ?? '—' }}</td>
                    {!! $celdaCheck($checks->dato('tecnico')) !!}
                </tr>
                <tr>
                    <td class="lbl">Actividad</td>
                    <td class="val">{{ $registro->actividad ?? '—' }}</td>
                    {!! $celdaCheck($checks->dato('actividad')) !!}
                    <td class="lbl">Categoría</td>
                    <td class="val">{{ $registro->categoria ?? '—' }}</td>
                    {!! $celdaCheck($checks->dato('categoria')) !!}
                </tr>
                <tr>
                    <td class="lbl">¿Suspensión ejecutada?</td>
                    <td class="val">
                        @if ($registro->suspension_ejecutada)
                            <span class="badge badge-green">Sí</span>
                        @else
                            <span class="badge badge-orange">No</span>
                        @endif
                    </td>
                    {!! $celdaCheck($checks->dato('suspension_ejecutada')) !!}
                    <td class="lbl">Método</td>
                    <td class="val">{{ $metodo ?: '—' }}</td>
                    {!! $celdaCheck($checks->dato('metodo_suspension')) !!}
                </tr>
                <tr>
                    <td class="lbl">Serie del medidor</td>
                    <td class="val">{{ $registro->serie_medidor ?? '—' }}</td>
                    {!! $celdaCheck($checks->dato('serie_medidor')) !!}
                    <td class="lbl">Lectura</td>
                    <td class="val">{{ $registro->lectura_medidor ?? '—' }}</td>
                    {!! $celdaCheck($checks->dato('lectura_medidor')) !!}
                </tr>
                <tr>
                    <td class="lbl">Serie de la sonda</td>
                    <td class="val">{{ $registro->serie_sonda ?? '—' }}</td>
                    {!! $celdaCheck($checks->dato('serie_sonda')) !!}
                    <td class="lbl">Serie de caps</td>
                    <td class="val">{{ $registro->serie_caps ?? '—' }}</td>
                    {!! $celdaCheck($checks->dato('serie_caps')) !!}
                </tr>
                <tr>
                    <td class="lbl">Motivo de no ejecución</td>
                    <td class="val" colspan="4">{{ $motivo ?: '—' }}</td>
                    {!! $celdaCheck($checks->dato('motivo_no_ejecucion')) !!}
                </tr>
                <tr>
                    <td class="lbl">Justificación</td>
                    <td class="val" colspan="4">{{ $registro->justificacion ?: '—' }}</td>
                    {!! $celdaCheck($checks->dato('justificacion')) !!}
                </tr>
                <tr>
                    <td class="lbl">Ubicación</td>
                    <td class="val" colspan="4">
                        Latitud: {{ $ubicacion['latitud'] ?? '—' }}
                        &nbsp;|&nbsp; Longitud: {{ $ubicacion['longitud'] ?? '—' }}
                        &nbsp;|&nbsp; Distancia al contrato: {{ $ubicacion['distancia'] ?? '—' }}
                    </td>
                    {!! $celdaCheck($checks->dato('ubicacion')) !!}
                </tr>
                @if (count($checksDeFotos) > 0)
                    <tr>
                        <td class="subtitulo" colspan="6">FOTOS</td>
                    </tr>
                    @foreach (array_chunk($checksDeFotos, 2) as $par)
                        <tr>
                            @foreach ($par as $foto)
                                <td class="lbl">{{ $foto['etiqueta'] }}</td>
                                <td class="val">{{ $foto['cantidad'] }} {{ $foto['cantidad'] === 1 ? 'foto' : 'fotos' }}</td>
                                {!! $celdaCheck($foto['estado']) !!}
                            @endforeach
                            @if (count($par) === 1)
                                <td colspan="3"></td>
                            @endif
                        </tr>
                    @endforeach
                @endif
            </table>
            <div class="leyenda-checks">
                <span class="chk-ok">✔</span> Sin hallazgos &nbsp;&nbsp;
                <span class="chk-error">✖</span> Con error &nbsp;&nbsp;
                <span class="chk-alerta">⚠</span> Con alerta &nbsp;&nbsp;
                <span class="chk-na">—</span> No aplica o sin auditar
            </div>
        </div>

        {{-- Hallazgos de la auditoría --}}
        <div class="section-largo">
            <div class="section-title">{{ ++$n }}. HALLAZGOS DE LA AUDITORÍA</div>
            @if ($registro->auditado_en === null)
                <div class="content-box muted">Todavía no se ha auditado.</div>
            @else
                <div class="hallazgos-box {{ count($hallazgos) > 3 ? 'hallazgos-compacto' : '' }}">
                    <table class="hallazgos-contadores">
                        <tr>
                            <td>
                                <div class="contador-numero" style="color:#ef4444;">{{ $totalErrores }}</div>
                                <div class="contador-etiqueta">ERRORES</div>
                            </td>
                            <td>
                                <div class="contador-numero" style="color:#f97316;">{{ $totalAlertas }}</div>
                                <div class="contador-etiqueta">ALERTAS</div>
                            </td>
                        </tr>
                    </table>
                    @forelse ($hallazgos as $h)
                        @php $esError = $h['severidad'] === 'error'; @endphp
                        <table class="hallazgo-item {{ $esError ? 'hallazgo-item-error' : 'hallazgo-item-alerta' }}">
                            <tr>
                                <td class="hallazgo-badge">
                                    <span class="badge {{ $esError ? 'badge-red' : 'badge-orange' }}">{{ $esError ? 'Error' : 'Alerta' }}</span>
                                </td>
                                <td class="hallazgo-texto">
                                    @if ($h['origen'])
                                        <div class="hallazgo-origen">{{ $h['origen'] }}{{ count($hallazgos) > 3 ? ' ·' : '' }}</div>
                                    @endif
                                    {{ $h['mensaje'] }}
                                </td>
                            </tr>
                        </table>
                    @empty
                        <div class="hallazgo-sin">La auditoría no encontró errores ni alertas.</div>
                    @endforelse
                </div>
            @endif
        </div>

        {{-- Revisión de fotos --}}
        @if ($revisionFotos)
            <div class="section">
                <div class="section-title">{{ ++$n }}. REVISIÓN DE FOTOS</div>
                <p style="margin:4px 0;">
                    @if ($revisionFotos['con_observaciones'] ?? false)
                        <span class="badge badge-orange badge-grande">Con observaciones</span>
                    @else
                        <span class="badge badge-green badge-grande">Sin observaciones</span>
                    @endif
                </p>
                @if (!empty($revisionFotos['resumen']))
                    <div class="content-box">{{ $revisionFotos['resumen'] }}</div>
                @endif
            </div>
        @endif

        {{-- Evidencias fotográficas --}}
        <div class="section-largo">
            <div class="section-title">{{ ++$n }}. EVIDENCIAS FOTOGRÁFICAS</div>
            @php
                $hayFotos = collect($grupos)->contains(fn ($g) => count($g['fotos'] ?? []) > 0);
                $contadorFoto = 0;
            @endphp
            @if ($hayFotos)
                @php
                    $todasLasFotos = collect($grupos)->flatMap(fn ($g) => collect($g['fotos'] ?? [])->map(fn ($f) => $f + ['tipo' => $g['titulo']]))->values()->all();
                @endphp
                @foreach (array_chunk($todasLasFotos, 3) as $fila)
                    <table class="evidencias-tabla">
                        <tr>
                            @foreach ($fila as $foto)
                                @php $contadorFoto++; @endphp
                                <td class="evidencia-marco"><img src="{{ $foto['src'] }}" class="evidencia-img" alt="Evidencia"></td>
                            @endforeach
                            @for ($i = count($fila); $i < 3; $i++)
                                <td class="evidencia-marco"></td>
                            @endfor
                        </tr>
                        <tr>
                            @foreach ($fila as $foto)
                                <td class="evidencia-pie">
                                    <div class="evidencia-tipo">{{ $foto['tipo'] }}</div>
                                    <div class="evidencia-num">{{ $foto['etiqueta'] }}</div>
                                    @if (!empty($foto['aviso']))
                                        <div class="evidencia-aviso">{{ $foto['aviso'] }}</div>
                                    @endif
                                </td>
                            @endforeach
                            @for ($i = count($fila); $i < 3; $i++)
                                <td class="evidencia-pie"></td>
                            @endfor
                        </tr>
                    </table>
                @endforeach
            @else
                <div class="content-box muted">Sin fotos registradas.</div>
            @endif
        </div>

        {{-- Resultado de la visita del auditor --}}
        @if ($visita)
            <div class="section">
                <div class="section-title">{{ ++$n }}. RESULTADO DE LA VISITA DEL AUDITOR</div>
                @if (!empty($visita['resultado']))
                    <div class="content-box">{{ $visita['resultado'] }}</div>
                @endif
                @if (!empty($visita['filas']))
                    <table class="tabla-tecnica" style="margin-top:6px;">
                        <tr>
                            <th>Variable</th>
                            <th>Reportado</th>
                            <th>Encontrado</th>
                            <th style="width:80px;">Coincide</th>
                        </tr>
                        @foreach ($visita['filas'] as $f)
                            <tr>
                                <td>{{ $f['variable'] }}</td>
                                <td>{{ $f['reportado'] ?? '—' }}</td>
                                <td>{{ $f['encontrado'] ?? '—' }}@if ($f['parcial'] ?? false)<br><span style="font-size:7pt;color:#6b7280;">{{ $f['detalle'] }}</span>@endif</td>
                                <td class="center">
                                    @if ($f['parcial'] ?? false)
                                        <span class="badge badge-orange">Parcial</span>
                                    @elseif (($f['coincide'] ?? null) === true)
                                        <span class="badge badge-green">OK</span>
                                    @elseif (($f['coincide'] ?? null) === false)
                                        <span class="badge badge-red">No coincide</span>
                                    @else
                                        —
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </table>
                @endif
            </div>
        @endif

        {{-- Conclusión de la auditoría --}}
        <div class="section-largo">
            <div class="section-title">{{ ++$n }}. CONCLUSIÓN DE LA AUDITORÍA</div>
            @if ($ultimaDecision === null)
                <div class="content-box muted">Sin conclusión registrada.</div>
            @else
                <div class="decision-box">
                    <span class="badge badge-grande" style="{{ $badgeDecision($ultimaDecision['color'] ?? null) }}">{{ $ultimaDecision['conclusion'] }}</span>
                    <div class="decision-meta">
                        @if ($ultimaDecision['ronda'] > 1)
                            <strong>Ronda:</strong> {{ $ultimaDecision['ronda'] }} &nbsp;|&nbsp;
                        @endif
                        <strong>Fecha:</strong> {{ $ultimaDecision['fecha'] }}
                        &nbsp;|&nbsp; <strong>Auditor:</strong> {{ $ultimaDecision['auditor'] }}
                    </div>
                    @if (!empty($ultimaDecision['comentario']))
                        <div class="sub-title">Comentario</div>
                        <div style="font-size:8pt; line-height:1.4;">{{ $ultimaDecision['comentario'] }}</div>
                    @endif
                    @if (!empty($ultimaDecision['correcciones']))
                        <div class="sub-title">Correcciones solicitadas</div>
                        @foreach ($ultimaDecision['correcciones'] as $c)
                            <div style="font-size:8pt; padding:1px 0;">&#8226; {{ $c }}</div>
                        @endforeach
                    @endif
                </div>

                @if (count($decisiones) > 1)
                    <div class="sub-title">Historial de conclusiones</div>
                    <table class="tabla-tecnica">
                        <tr>
                            <th style="width:38px;">Ronda</th>
                            <th>Conclusión</th>
                            <th>Fecha</th>
                            <th>Auditor</th>
                            <th>Correcciones</th>
                            <th>Comentario</th>
                        </tr>
                        @foreach ($decisiones as $d)
                            <tr>
                                <td class="center">{{ $d['ronda'] }}</td>
                                <td><span class="badge" style="{{ $badgeDecision($d['color'] ?? null) }}">{{ $d['conclusion'] }}</span></td>
                                <td>{{ $d['fecha'] }}</td>
                                <td>{{ $d['auditor'] }}</td>
                                <td>
                                    @forelse ($d['correcciones'] ?? [] as $c)
                                        <div>&#8226; {{ $c }}</div>
                                    @empty
                                        —
                                    @endforelse
                                </td>
                                <td>{{ $d['comentario'] ?: '—' }}</td>
                            </tr>
                        @endforeach
                    </table>
                @endif
            @endif
        </div>

        {{-- Conclusión final de la visita de campo --}}
        @if ($cierreVisita ?? null)
            <div class="section-largo">
                <div class="section-title">{{ ++$n }}. CONCLUSIÓN FINAL DE LA VISITA DE CAMPO</div>
                <div class="decision-box">
                    @if ($cierreVisita['resultado'])
                        <span class="badge badge-grande" style="background-color:#003E72;">Resultado: {{ $cierreVisita['resultado'] }}</span>
                    @endif
                    @if ($cierreVisita['fecha'])
                        <div class="decision-meta"><strong>Fecha de cierre:</strong> {{ $cierreVisita['fecha'] }}</div>
                    @endif
                    <div class="sub-title">Conclusión</div>
                    <div style="font-size:8pt; line-height:1.4;">{{ $cierreVisita['conclusion'] }}</div>
                </div>
            </div>
        @endif

        {{-- Firma --}}
        @if ($firma)
            <div class="firma-section">
                <div class="section-title">{{ ++$n }}. FIRMA</div>
                <div class="firma-box">
                    <div class="firma-badge">&#10003; FIRMADO DIGITALMENTE</div>

                    <div class="firma-linea"></div>

                    <div class="firma-nombre">{{ $firma['nombre'] }}</div>
                    @if (!empty($firma['cargo']))
                        <div class="firma-meta"><strong>Cargo:</strong> {{ $firma['cargo'] }}</div>
                    @endif
                    @if (!empty($firma['email']))
                        <div class="firma-meta"><strong>Correo electrónico:</strong> {{ $firma['email'] }}</div>
                    @endif
                    <div style="margin-top:8px;">
                        <div class="firma-meta"><strong>Fecha de la conclusión:</strong> {{ $firma['fecha'] }}</div>
                    </div>
                </div>
            </div>
        @endif

    </div>
</body>

</html>
