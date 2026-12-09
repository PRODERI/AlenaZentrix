@use('App\Models\PreoperacionalMoto')
@php
    $tarjeta = 'rounded-xl border border-zinc-200 bg-white p-5 shadow-sm dark:border-zinc-700 dark:bg-zinc-900';
    $tituloTarjeta = 'text-sm font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400';
    $km = fn (?int $valor): string => $valor === null ? '—' : number_format($valor, 0, ',', '.').' km';
@endphp

<div class="space-y-5" x-data="{ abierta: false, src: '' }" @keydown.escape.window="abierta = false">
    {{-- Encabezado --}}
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <flux:heading size="xl">{{ $inicio->nombre_completo }} · {{ $inicio->placa }}</flux:heading>
            <flux:text class="mt-1 text-sm" data-test="datos-conductor">
                C.C. {{ $inicio->cedula }} · {{ $inicio->cargo_empresa }}
            </flux:text>
            <flux:text class="mt-1 text-sm">
                Jornada del {{ $inicio->fecha->format('d/m/Y') }} · inicio {{ $inicio->horaCorta() }}{{ $cierre ? ' · cierre '.$cierre->horaCorta() : '' }}
            </flux:text>
            <div class="mt-3 flex flex-wrap items-center gap-2">
                <flux:badge :color="$cierre ? 'green' : 'amber'" size="sm" data-test="estado-jornada">{{ $estadoJornada }}</flux:badge>
                @if (count($noCumple) > 0)
                    <flux:badge color="red" size="sm" icon="exclamation-triangle" data-test="badge-novedades">{{ count($noCumple) }} No cumple</flux:badge>
                @else
                    <flux:badge color="green" size="sm" icon="check-circle" data-test="badge-novedades">Todo cumple</flux:badge>
                @endif
            </div>
        </div>
        <flux:button :href="route('sst.preoperacionales.index')" icon="arrow-left" size="sm" wire:navigate>Volver al panel</flux:button>
    </div>

    {{-- Kilometraje y revisión de un vistazo --}}
    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        @foreach ([
            ['titulo' => 'Km inicial', 'valor' => $km($inicio->kilometraje), 'color' => 'text-zinc-900 dark:text-white'],
            ['titulo' => 'Km final', 'valor' => $km($cierre?->kilometraje), 'color' => 'text-zinc-900 dark:text-white'],
            ['titulo' => 'Km recorridos', 'valor' => $km($cierre?->km_recorridos), 'color' => 'text-sky-600'],
            ['titulo' => 'Puntos que cumplen', 'valor' => $cumplen.' / '.$totalPuntos, 'color' => $cumplen === $totalPuntos ? 'text-emerald-600' : 'text-red-600'],
        ] as $indice => $dato)
            <div class="{{ $tarjeta }}" wire:key="dato-{{ $indice }}">
                <div class="text-xs text-zinc-500">{{ $dato['titulo'] }}</div>
                <div class="mt-1 text-2xl font-semibold {{ $dato['color'] }}">{{ $dato['valor'] }}</div>
            </div>
        @endforeach
    </div>

    <div class="grid items-start gap-5 lg:grid-cols-3">
        {{-- Inicio de la jornada --}}
        <div class="space-y-5 lg:col-span-2" data-test="bloque-inicio">
            <div class="{{ $tarjeta }}">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h3 class="{{ $tituloTarjeta }}">Revisión del inicio</h3>
                    <span class="text-sm text-zinc-500">{{ $cumplen }} de {{ $totalPuntos }} puntos cumplen</span>
                </div>

                @if (count($noCumple) > 0)
                    <div class="mt-4 rounded-lg border border-red-200 bg-red-50 p-4 dark:border-red-900 dark:bg-red-950/30" data-test="resumen-no-cumple">
                        <div class="font-semibold text-red-800 dark:text-red-200">Puntos que no cumplen</div>
                        <ul class="mt-2 grid gap-1 text-sm text-red-700 sm:grid-cols-2 dark:text-red-300">
                            @foreach ($noCumple as $indice => $falla)
                                <li wire:key="falla-{{ $indice }}">✘ {{ $falla['punto'] }} <span class="text-red-500 dark:text-red-400">· {{ $falla['grupo'] }}</span></li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <div class="mt-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                    @foreach ($grupos as $clave => $grupo)
                        @php($completo = $grupo['cumplen'] === $grupo['total'])
                        <div class="rounded-lg border {{ $completo ? 'border-zinc-200 dark:border-zinc-700' : 'border-red-300 dark:border-red-800' }}" wire:key="grupo-{{ $clave }}">
                            <div class="flex items-center justify-between gap-2 border-b px-3 py-2 {{ $completo ? 'border-zinc-200 dark:border-zinc-700' : 'border-red-200 bg-red-50 dark:border-red-900 dark:bg-red-950/30' }}">
                                <span class="text-sm font-semibold">{{ $grupo['nombre'] }}</span>
                                <span class="text-xs font-semibold {{ $completo ? 'text-emerald-600' : 'text-red-600' }}">{{ $grupo['cumplen'] }}/{{ $grupo['total'] }}</span>
                            </div>
                            <ul class="divide-y divide-zinc-100 text-sm dark:divide-zinc-800">
                                @foreach ($grupo['puntos'] as $punto => $detalle)
                                    <li class="flex items-center justify-between gap-2 px-3 py-1.5 {{ $detalle['cumple'] ? '' : 'bg-red-50 font-semibold text-red-700 dark:bg-red-950/40 dark:text-red-300' }}" wire:key="punto-{{ $clave }}-{{ $punto }}">
                                        <span>{{ $detalle['nombre'] }}</span>
                                        <span class="shrink-0 {{ $detalle['cumple'] ? 'text-emerald-600' : '' }}">{{ $detalle['cumple'] ? '✔ Cumple' : '✘ No cumple' }}</span>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endforeach
                </div>
            </div>

            <div class="{{ $tarjeta }}">
                <h3 class="{{ $tituloTarjeta }}">Observaciones / novedades</h3>
                <p class="mt-2 whitespace-pre-line text-sm text-zinc-700 dark:text-zinc-300">{{ filled($inicio->observaciones) ? $inicio->observaciones : 'Sin observaciones.' }}</p>
            </div>

            @if (count($fotosInicio) > 0)
                <div class="{{ $tarjeta }}">
                    <h3 class="{{ $tituloTarjeta }}">Fotos del inicio ({{ count($fotosInicio) }})</h3>
                    @include('livewire.sst.partials.fotos-de-jornada', ['fotos' => $fotosInicio, 'prefijo' => 'inicio'])
                </div>
            @endif

            <div class="{{ $tarjeta }}" data-test="firmas">
                <h3 class="{{ $tituloTarjeta }}">Firmas</h3>
                <div class="mt-3 grid gap-4 sm:grid-cols-2">
                    <div>
                        <div class="text-xs text-zinc-500">Inicio · {{ $inicio->horaCorta() }}</div>
                        <img src="{{ $inicio->firma }}" alt="Firma del conductor al inicio" class="mt-2 h-32 w-full rounded-md border border-zinc-200 bg-white object-contain p-2 dark:border-zinc-700">
                    </div>
                    <div>
                        <div class="text-xs text-zinc-500">Cierre{{ $cierre ? ' · '.$cierre->horaCorta() : '' }}</div>
                        @if ($cierre)
                            <img src="{{ $cierre->firma }}" alt="Firma del conductor al cierre" class="mt-2 h-32 w-full rounded-md border border-zinc-200 bg-white object-contain p-2 dark:border-zinc-700">
                        @else
                            <div class="mt-2 flex h-32 items-center justify-center rounded-md border border-dashed border-zinc-300 text-sm text-zinc-500 dark:border-zinc-700">Pendiente: aún no se ha cerrado</div>
                        @endif
                    </div>
                </div>
                <p class="mt-3 text-xs text-zinc-500">{{ PreoperacionalMoto::DECLARACION }}</p>
            </div>
        </div>

        {{-- Inicio y cierre --}}
        <div class="space-y-5">
            <div class="{{ $tarjeta }}">
                <h3 class="{{ $tituloTarjeta }}">Inicio</h3>
                @include('livewire.sst.partials.registro-de-jornada', ['registro' => $inicio])
            </div>

            <div class="{{ $tarjeta }}" data-test="bloque-cierre">
                <h3 class="{{ $tituloTarjeta }}">Cierre</h3>
                @if ($cierre)
                    @include('livewire.sst.partials.registro-de-jornada', ['registro' => $cierre])

                    @if (count($fotosCierre) > 0)
                        <div class="mt-4 text-xs text-zinc-500">Fotos del cierre ({{ count($fotosCierre) }})</div>
                        @include('livewire.sst.partials.fotos-de-jornada', ['fotos' => $fotosCierre, 'prefijo' => 'cierre'])
                    @endif
                @else
                    <flux:callout variant="warning" icon="clock" class="mt-3" data-test="sin-cierre"
                        heading="La jornada no se ha cerrado"
                        text="El conductor todavía no ha enviado el preoperacional de cierre con el kilometraje final." />
                @endif
            </div>
        </div>
    </div>

    {{-- Visor de fotos a tamaño completo --}}
    <div x-cloak x-show="abierta" x-transition.opacity @click="abierta = false"
        class="fixed inset-0 z-50 flex items-center justify-center bg-black/80 p-4" role="dialog" aria-label="Foto a tamaño completo">
        <img :src="src" alt="Foto a tamaño completo" class="max-h-full max-w-full rounded-lg shadow-2xl" @click.stop>
        <button type="button" @click="abierta = false" class="absolute right-4 top-4 rounded-full bg-white/90 px-3 py-1 text-sm font-semibold text-zinc-800">Cerrar ✕</button>
    </div>
</div>
