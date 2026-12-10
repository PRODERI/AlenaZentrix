{{-- Dashboard en pirámide invertida: primero el resumen, luego el recorrido del proceso, la revisión en escritorio, los resultados de campo,
     el ranking de técnicos y al final el detalle técnico. Se usa tal cual en la pantalla y en el PDF (solo tablas y estilos en línea).
     $datos: arreglo de EstadisticasAuditoria; $tecnicos: filas (paginadas en pantalla); $ordenable: true solo en la pantalla. --}}
@php
    $ordenable = $ordenable ?? false;
    $enPdf = ! empty($pdf);
    $paginado = fn ($filas): bool => $filas instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator && $filas->hasPages();
    $entero = fn (int $n): string => number_format($n, 0, ',', '.');
    $decimal = fn (float $n): string => number_format($n, 1, ',', '.');
    $pct = fn (int $parte, int $total): float => $total > 0 ? round($parte * 100 / $total, 1) : 0.0;
    $d = $datos;
    $c = $d['campo'];
    $colores = ['dark' => '#17222E', 'verde' => '#3F7D20', 'rojo' => '#C0101B', 'ambar' => '#B7791F', 'gris' => '#5B6573'];

    /** Semáforo de la efectividad: verde desde 80 %, ámbar desde 50 %, rojo por debajo. */
    $semaforo = fn (float $valor): string => $valor >= 80 ? $colores['verde'] : ($valor >= 50 ? $colores['ambar'] : $colores['rojo']);

    $efectividad = $pct($d['ejecutadas'], $d['total']);
    $noConformes = $c['comparacion']['no_conforme'];

    $resumen = [
        ['etiqueta' => 'Suspensiones reportadas', 'valor' => $entero($d['total']), 'color' => $colores['dark'], 'detalle' => 'Registros de Survey123 en el periodo'],
        ['etiqueta' => 'Efectividad', 'valor' => $decimal($efectividad).' %', 'color' => $semaforo($efectividad), 'detalle' => $entero($d['ejecutadas']).' de '.$entero($d['total']).' se ejecutaron'],
        ['etiqueta' => 'Con errores', 'valor' => $decimal($d['pct_errores']).' %', 'color' => $d['con_errores'] > 0 ? $colores['rojo'] : $colores['verde'], 'detalle' => $entero($d['con_errores']).' registros con datos que no cumplen las reglas'],
        ['etiqueta' => 'Verificadas en campo', 'valor' => $entero($c['visitadas']), 'color' => $colores['dark'], 'detalle' => $entero($noConformes).' no coinciden con lo reportado'],
    ];

    $embudo = [
        ['etiqueta' => 'Suspensiones reportadas', 'valor' => $d['total'], 'color' => '#17222E'],
        ['etiqueta' => 'Ejecutadas por el técnico', 'valor' => $d['ejecutadas'], 'color' => '#2B8A6E'],
        ['etiqueta' => 'Enviadas a auditoría de campo', 'valor' => $c['ordenes'], 'color' => '#95C11F'],
        ['etiqueta' => 'Visitadas por el auditor', 'valor' => $c['visitadas'], 'color' => '#FBBE12'],
        ['etiqueta' => 'Conformes (coinciden con lo reportado)', 'valor' => $c['comparacion']['conforme'], 'color' => '#3F7D20'],
    ];

    $preliminares = ['positivo' => ['Positivo', '#3F7D20'], 'negativo' => ['Negativo', '#E30613'], 'pendiente' => ['Sin resultado aún', '#9AA3AF']];
    $comparaciones = ['conforme' => ['Conforme', '#3F7D20'], 'no_conforme' => ['No conforme', '#E30613'], 'no_verificable' => ['No verificable', '#B7791F'], 'sin_resultado' => ['Sin comparar', '#9AA3AF']];
    $estadosDeCampo = [
        'pendiente' => ['Por asignar', '#9AA3AF'],
        'asignada' => ['Asignadas', '#5B6573'],
        'en_progreso' => ['En progreso', '#FBBE12'],
        'en_revision' => ['En revisión', '#2B8A6E'],
        'completada' => ['Completadas', '#3F7D20'],
        'rechazada' => ['Rechazadas', '#E30613'],
        'cancelada' => ['Canceladas', '#D9DCE1'],
    ];
    $filasPreliminar = collect($preliminares)->map(fn ($p, $k) => ['etiqueta' => $p[0], 'valor' => $c['preliminar'][$k], 'color' => $p[1]])->values()->all();
    $filasComparacion = collect($comparaciones)->map(fn ($p, $k) => ['etiqueta' => $p[0], 'valor' => $c['comparacion'][$k], 'color' => $p[1]])->values()->all();

    $detalle = [
        'Resultado de las reglas de auditoría' => [
            ['etiqueta' => 'Para revisar (alertas)', 'valor' => $decimal($d['pct_alertas']).' %', 'color' => $colores['ambar'], 'detalle' => $entero($d['con_alertas']).' registros con algo que conviene mirar'],
            ['etiqueta' => 'Limpios', 'valor' => $decimal($d['pct_limpios']).' %', 'color' => $colores['verde'], 'detalle' => $entero($d['limpios']).' registros sin hallazgos'],
            ['etiqueta' => 'Sin auditar', 'valor' => $d['sin_auditar'], 'color' => $colores['gris'], 'detalle' => 'Aún no pasan por las reglas'],
        ],
        'Revisión de fotos' => [
            ['etiqueta' => 'Con observaciones', 'valor' => $d['ia']['con_observaciones'], 'color' => $colores['ambar']],
            ['etiqueta' => 'Sin observaciones', 'valor' => $d['ia']['sin_observaciones'], 'color' => $colores['verde']],
            ['etiqueta' => 'De acuerdo con la revisión', 'valor' => $d['ia']['de_acuerdo'], 'color' => $colores['verde']],
            ['etiqueta' => 'En desacuerdo con la revisión', 'valor' => $d['ia']['en_desacuerdo'], 'color' => $colores['rojo']],
        ],
    ];
    $vacios = [
        'Revisión de fotos' => 'Todavía no hay fotos con resultado de revisión ('.$entero($d['ia']['sin_revisar']).' registros sin revisar).',
    ];

    $dec = $d['decisiones'];
    $revisadas = $dec['aprobada'] + $dec['aprobada_con_correcciones'] + $dec['aprobada_tras_correccion'] + $dec['no_aprobada'];
    $deRevisadas = fn (int $n): string => $decimal($pct($n, $revisadas)).' %';
    $escritorio = [
        ['etiqueta' => 'Se aprueba', 'valor' => $deRevisadas($dec['aprobada']), 'color' => $colores['verde'], 'detalle' => $entero($dec['aprobada']).' registros'],
        ['etiqueta' => 'Aprobada solicitando correcciones', 'valor' => $deRevisadas($dec['aprobada_con_correcciones']), 'color' => $colores['ambar'],
            'detalle' => $entero($dec['aprobada_con_correcciones']).' registros · '.$entero($d['correcciones_pendientes']).' esperando la corrección, '.$entero($d['correcciones_recibidas']).' recibidas'],
        ['etiqueta' => 'Aprobada tras la corrección', 'valor' => $deRevisadas($dec['aprobada_tras_correccion']), 'color' => $colores['verde'], 'detalle' => $entero($dec['aprobada_tras_correccion']).' registros'],
        ['etiqueta' => 'No se aprueba', 'valor' => $deRevisadas($dec['no_aprobada']), 'color' => $colores['rojo'], 'detalle' => $entero($dec['no_aprobada']).' registros'],
    ];

    $filasMetodo = collect($d['por_metodo'])->map(fn ($n, $k) => ['etiqueta' => \App\Models\SurveyRegistro::METODOS[$k] ?? $k, 'valor' => $n, 'color' => '#17222E'])->values()->all();
    $filasMotivo = collect($d['motivos'])->map(fn ($n, $k) => ['etiqueta' => \App\Models\SurveyRegistro::MOTIVOS[$k] ?? $k, 'valor' => $n, 'color' => '#E30613'])->values()->all();
    $filasRegla = collect($d['reglas'])->map(fn ($r) => ['etiqueta' => $r['nombre'], 'valor' => $r['total'], 'color' => '#E30613', 'segmentos' => [[$r['errores'], '#E30613'], [$r['alertas'], '#FBBE12']]])->all();

    $titulo = 'margin:0 0 6px 0;font-size:14px;font-weight:bold;color:#17222E;';
    $seccion = $titulo.'margin-top:16px;border-bottom:2px solid #95C11F;padding-bottom:3px;';
    $ayuda = 'margin:2px 0 8px 0;font-size:11px;color:#5B6573;';
    $caja = 'border:1px solid #D9DCE1;border-radius:6px;padding:10px 12px;background:#FFFFFF;';
    $celda = 'border:1px solid #D9DCE1;padding:5px 8px;font-size:12px;';
    $encabezado = $celda.'background:#17222E;color:#FFFFFF;text-align:center;';
