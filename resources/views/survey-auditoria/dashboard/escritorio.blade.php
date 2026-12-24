{{-- Pestaña «Auditoría en escritorio»: lo que se revisa del registro de Survey123 sin ir al predio. Usa las variables de contenido.blade.php. --}}
    <h3 style="{{ $seccion }}">Revisión en escritorio</h3>
    <p data-test="frase-escritorio" style="margin:6px 0 8px 0;font-size:13px;line-height:1.45;">
        Solo se revisan las suspensiones ejecutadas: se revisaron <strong>{{ $entero($revisadas) }}</strong> de {{ $entero($dec['revisables']) }} ejecutadas
        ({{ $decimal($pct($revisadas, $dec['revisables'])) }} %) y faltan <strong>{{ $entero(max(0, $dec['revisables'] - $revisadas)) }}</strong> por revisar.
        Las {{ $entero($d['no_ejecutadas']) }} no ejecutadas no pasan por esta revisión. Los porcentajes de abajo son sobre las revisadas.
    </p>
    <div data-test="revision-escritorio">
        @include('survey-auditoria.dashboard.tarjetas', ['tarjetas' => $escritorio])
    </div>

    <h3 style="{{ $seccion }}">Resultado de las reglas y revisión de fotos</h3>
    <p style="{{ $ayuda }}">Las reglas revisan automáticamente los datos y las fotos de cada registro. <strong>Error</strong>: el dato no cumple. <strong>Para revisar</strong>: conviene mirarlo.</p>
    @foreach ($detalle as $nombreDelGrupo => $tarjetas)
        <h4 style="{{ $titulo }} margin-top:12px;">{{ $nombreDelGrupo }}</h4>
        @php
            $conDatos = collect($tarjetas)
                ->filter(fn (array $t): bool => ! is_int($t['valor']) || $t['valor'] > 0)
                ->map(fn (array $t): array => is_int($t['valor']) ? ['valor' => $entero($t['valor'])] + $t : $t)
                ->values()->all();
        @endphp
        @if ($conDatos === [])
            <p style="font-size:12px;color:#5B6573;margin:0 0 6px 0;">{{ $vacios[$nombreDelGrupo] ?? 'Sin datos para estos filtros.' }}</p>
        @else
            @include('survey-auditoria.dashboard.tarjetas', ['tarjetas' => $conDatos])
        @endif
    @endforeach

    <div data-test="tabla-reglas" style="{{ $caja }}page-break-inside:avoid;">
        <h4 style="{{ $titulo }}">Hallazgos por regla</h4>
        <p style="margin:0 0 6px 0;font-size:11px;color:#5B6573;">
            <span style="color:#E30613;">&#9632;</span> Errores (el dato no cumple) &nbsp; <span style="color:#FBBE12;">&#9632;</span> Alertas (conviene revisarlo)
        </p>
        @if (count($filasRegla) === 0)
            <p style="font-size:12px;color:#5B6573;">Ningún registro tiene hallazgos con estos filtros.</p>
        @else
            @include('survey-auditoria.dashboard.barras', ['filas' => $filasRegla])
        @endif
    </div>

    <table style="width:100%;border-collapse:separate;border-spacing:0 10px;margin-top:6px;">
        <tr>
            <td class="da-col" style="width:49%;vertical-align:top;{{ $caja }}">
                <h4 style="{{ $titulo }}">Método de suspensión</h4>
                @include('survey-auditoria.dashboard.barras', ['filas' => $filasMetodo])
            </td>
            <td class="da-sep" style="width:2%;padding:0;border:0;"></td>
            <td class="da-col" style="width:49%;vertical-align:top;{{ $caja }}">
                <h4 style="{{ $titulo }}">Motivos de no ejecución</h4>
                @include('survey-auditoria.dashboard.barras', ['filas' => $filasMotivo])
            </td>
        </tr>
    </table>

    <h4 style="{{ $titulo }} margin-top:12px;">Registros por día</h4>
    <div style="{{ $caja }}">
        @include('survey-auditoria.dashboard.serie-dias', ['serie' => $d['por_dia']])
    </div>

    <h3 style="{{ $seccion }}">Contratistas</h3>
    <p style="{{ $ayuda }}">
        Cada registro cuenta para la contratista que tenía el técnico cuando reportó. Efectividad = ejecutadas ÷ registros.
        Aprobadas y no aprobadas son sobre las ejecutadas ya revisadas en escritorio.
    </p>
    @if (count($d['contratistas']) === 0)
        <p style="font-size:12px;color:#5B6573;">Sin registros para estos filtros.</p>
    @else
        <table data-test="tabla-contratistas" style="width:100%;border-collapse:collapse;margin-top:6px;">
            <thead>
                <tr>
                    @foreach (['Contratista', 'Técnicos', 'Registros', 'Efectividad', 'No ejecutadas', '% con errores', 'Revisadas', '% aprobadas', 'Con correcciones', '% no aprobadas'] as $i => $nombre)
                        <th style="{{ $encabezado }}text-align:{{ $i === 0 ? 'left' : 'center' }};">{{ $nombre }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($d['contratistas'] as $fila)
                    <tr>
                        <td style="{{ $celda }}font-weight:bold;">{{ $fila['contratista'] }}</td>
                        <td style="{{ $celda }}text-align:center;">{{ $entero($fila['tecnicos']) }}</td>
                        <td style="{{ $celda }}text-align:center;">{{ $entero($fila['registros']) }}</td>
                        <td data-test="efectividad-contratista" style="{{ $celda }}text-align:center;font-weight:bold;color:{{ $semaforo($fila['pct_efectividad']) }};">{{ $decimal($fila['pct_efectividad']) }} % ({{ $entero($fila['ejecutadas']) }})</td>
                        <td style="{{ $celda }}text-align:center;">{{ $entero($fila['no_ejecutadas']) }}</td>
                        <td style="{{ $celda }}text-align:center;">{{ $decimal($fila['pct_errores']) }} % ({{ $entero($fila['con_errores']) }})</td>
                        <td style="{{ $celda }}text-align:center;">{{ $entero($fila['revisadas']) }}</td>
                        <td style="{{ $celda }}text-align:center;">{{ $decimal($fila['pct_aprobadas']) }} % ({{ $entero($fila['aprobadas']) }})</td>
                        <td style="{{ $celda }}text-align:center;">{{ $entero($fila['con_correcciones']) }}</td>
                        <td style="{{ $celda }}text-align:center;">{{ $decimal($fila['pct_no_aprobadas']) }} % ({{ $entero($fila['no_aprobadas']) }})</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <h3 style="{{ $seccion }}">Técnicos en escritorio</h3>
    <p style="{{ $ayuda }}">
        Efectividad = suspensiones ejecutadas ÷ registros.
        <span style="color:{{ $colores['verde'] }};">&#9632;</span> 80 % o más &nbsp;
        <span style="color:{{ $colores['ambar'] }};">&#9632;</span> 50 % a 79,9 % &nbsp;
        <span style="color:{{ $colores['rojo'] }};">&#9632;</span> menos de 50 %
    </p>
    @unless ($enPdf)
        <p data-test="leyenda-riesgo" style="{{ $ayuda }}">
            Riesgo = visitas de campo positivas (con hallazgo) ÷ positivas y negativas, sin contar contratos ya reconectados.
            <strong>Alto</strong>: más del 50 %. <strong>Medio</strong>: 10 % a 50 %. <strong>Bajo</strong>: menos del 10 %.
            Con menos de {{ \App\Services\survey123\EstadisticasAuditoria::VISITAS_MINIMAS_PARA_RIESGO }} visitas no se califica.
        </p>
    @endunless
    @php
        $columnas = ['tecnico' => 'Técnico', 'contratista' => 'Contratista', 'registros' => 'Registros', 'pct_efectividad' => 'Efectividad', 'no_ejecutadas' => 'No ejecutadas', 'pct_errores' => '% con errores', 'pct_alertas' => '% para revisar'];

        if (! $enPdf) {
            $columnas += ['visitas' => 'Visitas con resultado', 'pct_positivas' => 'Positivas', 'riesgo_orden' => 'Riesgo'];
        }

        $colorDeRiesgo = [
            \App\Services\survey123\EstadisticasAuditoria::RIESGO_ALTO => $colores['rojo'],
            \App\Services\survey123\EstadisticasAuditoria::RIESGO_MEDIO => $colores['ambar'],
            \App\Services\survey123\EstadisticasAuditoria::RIESGO_BAJO => $colores['verde'],
        ];
    @endphp
    @if (count($tecnicos) === 0)
        <p style="font-size:12px;color:#5B6573;">Sin técnicos para estos filtros.</p>
    @else
        <table data-test="tabla-tecnicos" style="width:100%;border-collapse:collapse;margin-top:6px;">
            <thead>
                <tr>
                    @foreach ($columnas as $clave => $nombre)
                        <th @if ($ordenable) wire:click="ordenarTecnicos('{{ $clave }}')" @endif style="{{ $encabezado }}text-align:{{ in_array($clave, ['tecnico', 'contratista'], true) ? 'left' : 'center' }};{{ $ordenable ? 'cursor:pointer;' : '' }}">
                            {{ $nombre }}@if ($ordenable && ($orden ?? null) === $clave) {{ ($direccion ?? 'desc') === 'asc' ? '▲' : '▼' }}@endif
                        </th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($tecnicos as $fila)
                    <tr>
                        <td style="{{ $celda }}">{{ $fila['tecnico'] }}</td>
                        <td style="{{ $celda }}">{{ $fila['contratista'] }}</td>
                        <td style="{{ $celda }}text-align:center;">{{ $entero($fila['registros']) }}</td>
                        <td data-test="efectividad" style="{{ $celda }}text-align:center;font-weight:bold;color:{{ $semaforo($fila['pct_efectividad']) }};">{{ $decimal($fila['pct_efectividad']) }} % ({{ $entero($fila['ejecutadas']) }})</td>
                        <td style="{{ $celda }}text-align:center;">{{ $entero($fila['no_ejecutadas']) }}</td>
                        <td style="{{ $celda }}text-align:center;">{{ $decimal($fila['pct_errores']) }} % ({{ $entero($fila['con_errores']) }})</td>
                        <td style="{{ $celda }}text-align:center;">{{ $decimal($fila['pct_alertas']) }} % ({{ $entero($fila['con_alertas']) }})</td>
                        @unless ($enPdf)
                            <td style="{{ $celda }}text-align:center;">{{ $entero($fila['visitas']) }}</td>
                            <td data-test="positivas" style="{{ $celda }}text-align:center;">{{ $fila['visitas'] > 0 ? $decimal($fila['pct_positivas']).' % ('.$entero($fila['positivas']).')' : '—' }}</td>
                            <td data-test="riesgo" style="{{ $celda }}text-align:center;font-weight:bold;color:{{ $colorDeRiesgo[$fila['riesgo']] ?? $colores['gris'] }};">{{ $fila['riesgo'] }}</td>
                        @endunless
                    </tr>
                @endforeach
            </tbody>
        </table>
        @if ($paginado($tecnicos))
            <div style="margin-top:8px;">{{ $tecnicos->links(data: ['scrollTo' => false]) }}</div>
        @endif
    @endif

    @unless ($enPdf)
        @include('survey-auditoria.dashboard.municipios')
    @endunless
