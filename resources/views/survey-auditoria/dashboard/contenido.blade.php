{{-- Indicadores, gráficos y tablas del dashboard. Se usa tal cual en la pantalla y en el PDF.
     $datos: arreglo de EstadisticasAuditoria; $tecnicos: filas ya ordenadas; $ordenable: true solo en la pantalla (encabezados que ordenan). --}}
@php
    $ordenable = $ordenable ?? false;
    $entero = fn (int $n): string => number_format($n, 0, ',', '.');
    $decimal = fn (float $n): string => number_format($n, 1, ',', '.');
    $d = $datos;
    $colores = ['dark' => '#17222E', 'verde' => '#3F7D20', 'rojo' => '#C0101B', 'ambar' => '#B7791F', 'gris' => '#5B6573'];
    $tarjeta = function (string $etiqueta, string $valor, string $color, ?string $detalle = null) {
        return compact('etiqueta', 'valor', 'color', 'detalle');
    };
    $grupos = [
        'Resultado de las reglas de auditoría' => [
            $tarjeta('Registros', $entero($d['total']), $colores['dark']),
            $tarjeta('Con errores', $decimal($d['pct_errores']).' %', $colores['rojo'], $entero($d['con_errores']).' registros'),
            $tarjeta('Con alertas', $decimal($d['pct_alertas']).' %', $colores['ambar'], $entero($d['con_alertas']).' registros'),
            $tarjeta('Limpios', $decimal($d['pct_limpios']).' %', $colores['verde'], $entero($d['limpios']).' registros'),
        ],
        'Asignación y ejecución' => [
            $tarjeta('Pendientes por asignar', $entero($d['pendientes']), $colores['ambar']),
            $tarjeta('Asignados a campo', $entero($d['asignados']), $colores['verde']),
            $tarjeta('Suspensiones ejecutadas', $entero($d['ejecutadas']), $colores['verde']),
            $tarjeta('No ejecutadas', $entero($d['no_ejecutadas']), $colores['rojo']),
        ],
        'Decisiones de auditoría' => [
            $tarjeta('Se aprueba', $entero($d['decisiones']['aprobada']), $colores['verde']),
            $tarjeta('Aprobada solicitando correcciones', $entero($d['decisiones']['aprobada_con_correcciones']), $colores['ambar']),
            $tarjeta('Aprobada tras la corrección', $entero($d['decisiones']['aprobada_tras_correccion']), $colores['verde']),
            $tarjeta('No se aprueba', $entero($d['decisiones']['no_aprobada']), $colores['rojo']),
            $tarjeta('Sin decisión', $entero($d['decisiones']['sin_decision']), $colores['gris']),
            $tarjeta('Correcciones pendientes', $entero($d['correcciones_pendientes']), $colores['ambar']),
            $tarjeta('Correcciones recibidas', $entero($d['correcciones_recibidas']), $colores['dark']),
        ],
        'Revisión de fotos' => [
            $tarjeta('Con observaciones', $entero($d['ia']['con_observaciones']), $colores['ambar']),
            $tarjeta('Sin observaciones', $entero($d['ia']['sin_observaciones']), $colores['verde']),
            $tarjeta('Fotos sin revisar', $entero($d['ia']['sin_revisar']), $colores['gris']),
            $tarjeta('De acuerdo con la revisión', $entero($d['ia']['de_acuerdo']), $colores['verde']),
            $tarjeta('En desacuerdo con la revisión', $entero($d['ia']['en_desacuerdo']), $colores['rojo']),
        ],
    ];

    $decisiones = [
        'aprobada' => ['Se aprueba', '#95C11F'],
        'aprobada_con_correcciones' => ['Se aprueba solicitando correcciones', '#FBBE12'],
        'aprobada_tras_correccion' => ['Se aprueba tras la corrección', '#2B8A6E'],
        'no_aprobada' => ['No se aprueba', '#E30613'],
        'sin_decision' => ['Sin decisión', '#9AA3AF'],
    ];
    $filasDecision = collect($decisiones)->map(fn ($c, $k) => ['etiqueta' => $c[0], 'valor' => $d['decisiones'][$k], 'color' => $c[1]])->values()->all();
    $filasEstado = collect($d['por_estado'])->map(fn ($n, $k) => ['etiqueta' => \App\Enums\EstadoSurveyRegistro::from($k)->label(), 'valor' => $n, 'color' => $k === 'pendiente' ? '#FBBE12' : '#95C11F'])->values()->all();
    $filasMetodo = collect($d['por_metodo'])->map(fn ($n, $k) => ['etiqueta' => \App\Models\SurveyRegistro::METODOS[$k] ?? $k, 'valor' => $n, 'color' => '#17222E'])->values()->all();
    $filasMotivo = collect($d['motivos'])->map(fn ($n, $k) => ['etiqueta' => \App\Models\SurveyRegistro::MOTIVOS[$k] ?? $k, 'valor' => $n, 'color' => '#E30613'])->values()->all();
    $filasRegla = collect($d['reglas'])->take(10)->map(fn ($r) => ['etiqueta' => $r['nombre'], 'valor' => $r['total'], 'color' => '#E30613', 'segmentos' => [[$r['errores'], '#E30613'], [$r['alertas'], '#FBBE12']]])->all();
    $titulo = 'margin:0 0 6px 0;font-size:14px;font-weight:bold;color:#17222E;';
    $caja = 'border:1px solid #D9DCE1;border-radius:6px;padding:10px 12px;background:#FFFFFF;';
