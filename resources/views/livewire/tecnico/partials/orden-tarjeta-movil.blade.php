{{-- Mis Órdenes en el celular: la orden en una tarjeta compacta, sin un título por cada dato. --}}
@php
    /** @var \App\Models\OrdenJob $orden */
    $orden = $getRecord();
    $vencimiento = $orden->vencimiento();
    $servicio = $orden->tipo_servicio instanceof \App\Enums\TipoServicio ? $orden->tipo_servicio->label() : $orden->tipo_servicio;
@endphp

<div class="space-y-2 py-1 whitespace-normal" data-test="orden-tarjeta-movil">
    <div class="flex flex-wrap items-center gap-1.5">
        <x-filament::badge color="primary">{{ $orden->numero_orden }}</x-filament::badge>
        @if ($orden->estado instanceof \App\Enums\EstadoOrden)
            <x-filament::badge :color="$orden->estado->color()">{{ $orden->estado->label() }}</x-filament::badge>
        @endif
        @if ($orden->prioridad instanceof \App\Enums\PrioridadOrden)
            <x-filament::badge :color="$orden->prioridad->color()">{{ $orden->prioridad->label() }}</x-filament::badge>
        @endif
    </div>

    @if (filled($orden->cliente))
        <p class="text-base leading-snug font-semibold text-zinc-900 dark:text-white">{{ $orden->cliente }}</p>
    @endif

    @if (filled($orden->direccion))
        <p class="flex items-start gap-1.5 text-sm text-zinc-700 dark:text-zinc-300">
            <x-heroicon-o-map-pin class="mt-0.5 h-4 w-4 shrink-0 text-zinc-400" />
            <span>{{ $orden->direccion }}</span>
        </p>
    @endif

    <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-zinc-500 dark:text-zinc-400">
        @if (filled($orden->contrato))
            <span>Contrato <span class="font-medium text-zinc-700 dark:text-zinc-300">{{ $orden->contrato }}</span></span>
        @endif
        @if ($orden->fecha_limite)
            <span @class([
                'inline-flex items-center gap-1',
                'font-semibold text-red-600 dark:text-red-400' => $vencimiento === 'vencida',
                'font-semibold text-amber-600 dark:text-amber-400' => $vencimiento === 'proxima',
            ]) data-test="fecha-limite-{{ $vencimiento ?? 'normal' }}">
                <x-heroicon-o-calendar class="h-3.5 w-3.5" />
                {{ $vencimiento === 'vencida' ? 'Venció' : 'Vence' }} {{ $orden->fecha_limite->format('d/m/Y') }}
            </span>
        @endif
        <span>{{ $servicio }}</span>
    </div>
</div>
