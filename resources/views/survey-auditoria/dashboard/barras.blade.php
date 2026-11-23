{{-- Barras horizontales con tablas y estilos en línea: se ven igual en la pantalla y en el PDF (dompdf no ejecuta JavaScript).
     $filas: [['etiqueta' => string, 'valor' => int, 'color' => '#rrggbb', 'segmentos' => [[valor, color], ...]?]] --}}
@php
    $mayor = max(1, ...array_map(fn ($f) => (int) $f['valor'], $filas ?: [['valor' => 1]]));
    $entero = fn (int $n): string => number_format($n, 0, ',', '.');
@endphp
@if (count($filas) === 0)
    <p style="margin:0;padding:10px 0;font-size:12px;color:#5B6573;">Sin datos para estos filtros.</p>
@else
    <table style="width:100%;border-collapse:collapse;font-size:12px;color:#17222E;">
        @foreach ($filas as $fila)
            @php $segmentos = $fila['segmentos'] ?? [[(int) $fila['valor'], $fila['color']]]; @endphp
            <tr>
                <td style="width:34%;padding:3px 8px 3px 0;vertical-align:middle;">{{ $fila['etiqueta'] }}</td>
                <td style="width:54%;padding:3px 0;vertical-align:middle;">
                    <table style="width:{{ max(1, round($fila['valor'] * 100 / $mayor)) }}%;border-collapse:collapse;">
                        <tr>
                            @foreach ($segmentos as [$cantidad, $color])
                                @if ($cantidad > 0)
                                    <td style="width:{{ round($cantidad * 100 / max(1, $fila['valor'])) }}%;height:14px;padding:0;background:{{ $color }};"></td>
                                @endif
                            @endforeach
                            @if ((int) $fila['valor'] === 0)
                                <td style="height:14px;padding:0;background:#E5E7EB;"></td>
                            @endif
                        </tr>
                    </table>
                </td>
                <td style="width:12%;padding:3px 0 3px 8px;text-align:right;font-weight:bold;vertical-align:middle;">{{ $entero((int) $fila['valor']) }}</td>
            </tr>
        @endforeach
    </table>
@endif