@endphp

@if (empty($pdf))
    <style>
        .da-tarjeta { display: inline-block; width: 23.5%; margin: 0 0.5% 8px 0; vertical-align: top; box-sizing: border-box; }
        @media (max-width: 900px) { .da-tarjeta { width: 48%; } .da-col { display: block !important; width: 100% !important; margin-bottom: 10px; } .da-sep { display: none !important; } }
    </style>
@else
    <style>
        .da-tarjeta { display: inline-block; width: 23%; margin: 0 0.5% 8px 0; vertical-align: top; }
    </style>
@endif

<div style="color:#17222E;">
    @foreach ($grupos as $nombreDelGrupo => $tarjetas)
        <h3 style="{{ $titulo }} margin-top:12px;border-bottom:2px solid #95C11F;padding-bottom:3px;">{{ $nombreDelGrupo }}</h3>
        <div style="margin-top:8px;">
            @foreach ($tarjetas as $t)
                <div class="da-tarjeta" data-test="indicador">
                    <div style="{{ $caja }}background:#F4F5F7;">
                        <div style="font-size:11px;color:#5B6573;">{{ $t['etiqueta'] }}</div>
                        <div style="font-size:22px;font-weight:bold;color:{{ $t['color'] }};">{{ $t['valor'] }}</div>
                        @if ($t['detalle'])
                            <div style="font-size:10px;color:#5B6573;">{{ $t['detalle'] }}</div>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
    @endforeach

    <h3 style="{{ $titulo }} margin-top:14px;border-bottom:2px solid #95C11F;padding-bottom:3px;">Registros por día</h3>
    <div style="{{ $caja }}">
        @include('survey-auditoria.dashboard.serie-dias', ['serie' => $d['por_dia']])
    </div>

    {{-- Cada tarjeta es la propia celda: las dos de una fila quedan con la misma altura (también en el PDF). --}}
    <table style="width:100%;border-collapse:separate;border-spacing:0 10px;margin-top:6px;">
        <tr>
            <td class="da-col" style="width:49%;vertical-align:top;{{ $caja }}">
                <h4 style="{{ $titulo }}">Decisión de auditoría</h4>
                @include('survey-auditoria.dashboard.barras', ['filas' => $filasDecision])
            </td>
            <td class="da-sep" style="width:2%;padding:0;border:0;"></td>
            <td class="da-col" style="width:49%;vertical-align:top;{{ $caja }}">
                <h4 style="{{ $titulo }}">Estado del registro</h4>
                @include('survey-auditoria.dashboard.barras', ['filas' => $filasEstado])
            </td>
        </tr>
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

    <div style="{{ $caja }}">
        <h4 style="{{ $titulo }}">Hallazgos más frecuentes por regla</h4>
        <p style="margin:0 0 6px 0;font-size:11px;color:#5B6573;">
            <span style="color:#E30613;">&#9632;</span> Errores &nbsp; <span style="color:#FBBE12;">&#9632;</span> Alertas
        </p>
        @include('survey-auditoria.dashboard.barras', ['filas' => $filasRegla])
    </div>

    <h3 style="{{ $titulo }} margin-top:16px;border-bottom:2px solid #95C11F;padding-bottom:3px;">Técnicos</h3>
    @php
        $columnas = ['tecnico' => 'Técnico', 'registros' => 'Registros', 'pct_errores' => '% con errores', 'pct_alertas' => '% con alertas', 'no_ejecutadas' => 'No ejecutadas', 'pct_efectividad' => 'Efectividad'];
        $celda = 'border:1px solid #D9DCE1;padding:5px 8px;font-size:12px;';
    @endphp
    @if (count($tecnicos) === 0)
        <p style="font-size:12px;color:#5B6573;">Sin técnicos para estos filtros.</p>
    @else
        <table data-test="tabla-tecnicos" style="width:100%;border-collapse:collapse;margin-top:6px;">
            <thead>
                <tr>
                    @foreach ($columnas as $clave => $nombre)
                        <th @if ($ordenable) wire:click="ordenarTecnicos('{{ $clave }}')" @endif style="{{ $celda }}background:#17222E;color:#FFFFFF;text-align:{{ $clave === 'tecnico' ? 'left' : 'center' }};{{ $ordenable ? 'cursor:pointer;' : '' }}">
                            {{ $nombre }}@if ($ordenable && ($orden ?? null) === $clave) {{ ($direccion ?? 'desc') === 'asc' ? '▲' : '▼' }}@endif
                        </th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($tecnicos as $fila)
                    <tr>
                        <td style="{{ $celda }}">{{ $fila['tecnico'] }}</td>
                        <td style="{{ $celda }}text-align:center;">{{ $entero($fila['registros']) }}</td>
                        <td style="{{ $celda }}text-align:center;">{{ $decimal($fila['pct_errores']) }} % ({{ $entero($fila['con_errores']) }})</td>
                        <td style="{{ $celda }}text-align:center;">{{ $decimal($fila['pct_alertas']) }} % ({{ $entero($fila['con_alertas']) }})</td>
                        <td style="{{ $celda }}text-align:center;">{{ $entero($fila['no_ejecutadas']) }}</td>
                        <td data-test="efectividad" style="{{ $celda }}text-align:center;">{{ $decimal($fila['pct_efectividad']) }} % ({{ $entero($fila['ejecutadas']) }})</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    {{-- El título y su tabla van juntos: en el PDF el título no debe quedar solo al final de una página. --}}
    <div style="page-break-inside:avoid;">
    <h3 style="{{ $titulo }} margin-top:16px;border-bottom:2px solid #95C11F;padding-bottom:3px;">Hallazgos por regla</h3>
    @if (count($d['reglas']) === 0)
        <p style="font-size:12px;color:#5B6573;">Ningún registro tiene hallazgos con estos filtros.</p>
    @else
        <table data-test="tabla-reglas" style="width:100%;border-collapse:collapse;margin-top:6px;">
            <thead>
                <tr>
                    @foreach (['Regla', 'Errores', 'Alertas', 'Total'] as $i => $nombre)
                        <th style="{{ $celda }}background:#17222E;color:#FFFFFF;text-align:{{ $i === 0 ? 'left' : 'center' }};">{{ $nombre }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($d['reglas'] as $regla)
                    <tr>
                        <td style="{{ $celda }}">{{ $regla['nombre'] }}</td>
                        <td style="{{ $celda }}text-align:center;">{{ $entero($regla['errores']) }}</td>
                        <td style="{{ $celda }}text-align:center;">{{ $entero($regla['alertas']) }}</td>
                        <td style="{{ $celda }}text-align:center;font-weight:bold;">{{ $entero($regla['total']) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
    </div>
</div>
