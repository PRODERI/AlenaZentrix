{{-- Encabezado de la Visita de Calidad — Suspensiones: datos de la orden en una tarjeta compacta. --}}
@php
    $dato = 'mt-0.5 text-sm font-medium text-zinc-900 dark:text-white';
    $etiqueta = 'text-xs font-medium uppercase tracking-wide text-zinc-500 dark:text-zinc-400';
@endphp

<div class="space-y-4" data-test="info-orden-suspension">
    <div class="flex flex-wrap items-center gap-2">
        <span class="inline-flex items-center rounded-full bg-primary-50 px-3 py-1 text-xs font-semibold text-primary-700 ring-1 ring-primary-200 ring-inset dark:bg-primary-500/10 dark:text-primary-400 dark:ring-primary-500/30">
            {{ $subtipo }}
        </span>
        <span class="inline-flex items-center gap-1 rounded-full bg-zinc-100 px-3 py-1 text-xs font-medium text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300">
            <span class="text-zinc-500 dark:text-zinc-400">Número de orden</span>
            <span class="font-mono font-semibold">{{ $orden->numero_orden }}</span>
        </span>
        @if ($otOriginal !== null)
            <span class="inline-flex items-center gap-1 rounded-full bg-zinc-100 px-3 py-1 text-xs font-medium text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300">
                <span class="text-zinc-500 dark:text-zinc-400">OT original (técnico de la visita)</span>
                <span class="font-mono font-semibold">{{ $otOriginal }}</span>
            </span>
        @endif
    </div>

    <dl class="grid grid-cols-1 gap-x-6 gap-y-4 rounded-lg border border-zinc-200 p-4 sm:grid-cols-3 dark:border-zinc-700">
        <div>
            <dt class="{{ $etiqueta }}">Contrato</dt>
            <dd class="{{ $dato }} font-mono">{{ $orden->contrato ?: '—' }}</dd>
        </div>
        <div>
            <dt class="{{ $etiqueta }}">Nombre del Técnico</dt>
            <dd class="{{ $dato }}">{{ $orden->tecnico ?: '—' }}</dd>
        </div>
        @if ($mostrarCliente)
            <div>
                <dt class="{{ $etiqueta }}">Nombre del Usuario</dt>
                <dd class="{{ $dato }}">{{ $orden->cliente ?: '—' }}</dd>
            </div>
        @endif

        @if ($mostrarDireccion || $mostrarBarrio)
            <div class="flex gap-3 border-t border-zinc-200 pt-4 sm:col-span-3 dark:border-zinc-700">
                <x-heroicon-o-map-pin class="mt-0.5 h-5 w-5 shrink-0 text-primary-600 dark:text-primary-400" />
                <div class="grid flex-1 grid-cols-1 gap-x-6 gap-y-3 sm:grid-cols-3">
                    @if ($mostrarDireccion)
                        <div class="sm:col-span-2">
                            <dt class="{{ $etiqueta }}">Dirección</dt>
                            <dd class="{{ $dato }}">{{ $orden->direccion ?: '—' }}</dd>
                        </div>
                    @endif
                    @if ($mostrarBarrio)
                        <div>
                            <dt class="{{ $etiqueta }}">Barrio / Municipio</dt>
                            <dd class="{{ $dato }}">{{ $orden->barrio ?: '—' }}</dd>
                        </div>
                    @endif
                </div>
            </div>
        @endif
    </dl>

    @if (filled($orden->comentario_usuario))
        <div class="rounded-lg border-l-4 border-amber-400 bg-amber-50 px-4 py-3 dark:bg-amber-500/10">
            <p class="text-xs font-semibold uppercase tracking-wide text-amber-800 dark:text-amber-300">Observaciones / indicaciones del coordinador</p>
            <p class="mt-1 text-sm whitespace-pre-line text-amber-900 dark:text-amber-100">{{ $orden->comentario_usuario }}</p>
        </div>
    @endif

    @if ($mostrarComentarioTecnico)
        <div class="rounded-lg border-l-4 border-zinc-300 bg-zinc-50 px-4 py-3 dark:border-zinc-600 dark:bg-zinc-800/60">
            <p class="text-xs font-semibold uppercase tracking-wide text-zinc-600 dark:text-zinc-300">Comentario Técnico</p>
            <p class="mt-1 text-sm whitespace-pre-line text-zinc-800 dark:text-zinc-100">{{ $orden->comentario_tecnico ?: '—' }}</p>
        </div>
    @endif

    @if ($reporteDelTecnico !== null)
        <div class="rounded-lg border-l-4 border-red-400 bg-red-50 px-4 py-3 dark:bg-red-500/10">
            <p class="text-xs font-semibold uppercase tracking-wide text-red-800 dark:text-red-300">Lo que reportó el técnico</p>
            <p class="mt-1 text-sm whitespace-pre-line text-red-900 dark:text-red-100">{{ $reporteDelTecnico }}</p>
        </div>
    @endif
</div>