@endphp

<div style="color:#17222E;">

    {{-- 1. Resumen: la respuesta en una frase y cuatro cifras --}}
    <h3 style="{{ $seccion }} margin-top:4px;">Resumen</h3>
    <p data-test="frase-resumen" style="margin:6px 0 8px 0;font-size:13px;line-height:1.45;">
        De <strong>{{ $entero($d['total']) }}</strong> suspensiones reportadas, <strong>{{ $entero($d['ejecutadas']) }}</strong> se ejecutaron ({{ $decimal($efectividad) }} %).
        @if ($c['ordenes'] > 0)
            Se enviaron <strong>{{ $entero($c['ordenes']) }}</strong> a auditoría de campo, se visitaron <strong>{{ $entero($c['visitadas']) }}</strong>
            y <strong style="color:{{ $noConformes > 0 ? $colores['rojo'] : $colores['verde'] }};">{{ $entero($noConformes) }}</strong> no coinciden con lo que reportó el técnico.
        @else
            Todavía no se ha enviado ninguna a auditoría de campo.
        @endif
    </p>
    @include('survey-auditoria.dashboard.tarjetas', ['tarjetas' => $resumen])

    {{-- 2. Recorrido del proceso --}}
    <h3 style="{{ $seccion }}">Recorrido del proceso</h3>
    <p style="{{ $ayuda }}">Cuántas suspensiones llegan a cada paso, desde el reporte del técnico hasta la verificación en campo.</p>
    <div data-test="embudo" style="{{ $caja }}">
        @include('survey-auditoria.dashboard.barras', ['filas' => $embudo])
    </div>

    {{-- 3. Revisión en escritorio --}}
    <h3 style="{{ $seccion }}">Revisión en escritorio</h3>
    <p data-test="frase-escritorio" style="margin:6px 0 8px 0;font-size:13px;line-height:1.45;">
        Se revisaron <strong>{{ $entero($revisadas) }}</strong> de {{ $entero($d['total']) }} registros ({{ $decimal($pct($revisadas, $d['total'])) }} %);
        faltan <strong>{{ $entero($d['total'] - $revisadas) }}</strong> por revisar. Los porcentajes de abajo son sobre los revisados.
    </p>
    <div data-test="revision-escritorio">
        @include('survey-auditoria.dashboard.tarjetas', ['tarjetas' => $escritorio])
    </div>

    {{-- 4. Resultados de campo --}}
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

    {{-- 5. Técnicos --}}
    <h3 style="{{ $seccion }}">Técnicos</h3>
    <p style="{{ $ayuda }}">
        Efectividad = suspensiones ejecutadas ÷ registros.
        <span style="color:{{ $colores['verde'] }};">&#9632;</span> 80 % o más &nbsp;
        <span style="color:{{ $colores['ambar'] }};">&#9632;</span> 50 % a 79,9 % &nbsp;
        <span style="color:{{ $colores['rojo'] }};">&#9632;</span> menos de 50 %
    </p>
    @php
        $columnas = ['tecnico' => 'Técnico', 'registros' => 'Registros', 'pct_efectividad' => 'Efectividad', 'no_ejecutadas' => 'No ejecutadas', 'pct_errores' => '% con errores', 'pct_alertas' => '% para revisar', 'visitas_campo' => 'Visitas de campo', 'no_conformes' => 'No conformes'];
    @endphp
    @if (count($tecnicos) === 0)
        <p style="font-size:12px;color:#5B6573;">Sin técnicos para estos filtros.</p>
    @else
        <table data-test="tabla-tecnicos" style="width:100%;border-collapse:collapse;margin-top:6px;">
            <thead>
                <tr>
                    @foreach ($columnas as $clave => $nombre)
                        <th @if ($ordenable) wire:click="ordenarTecnicos('{{ $clave }}')" @endif style="{{ $encabezado }}text-align:{{ $clave === 'tecnico' ? 'left' : 'center' }};{{ $ordenable ? 'cursor:pointer;' : '' }}">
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
                        <td data-test="efectividad" style="{{ $celda }}text-align:center;font-weight:bold;color:{{ $semaforo($fila['pct_efectividad']) }};">{{ $decimal($fila['pct_efectividad']) }} % ({{ $entero($fila['ejecutadas']) }})</td>
                        <td style="{{ $celda }}text-align:center;">{{ $entero($fila['no_ejecutadas']) }}</td>
                        <td style="{{ $celda }}text-align:center;">{{ $decimal($fila['pct_errores']) }} % ({{ $entero($fila['con_errores']) }})</td>
                        <td style="{{ $celda }}text-align:center;">{{ $decimal($fila['pct_alertas']) }} % ({{ $entero($fila['con_alertas']) }})</td>
                        <td style="{{ $celda }}text-align:center;">{{ $entero($fila['visitas_campo']) }}</td>
                        <td style="{{ $celda }}text-align:center;{{ $fila['no_conformes'] > 0 ? 'font-weight:bold;color:'.$colores['rojo'].';' : '' }}">{{ $entero($fila['no_conformes']) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        @if ($paginado($tecnicos))
            <div style="margin-top:8px;">{{ $tecnicos->links(data: ['scrollTo' => false]) }}</div>
        @endif
    @endif

    {{-- 6. Detalle técnico: plegado en la pantalla, completo en el PDF --}}
    @if ($enPdf)
        <h3 style="{{ $seccion }}">Detalle de la auditoría</h3>
    @else
        <details data-test="detalle" style="margin-top:16px;">
            <summary style="{{ $titulo }}cursor:pointer;border-bottom:2px solid #95C11F;padding-bottom:3px;">Detalle de la auditoría (reglas, fotos y gráficas)</summary>
    @endif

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

    <h4 style="{{ $titulo }} margin-top:12px;">Registros por día</h4>
    <div style="{{ $caja }}">
        @include('survey-auditoria.dashboard.serie-dias', ['serie' => $d['por_dia']])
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

    @unless ($enPdf)
        </details>
    @endunless
</div>

@unless ($enPdf)
    <style>
        @media (max-width: 900px) { .da-col { display: block !important; width: 100% !important; margin-bottom: 10px; } .da-sep { display: none !important; } }
    </style>
@endunless
