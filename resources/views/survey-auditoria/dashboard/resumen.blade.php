{{-- Resumen común a las dos pestañas: la respuesta en una frase y cuatro cifras. Usa las variables de contenido.blade.php. --}}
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
