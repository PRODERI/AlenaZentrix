{{-- Tarjetas de indicadores en filas de cuatro, todas del mismo ancho y alto; la última fila incompleta queda centrada.
     Solo tablas y estilos en línea, para que se vean igual en la pantalla y en el PDF.
     $tarjetas: [['etiqueta' => string, 'valor' => string, 'porcentaje' => ?float, 'color' => '#rrggbb', 'ayuda' => ?string]]
     El número va en grande con su % al lado; la explicación ('ayuda') queda en el texto emergente. --}}
@php $porFila = 4; @endphp
@foreach (array_chunk($tarjetas, $porFila) as $fila)
    <table style="width:{{ round(count($fila) * 100 / $porFila, 2) }}%;margin:0 auto 8px auto;border-collapse:separate;border-spacing:6px 0;table-layout:fixed;">
        <tr>
            @foreach ($fila as $t)
                <td data-test="indicador" @if (! empty($t['ayuda'])) title="{{ $t['ayuda'] }}" @endif style="width:{{ round(100 / count($fila), 2) }}%;height:58px;vertical-align:top;border:1px solid #D9DCE1;border-radius:6px;padding:10px 12px;background:#F4F5F7;">
                    <div style="font-size:11px;color:#5B6573;">{{ $t['etiqueta'] }}</div>
                    <div style="font-size:22px;font-weight:bold;color:{{ $t['color'] }};white-space:nowrap;">
                        {{ $t['valor'] }}@if (isset($t['porcentaje']))<span data-test="porcentaje" style="font-size:16px;margin-left:10px;">{{ number_format((float) $t['porcentaje'], 1, ',', '.') }} %</span>@endif
                    </div>
                </td>
            @endforeach
        </tr>
    </table>
@endforeach
