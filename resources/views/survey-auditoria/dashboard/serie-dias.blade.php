{{-- Columnas por día con tablas y estilos en línea (sirve para la pantalla y para el PDF). $serie: [['fecha' => 'Y-m-d', 'total' => int]] --}}
@php
    $mayorDia = max(1, ...array_map(fn ($d) => (int) $d['total'], $serie ?: [['total' => 1]]));
    $cantidadDias = count($serie);
    $formato = fn (string $f): string => \Illuminate\Support\Carbon::parse($f)->format('d/m');
    /** Con muchos días las cifras no caben encima de las columnas: quedan solo en el texto emergente. */
    $conCifras = $cantidadDias <= 62;
    $tamanoCifra = $cantidadDias > 31 ? 8 : 10;
@endphp
@if ($cantidadDias === 0)
    <p style="margin:0;padding:10px 0;font-size:12px;color:#5B6573;">Sin datos para estos filtros.</p>
@else
    <table style="width:100%;border-collapse:collapse;table-layout:fixed;">
        <tr>
            @foreach ($serie as $dia)
                <td title="{{ $formato($dia['fecha']) }}: {{ $dia['total'] }}" style="height:124px;padding:0 1px;vertical-align:bottom;">
                    @if ($conCifras && $dia['total'] > 0)
                        <div data-test="cifra-dia" style="font-size:{{ $tamanoCifra }}px;line-height:1.2;font-weight:bold;color:#17222E;text-align:center;white-space:nowrap;">{{ $dia['total'] }}</div>
                    @endif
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
