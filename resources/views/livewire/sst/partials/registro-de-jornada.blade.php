{{-- Ubicación, fotos y firma de un registro (inicio o cierre); la hora y el kilometraje ya están en el encabezado y en los indicadores. --}}
<div class="mt-3 text-xs text-zinc-500">Ubicación</div>
<div class="text-sm font-medium">
    @if ($registro->tieneUbicacion())
        <a href="{{ $registro->urlDelMapa() }}" target="_blank" rel="noopener noreferrer" class="text-sky-600 hover:underline">Ver en el mapa</a>
        <span class="ml-1 text-xs font-normal text-zinc-500">{{ $registro->latitud }}, {{ $registro->longitud }}</span>
    @else
        <span class="text-amber-600">Sin ubicación</span>
    @endif
</div>

@if (count($fotos) > 0)
    <div class="mt-4 text-xs text-zinc-500">Fotos del {{ $prefijo }} ({{ count($fotos) }})</div>
    @include('livewire.sst.partials.fotos-de-jornada', ['fotos' => $fotos, 'prefijo' => $prefijo])
@endif

<div class="mt-4 text-xs text-zinc-500">Firma</div>
<img src="{{ $registro->firma }}" alt="Firma del conductor al {{ $prefijo }}" class="mt-2 h-32 w-full rounded-md border border-zinc-200 bg-white object-contain p-2 dark:border-zinc-700">
