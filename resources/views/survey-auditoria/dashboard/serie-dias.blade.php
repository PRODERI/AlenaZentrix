{{-- Columnas por día con tablas y estilos en línea (sirve para la pantalla y para el PDF). $serie: [['fecha' => 'Y-m-d', 'total' => int]] --}}
@php
    $mayorDia = max(1, ...array_map(fn ($d) => (int) $d['total'], $serie ?: [['total' => 1]]));
    $cantidadDias = count($serie);
    $formato = fn (string $f): string => \Illuminate\Support\Carbon::parse($f)->format('d/m');
@endphp
@if ($cantidadDias === 0)
    <p style="margin:0;padding:10px 0;font-size:12px;color:#5B6573;">Sin datos para estos filtros.</p>
@else
    <table style="width:100%;border-collapse:collapse;table-layout:fixed;">
        <tr>
            @foreach ($serie as $dia)
                <td title="{{ $formato($dia['fecha']) }}: {{ $dia['total'] }}" style="height:110px;padding:0 1px;vertical-align:bottom;">
                    <div style="height:{{ $dia['total'] > 0 ? max(2, (int) round($dia['total'] * 104 / $mayorDia)) : 1 }}px;background:{{ $dia['total'] > 0 ? '#95C11F' : '#D9DCE1' }};"></div>
                </td>
            @endforeach
        </tr>
    </table>
    <table style="width:100%;border-collapse:collapse;font-size:11px;color:#5B6573;">
        <tr>
            <td style="text-align:left;">{{ $formato($serie[0]['fecha']) }}</td>
            <td style="text-align:center;">Máximo en un día: {{ $mayorDia }}</td>
            <td style="text-align:right;">{{ $formato($serie[$cantidadDias - 1]['fecha']) }}</td>
        </tr>
    </table>
@endif
