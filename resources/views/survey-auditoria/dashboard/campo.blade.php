{{-- Pestaña «Auditoría de campo»: lo que se verifica yendo al predio. Usa las variables de contenido.blade.php. --}}
    <h3 style="{{ $seccion }}">Recorrido hasta la verificación en campo</h3>
    <p style="{{ $ayuda }}">Cuántas suspensiones llegan a cada paso, desde el reporte del técnico hasta la verificación en campo.</p>
    <div data-test="embudo" style="{{ $caja }}">
        @include('survey-auditoria.dashboard.barras', ['filas' => $embudo])
    </div>

    <h3 style="{{ $seccion }}">Resultados de campo</h3>
    <p style="{{ $ayuda }}">
        <strong>Resultado preliminar</strong>: lo que concluyó la visita (positivo o negativo).
        <strong>Comparación</strong>: si lo que encontró el auditor coincide con lo que reportó el técnico.
    </p>
    <table style="width:100%;border-collapse:separate;border-spacing:0;">
        <tr>
            <td class="da-col" style="width:49%;vertical-align:top;{{ $caja }}">
                <h4 style="{{ $titulo }}">Resultado preliminar</h4>
                @include('survey-auditoria.dashboard.barras', ['filas' => $filasPreliminar])
            </td>
            <td class="da-sep" style="width:2%;padding:0;border:0;"></td>
            <td class="da-col" style="width:49%;vertical-align:top;{{ $caja }}">
                <h4 style="{{ $titulo }}">Comparación con lo reportado</h4>
                @include('survey-auditoria.dashboard.barras', ['filas' => $filasComparacion])
            </td>
        </tr>
    </table>

    <div data-test="avance-campo" style="{{ $caja }}margin-top:10px;">
        <h4 style="{{ $titulo }}">Avance del trabajo de campo</h4>
        @if ($c['ordenes'] === 0)
            <p style="margin:0;font-size:12px;color:#5B6573;">No hay órdenes de campo para estos filtros.</p>
        @else
            <p style="margin:0 0 6px 0;font-size:12px;">
                <strong>{{ $decimal($pct($c['por_estado']['completada'], $c['ordenes'])) }} %</strong> terminadas
                ({{ $entero($c['por_estado']['completada']) }} de {{ $entero($c['ordenes']) }} órdenes de campo).
            </p>
            <table style="width:100%;border-collapse:collapse;table-layout:fixed;">
                <tr>
                    @foreach ($estadosDeCampo as $clave => [$nombre, $color])
                        @if ($c['por_estado'][$clave] > 0)
                            <td title="{{ $nombre }}: {{ $c['por_estado'][$clave] }}" style="width:{{ $pct($c['por_estado'][$clave], $c['ordenes']) }}%;height:18px;padding:0;background:{{ $color }};"></td>
                        @endif
                    @endforeach
                </tr>
            </table>
            <p style="margin:6px 0 0 0;font-size:11px;color:#5B6573;">
                @foreach ($estadosDeCampo as $clave => [$nombre, $color])
                    @if ($c['por_estado'][$clave] > 0)
                        <span style="white-space:nowrap;margin-right:12px;"><span style="color:{{ $color }};">&#9632;</span> {{ $nombre }}: <strong style="color:#17222E;">{{ $entero($c['por_estado'][$clave]) }}</strong></span>
                    @endif
                @endforeach
            </p>
        @endif
    </div>

    <h3 style="{{ $seccion }}">Técnicos en campo</h3>
    <p style="{{ $ayuda }}">Nuestros técnicos que hacen las visitas de auditoría (órdenes de Auditoría de Campo del proceso Auditoría de Suspensiones). % no conformes = no conformes ÷ visitadas.</p>
    @if (count($tecnicosCampo) === 0)
        <p style="font-size:12px;color:#5B6573;">No hay órdenes de campo asignadas con estos filtros.</p>
    @else
        <table data-test="tabla-tecnicos-campo" style="width:100%;border-collapse:collapse;margin-top:6px;">
            <thead>
                <tr>
                    @foreach (['Técnico', 'Asignadas', 'Visitadas', 'Conformes', 'No conformes', 'No verificables', '% no conformes'] as $i => $nombre)
                        <th style="{{ $encabezado }}text-align:{{ $i === 0 ? 'left' : 'center' }};">{{ $nombre }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($tecnicosCampo as $fila)
                    <tr>
                        <td style="{{ $celda }}">{{ $fila['auditor'] }}</td>
                        <td style="{{ $celda }}text-align:center;">{{ $entero($fila['asignadas']) }}</td>
                        <td style="{{ $celda }}text-align:center;">{{ $entero($fila['visitadas']) }}</td>
                        <td style="{{ $celda }}text-align:center;">{{ $entero($fila['conformes']) }}</td>
                        <td style="{{ $celda }}text-align:center;{{ $fila['no_conformes'] > 0 ? 'font-weight:bold;color:'.$colores['rojo'].';' : '' }}">{{ $entero($fila['no_conformes']) }}</td>
                        <td style="{{ $celda }}text-align:center;">{{ $entero($fila['no_verificables']) }}</td>
                        <td style="{{ $celda }}text-align:center;font-weight:bold;color:{{ $fila['pct_no_conformes'] > 0 ? $colores['rojo'] : $colores['verde'] }};">{{ $decimal($fila['pct_no_conformes']) }} %</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        @if ($paginado($tecnicosCampo))
            <div style="margin-top:8px;">{{ $tecnicosCampo->links(data: ['scrollTo' => false]) }}</div>
        @endif
    @endif
