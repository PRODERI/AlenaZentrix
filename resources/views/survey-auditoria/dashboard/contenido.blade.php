{{-- Dashboard de la auditoría de suspensiones: resumen común y dos partes, auditoría en escritorio y auditoría de campo.
     En la pantalla cada parte es una pestaña ($pestana); en el PDF salen las dos, una después de la otra (solo tablas y estilos en línea).
     $datos: arreglo de EstadisticasAuditoria; $tecnicos: filas (paginadas en pantalla); $ordenable: true solo en la pantalla. --}}
@php
    $ordenable = $ordenable ?? false;
    $pestana = $pestana ?? 'escritorio';
    $tecnicosCampo = $tecnicosCampo ?? $datos['campo']['auditores'];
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

    $porVisitar = max(0, $c['ordenes'] - $c['visitadas']);
    $metaEscritorio = 4434;
    $metaCampo = 1200;
    $faltanEscritorio = max(0, $metaEscritorio - $d['ejecutadas']);
    $faltanCampo = max(0, $metaCampo - $c['visitadas']);
    $resumenReporte = [
        ['etiqueta' => 'Total verificaciones escritorio', 'valor' => $entero($metaEscritorio), 'porcentaje' => $pct($d['ejecutadas'], $metaEscritorio), 'color' => $colores['dark'], 'ayuda' => 'Avance: '.$entero($d['ejecutadas']).' ejecutadas de '.$entero($metaEscritorio).'. Faltan '.$entero($faltanEscritorio)],
        ['etiqueta' => 'Suspensiones reportadas', 'valor' => $entero($d['total']), 'color' => $colores['dark'], 'ayuda' => 'Registros que llegaron de Survey123 en el periodo'],
        ['etiqueta' => 'Ejecutadas', 'valor' => $entero($d['ejecutadas']), 'porcentaje' => $efectividad, 'color' => $semaforo($efectividad), 'ayuda' => 'Suspensiones que el técnico sí ejecutó. El % es la efectividad: ejecutadas ÷ reportadas'],
        ['etiqueta' => 'No ejecutadas', 'valor' => $entero($d['no_ejecutadas']), 'porcentaje' => $pct($d['no_ejecutadas'], $d['total']), 'color' => $d['no_ejecutadas'] > 0 ? $colores['rojo'] : $colores['verde'], 'ayuda' => 'No se pudo suspender (predio cerrado, usuario impide…). % sobre las reportadas'],
        ['etiqueta' => 'Con errores', 'valor' => $entero($d['con_errores']), 'porcentaje' => $d['pct_errores'], 'color' => $d['con_errores'] > 0 ? $colores['rojo'] : $colores['verde'], 'ayuda' => 'Registros con datos que no cumplen las reglas de auditoría. % sobre las reportadas'],
    ];
    $resumenCampo = [
        ['etiqueta' => 'Total verificaciones de campo', 'valor' => $entero($metaCampo), 'porcentaje' => $pct($c['visitadas'], $metaCampo), 'color' => $colores['dark'], 'ayuda' => 'Avance: '.$entero($c['visitadas']).' visitadas por el auditor de '.$entero($metaCampo).'. Faltan '.$entero($faltanCampo)],
        ['etiqueta' => 'Enviadas a auditoría de campo', 'valor' => $entero($c['ordenes']), 'porcentaje' => $pct($c['ordenes'], $d['ejecutadas']), 'color' => $colores['dark'], 'ayuda' => 'Ejecutadas que se mandaron a verificar en el predio. % sobre las ejecutadas'],
        ['etiqueta' => 'Visitadas por el auditor', 'valor' => $entero($c['visitadas']), 'porcentaje' => $pct($c['visitadas'], $c['ordenes']), 'color' => $colores['verde'], 'ayuda' => 'Órdenes en las que el auditor ya hizo la visita. % sobre las enviadas'],
        ['etiqueta' => 'Pendientes por visitar', 'valor' => $entero($porVisitar), 'porcentaje' => $pct($porVisitar, $c['ordenes']), 'color' => $porVisitar > 0 ? $colores['ambar'] : $colores['verde'], 'ayuda' => 'Enviadas a campo que aún no tienen visita. % sobre las enviadas'],
        ['etiqueta' => 'No coinciden con lo reportado', 'valor' => $entero($noConformes), 'porcentaje' => $pct($noConformes, $c['visitadas']), 'color' => $noConformes > 0 ? $colores['rojo'] : $colores['verde'], 'ayuda' => 'Lo encontrado en el predio no coincide con lo que reportó el técnico. % sobre las visitadas'],
    ];

    $embudo = [
        ['etiqueta' => 'Suspensiones reportadas', 'valor' => $d['total'], 'color' => '#17222E'],
        ['etiqueta' => 'Ejecutadas por el técnico', 'valor' => $d['ejecutadas'], 'color' => '#2B8A6E'],
        ['etiqueta' => 'Enviadas a auditoría de campo', 'valor' => $c['ordenes'], 'color' => '#95C11F'],
        ['etiqueta' => 'Visitadas por el auditor', 'valor' => $c['visitadas'], 'color' => '#FBBE12'],
        ['etiqueta' => 'Conformes (coinciden con lo reportado)', 'valor' => $c['comparacion']['conforme'], 'color' => '#3F7D20'],
    ];

    $preliminares = ['positivo' => ['Positivo', '#3F7D20'], 'negativo' => ['Negativo', '#E30613'], 'no_concluyente' => ['No concluyente', '#E8A317'], 'pendiente' => ['Sin resultado aún', '#9AA3AF']];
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
            ['etiqueta' => 'Para revisar (alertas)', 'valor' => $entero($d['con_alertas']), 'porcentaje' => $d['pct_alertas'], 'color' => $colores['ambar'], 'ayuda' => 'Registros con algo que conviene mirar. % sobre las reportadas'],
            ['etiqueta' => 'Limpios', 'valor' => $entero($d['limpios']), 'porcentaje' => $d['pct_limpios'], 'color' => $colores['verde'], 'ayuda' => 'Registros sin ningún hallazgo. % sobre las reportadas'],
            ['etiqueta' => 'Sin auditar', 'valor' => $d['sin_auditar'], 'color' => $colores['gris'], 'ayuda' => 'Aún no pasan por las reglas'],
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

    /** La revisión en escritorio solo aplica a las suspensiones ejecutadas. */
    $dec = $d['escritorio'];
    $revisadas = $dec['aprobada'] + $dec['aprobada_con_correcciones'] + $dec['aprobada_tras_correccion'] + $dec['no_aprobada'];
    $deRevisadas = fn (int $n): float => $pct($n, $revisadas);
    $escritorio = [
        ['etiqueta' => 'Se aprueba', 'valor' => $entero($dec['aprobada']), 'porcentaje' => $deRevisadas($dec['aprobada']), 'color' => $colores['verde'], 'ayuda' => 'Revisadas sin observaciones. % sobre las revisadas'],
        ['etiqueta' => 'Aprobada solicitando correcciones', 'valor' => $entero($dec['aprobada_con_correcciones']), 'porcentaje' => $deRevisadas($dec['aprobada_con_correcciones']), 'color' => $colores['ambar'],
            'ayuda' => 'Se pidió corregir algo: '.$entero($dec['correcciones_pendientes']).' esperando la corrección, '.$entero($dec['correcciones_recibidas']).' recibidas. % sobre las revisadas'],
        ['etiqueta' => 'Aprobada tras la corrección', 'valor' => $entero($dec['aprobada_tras_correccion']), 'porcentaje' => $deRevisadas($dec['aprobada_tras_correccion']), 'color' => $colores['verde'], 'ayuda' => 'Corregidas por el contratista y aprobadas. % sobre las revisadas'],
        ['etiqueta' => 'No se aprueba', 'valor' => $entero($dec['no_aprobada']), 'porcentaje' => $deRevisadas($dec['no_aprobada']), 'color' => $colores['rojo'], 'ayuda' => 'Revisadas que no se aprueban. % sobre las revisadas'],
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
    @include('survey-auditoria.dashboard.resumen')

    @if ($enPdf)
        <h2 style="margin:22px 0 0 0;font-size:16px;color:#17222E;">Auditoría en escritorio</h2>
        @include('survey-auditoria.dashboard.escritorio')

        <h2 style="margin:22px 0 0 0;font-size:16px;color:#17222E;page-break-before:always;">Auditoría de campo</h2>
        @include('survey-auditoria.dashboard.campo')
    @else
        <div data-test="pestanas" role="tablist" style="display:flex;gap:4px;margin-top:18px;border-bottom:2px solid #17222E;">
            @foreach (['escritorio' => 'Auditoría en escritorio', 'campo' => 'Auditoría de campo'] as $clave => $nombre)
                <button type="button" role="tab" aria-selected="{{ $pestana === $clave ? 'true' : 'false' }}" wire:click="$set('pestana', '{{ $clave }}')" data-test="pestana-{{ $clave }}"
                    style="padding:8px 16px;font-size:13px;font-weight:bold;border:1px solid #17222E;border-bottom:0;border-radius:6px 6px 0 0;cursor:pointer;{{ $pestana === $clave ? 'background:#17222E;color:#FFFFFF;' : 'background:#F4F5F7;color:#17222E;' }}">
                    {{ $nombre }}
                </button>
            @endforeach
        </div>

        @if ($pestana === 'campo')
            @include('survey-auditoria.dashboard.campo')
        @else
            @include('survey-auditoria.dashboard.escritorio')
        @endif
    @endif
</div>

@unless ($enPdf)
    <style>
        @media (max-width: 900px) { .da-col { display: block !important; width: 100% !important; margin-bottom: 10px; } .da-sep { display: none !important; } }
    </style>
@endunless
