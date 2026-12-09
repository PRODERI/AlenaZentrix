{{-- Hora, kilometraje, ubicación y envío de un registro (inicio o cierre) de la jornada. --}}
<dl class="mt-3 space-y-2 text-sm">
    <div>
        <dt class="text-xs text-zinc-500">Fecha y hora</dt>
        <dd class="font-medium">{{ $registro->fecha->format('d/m/Y') }} {{ $registro->horaCorta() }}</dd>
    </div>
    <div>
        <dt class="text-xs text-zinc-500">Kilometraje</dt>
        <dd class="font-medium">{{ number_format($registro->kilometraje, 0, ',', '.') }} km</dd>
    </div>
    <div>
        <dt class="text-xs text-zinc-500">Ubicación</dt>
        <dd class="font-medium">
            @if ($registro->tieneUbicacion())
                <a href="{{ $registro->urlDelMapa() }}" target="_blank" rel="noopener noreferrer" class="text-sky-600 hover:underline">Ver en el mapa</a>
                <span class="block text-xs font-normal text-zinc-500">{{ $registro->latitud }}, {{ $registro->longitud }}</span>
            @else
                <span class="text-amber-600">Sin ubicación</span>
            @endif
        </dd>
    </div>
    <div>
        <dt class="text-xs text-zinc-500">Enviado</dt>
        <dd class="font-medium">{{ $registro->created_at->format('d/m/Y H:i') }}</dd>
    </div>
</dl>
