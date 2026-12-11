{{-- Cuadrícula de fotos de 3 por fila con su tipo, etiqueta y aviso. Recibe $grupos: [['titulo' => ..., 'fotos' => [['src', 'etiqueta', 'aviso']]]]. --}}
@php
    $todasLasFotos = collect($grupos)->flatMap(fn ($g) => collect($g['fotos'] ?? [])->map(fn ($f) => $f + ['tipo' => $g['titulo']]))->values()->all();
@endphp
@foreach (array_chunk($todasLasFotos, 3) as $fila)
    <table class="evidencias-tabla">
        <tr>
            @foreach ($fila as $foto)
                <td class="evidencia-marco"><img src="{{ $foto['src'] }}" class="evidencia-img" alt="Evidencia"></td>
            @endforeach
            @for ($i = count($fila); $i < 3; $i++)
                <td class="evidencia-marco"></td>
            @endfor
        </tr>
        <tr>
            @foreach ($fila as $foto)
                <td class="evidencia-pie">
                    <div class="evidencia-tipo">{{ $foto['tipo'] }}</div>
                    <div class="evidencia-num">{{ $foto['etiqueta'] }}</div>
                    @if (!empty($foto['aviso']))
                        <div class="evidencia-aviso">{{ $foto['aviso'] }}</div>
                    @endif
                </td>
            @endforeach
            @for ($i = count($fila); $i < 3; $i++)
                <td class="evidencia-pie"></td>
            @endfor
        </tr>
    </table>
@endforeach
