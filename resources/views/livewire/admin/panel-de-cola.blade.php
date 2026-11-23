<div class="space-y-5" wire:poll.10s>
    <div>
        <flux:heading size="xl">Cola de trabajos</flux:heading>
        <flux:text class="mt-1 text-sm">
            Lo que el sistema tiene pendiente en segundo plano para tu empresa: sincronizaciones, revisiones con IA, consultas al GIS y más.
            Se actualiza sola cada 10 segundos.
        </flux:text>
    </div>

    @if ($alertaDeEspera)
        <div role="alert" class="rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950/30 dark:text-amber-200">
            <span class="font-semibold">Atención:</span>
            hay trabajos esperando hace {{ $alertaDeEspera }} minutos sin que nadie los tome. El proceso de la cola puede estar detenido: avisa a soporte.
        </div>
    @endif

    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        @foreach ([
            ['Esperando', $cuenta['esperando'], 'text-amber-700', 'Listos para ejecutarse'],
            ['Programados', $cuenta['programado'], 'text-zinc-700 dark:text-zinc-200', 'Se ejecutan más tarde'],
            ['En proceso', $cuenta['en_proceso'], 'text-blue-700', 'Ejecutándose ahora'],
            ['Fallidos', $cuenta['fallidos'], 'text-red-700', 'Necesitan revisión'],
        ] as [$etiqueta, $valor, $color, $ayuda])
            <div class="rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-700 dark:bg-zinc-900" data-test="tarjeta-{{ \Illuminate\Support\Str::slug($etiqueta) }}">
                <div class="text-xs font-medium uppercase text-zinc-400">{{ $etiqueta }}</div>
                <div class="mt-1 text-3xl font-semibold {{ $color }}">{{ $valor }}</div>
                <div class="text-xs text-zinc-500">{{ $ayuda }}</div>
            </div>
        @endforeach
    </div>

    <div class="rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
        <h3 class="mb-3 text-base font-semibold text-zinc-900 dark:text-white">Pendientes</h3>

        @if ($trabajos->isEmpty())
            <flux:text class="text-sm">No hay trabajos pendientes para tu empresa.</flux:text>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm" data-test="tabla-pendientes">
                    <thead class="text-xs uppercase text-zinc-400">
                        <tr>
                            <th class="py-2 pr-4 font-medium">Trabajo</th>
                            <th class="py-2 pr-4 font-medium">Detalle</th>
                            <th class="py-2 pr-4 font-medium">Estado</th>
                            <th class="py-2 pr-4 font-medium">Intentos</th>
                            <th class="py-2 font-medium">Cuándo</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-100 dark:divide-zinc-800">
                        @foreach ($trabajos as $trabajo)
                            <tr wire:key="pendiente-{{ $trabajo['id'] }}">
                                <td class="py-2 pr-4 font-medium">{{ $trabajo['nombre'] }}</td>
                                <td class="py-2 pr-4 text-zinc-600 dark:text-zinc-300">{{ $trabajo['detalle'] ?? '—' }}</td>
                                <td class="py-2 pr-4">
                                    @if ($trabajo['estado'] === 'en_proceso')
                                        <flux:badge color="blue" size="sm">En proceso</flux:badge>
                                    @elseif ($trabajo['estado'] === 'programado')
                                        <flux:badge color="zinc" size="sm">Programado</flux:badge>
                                    @else
                                        <flux:badge color="amber" size="sm">Esperando</flux:badge>
                                    @endif
                                </td>
                                <td class="py-2 pr-4">{{ $trabajo['intentos'] }}</td>
                                <td class="py-2 text-zinc-500">
                                    @if ($trabajo['estado'] === 'programado')
                                        se ejecuta {{ $trabajo['disponible']->diffForHumans() }}
                                    @else
                                        en cola {{ $trabajo['creado']->diffForHumans() }}
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($totalPendientes > $filasVisibles)
                <flux:text class="mt-2 text-xs">Se muestran {{ $filasVisibles }} de {{ $totalPendientes }}{{ $hayMasEnLaCola ? ' (la cola tiene aún más; solo se leen los primeros 2.000)' : '' }}.</flux:text>
            @endif
        @endif

        @if ($delSistema > 0)
            <flux:text class="mt-3 text-xs">Además hay {{ $delSistema }} trabajo(s) del sistema, como avisos y correos, que no se asocian a una empresa y no se detallan aquí.</flux:text>
        @endif
    </div>

    <div class="rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
        <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
            <h3 class="text-base font-semibold text-zinc-900 dark:text-white">Fallidos</h3>
            @if ($fallidos->isNotEmpty())
                <flux:button size="sm" icon="arrow-path" wire:click="reintentarTodos" wire:confirm="¿Volver a poner en cola todos los trabajos fallidos?">Reintentar todos</flux:button>
            @endif
        </div>

        @if ($fallidos->isEmpty())
            <flux:text class="text-sm">No hay trabajos fallidos.</flux:text>
        @else
            <div class="space-y-2" data-test="lista-fallidos">
                @foreach ($fallidos as $fallido)
                    <div class="flex flex-wrap items-start justify-between gap-3 rounded-lg border border-red-100 bg-red-50/40 p-3 text-sm dark:border-red-900 dark:bg-red-950/20" wire:key="fallido-{{ $fallido['uuid'] }}">
                        <div class="min-w-0 flex-1">
                            <div class="font-medium">
                                {{ $fallido['nombre'] }}
                                @if ($fallido['detalle']) <span class="font-normal text-zinc-500">· {{ $fallido['detalle'] }}</span> @endif
                            </div>
                            <div class="mt-0.5 break-words text-xs text-red-700 dark:text-red-300">{{ $fallido['motivo'] }}</div>
                            <div class="mt-0.5 text-xs text-zinc-500">Falló {{ $fallido['fallo']->diffForHumans() }}</div>
                        </div>
                        <div class="flex shrink-0 gap-2">
                            <flux:button size="xs" icon="arrow-path" wire:click="reintentar('{{ $fallido['uuid'] }}')">Reintentar</flux:button>
                            <flux:button size="xs" variant="ghost" icon="trash" wire:click="olvidar('{{ $fallido['uuid'] }}')" wire:confirm="¿Quitar este trabajo de la lista de fallidos? No se vuelve a ejecutar.">Olvidar</flux:button>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</div>
