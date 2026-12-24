{{-- Ejecutadas y no ejecutadas por municipio del contrato. Solo en pantalla. Usa las variables de contenido.blade.php.
     $municipios: filas paginadas; la gráfica muestra las de mayor cantidad de registros. --}}
@php
    $barrasMunicipio = collect($d['municipios'])->take(10)->map(fn (array $m): array => [
        'etiqueta' => $m['municipio'],
        'valor' => $m['registros'],
        'color' => $colores['verde'],
        'segmentos' => [[$m['ejecutadas'], $colores['verde']], [$m['no_ejecutadas'], $colores['rojo']]],
    ])->all();
@endphp
<div data-test="seccion-municipios">
    <h3 style="{{ $seccion }}">Suspensiones por municipio</h3>
    <p style="{{ $ayuda }}">
        El municipio se toma del contrato. Efectividad = ejecutadas ÷ registros.
        <span style="color:{{ $colores['verde'] }};">&#9632;</span> Ejecutadas &nbsp;
        <span style="color:{{ $colores['rojo'] }};">&#9632;</span> No ejecutadas
    </p>
    @if (count($d['municipios']) === 0)
        <p style="font-size:12px;color:#5B6573;">Sin registros para estos filtros.</p>
    @else
        <div style="{{ $caja }}">
            @if (count($d['municipios']) > 10)
                <p style="{{ $ayuda }}">Los 10 municipios con más registros; todos están en la tabla.</p>
            @endif
            @include('survey-auditoria.dashboard.barras', ['filas' => $barrasMunicipio])
        </div>

        <table data-test="tabla-municipios" style="width:100%;border-collapse:collapse;margin-top:8px;">
            <thead>
                <tr>
                    @foreach (['Municipio', 'Registros', 'Ejecutadas', 'No ejecutadas', 'Efectividad'] as $i => $nombre)
                        <th style="{{ $encabezado }}text-align:{{ $i === 0 ? 'left' : 'center' }};">{{ $nombre }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($municipios as $fila)
                    <tr wire:key="municipio-{{ $fila['municipio'] }}">
                        <td style="{{ $celda }}">{{ $fila['municipio'] }}</td>
                        <td style="{{ $celda }}text-align:center;">{{ $entero($fila['registros']) }}</td>
                        <td style="{{ $celda }}text-align:center;">{{ $entero($fila['ejecutadas']) }}</td>
                        <td style="{{ $celda }}text-align:center;">{{ $entero($fila['no_ejecutadas']) }}</td>
                        <td style="{{ $celda }}text-align:center;font-weight:bold;color:{{ $semaforo($fila['pct_efectividad']) }};">{{ $decimal($fila['pct_efectividad']) }} %</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        @if ($paginado($municipios))
            <div style="margin-top:8px;">{{ $municipios->links(data: ['scrollTo' => false]) }}</div>
        @endif
    @endif
</div>
