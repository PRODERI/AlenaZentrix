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

    @if ($zipsListos->isNotEmpty())
        <div class="rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900" data-test="zips-listos">
            <h3 class="text-base font-semibold text-zinc-900 dark:text-white">Listos para descargar</h3>
            <flux:text class="mb-3 mt-1 text-xs">ZIP de PDF de auditoría de suspensiones que generaste, del más nuevo al más viejo. Cada uno se borra al descargarlo, o solo a las 2 horas.</flux:text>
            <div class="divide-y divide-zinc-100 dark:divide-zinc-800">
                @foreach ($zipsListos as $zip)
                    <div class="flex flex-wrap items-center justify-between gap-3 py-2 text-sm" wire:key="zip-{{ $zip['id'] }}">
                        <div class="min-w-0">
                            <div class="font-medium">ZIP con {{ $zip['cantidad'] }} PDF de auditoría de suspensiones</div>
                            <div class="text-xs text-zinc-500">
                                Listo el {{ $zip['creado']->format('d/m/Y') }} a las {{ $zip['creado']->format('H:i') }} ({{ $zip['creado']->diffForHumans() }}) · {{ $zip['tamano'] }}
                                @if ($zip['omitidos'] > 0)
                                    · <span class="text-amber-700">{{ $zip['omitidos'] }} no se pudieron generar (ver LEEME.txt)</span>
                                @endif
                            </div>
                        </div>
                        <flux:button size="sm" variant="primary" icon="arrow-down-tray" wire:click="descargarZip('{{ $zip['id'] }}')">Descargar</flux:button>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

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
                <div class="flex flex-wrap gap-2">
                    @if (count($seleccion) > 0)
                        <flux:button size="sm" variant="danger" icon="trash" wire:click="pedirConfirmacion('olvidar-seleccion')">Olvidar seleccionados ({{ count($seleccion) }})</flux:button>
                    @endif
                    <flux:button size="sm" variant="ghost" icon="trash" wire:click="pedirConfirmacion('olvidar-todos')">Olvidar todos</flux:button>
                    <flux:button size="sm" icon="arrow-path" wire:click="pedirConfirmacion('reintentar-todos')">Reintentar todos</flux:button>
                </div>
            @endif
        </div>

        @if ($fallidos->isEmpty())
            <flux:text class="text-sm">No hay trabajos fallidos.</flux:text>
        @else
            <label class="mb-2 flex items-center gap-2 text-xs text-zinc-500">
                <input type="checkbox" class="rounded border-zinc-300" wire:click="alternarPagina"
                    @checked($fallidosPaginados->pluck('uuid')->diff($seleccion)->isEmpty()) data-test="seleccionar-pagina">
                Seleccionar los de esta página
            </label>
            <div class="space-y-2" data-test="lista-fallidos">
                @foreach ($fallidosPaginados as $fallido)
                    <div class="flex flex-wrap items-start justify-between gap-3 rounded-lg border border-red-100 bg-red-50/40 p-3 text-sm dark:border-red-900 dark:bg-red-950/20" wire:key="fallido-{{ $fallido['uuid'] }}">
                        <input type="checkbox" class="mt-1 rounded border-zinc-300" value="{{ $fallido['uuid'] }}" wire:model.live="seleccion" aria-label="Seleccionar trabajo">
                        <div class="min-w-0 flex-1">
                            <div class="font-medium">
                                {{ $fallido['nombre'] }}
                                @if ($fallido['detalle']) <span class="font-normal text-zinc-500">· {{ $fallido['detalle'] }}</span> @endif
                            </div>
                            <div class="mt-0.5 wrap-break-word text-xs text-red-700 dark:text-red-300">{{ $fallido['motivo'] }}</div>
                            <div class="mt-0.5 text-xs text-zinc-500">Falló {{ $fallido['fallo']->diffForHumans() }}</div>
                        </div>
                        <div class="flex shrink-0 gap-2">
                            <flux:button size="xs" icon="arrow-path" wire:click="reintentar('{{ $fallido['uuid'] }}')">Reintentar</flux:button>
                            <flux:button size="xs" variant="ghost" icon="trash" wire:click="pedirConfirmacion('olvidar', '{{ $fallido['uuid'] }}')">Olvidar</flux:button>
                        </div>
                    </div>
                @endforeach
            </div>
            <div class="mt-3">{{ $fallidosPaginados->links() }}</div>
        @endif
    </div>

    <flux:modal name="confirmar-cola" class="w-full max-w-md" wire:close="$set('accionPendiente', null)">
        @if ($accion)
            <div class="space-y-5 text-center">
                <div class="mx-auto flex size-14 items-center justify-center rounded-full {{ $accion['peligro'] ? 'bg-red-100 text-red-600 dark:bg-red-950 dark:text-red-400' : 'bg-blue-100 text-blue-600 dark:bg-blue-950 dark:text-blue-400' }}">
                    <flux:icon :name="$accion['peligro'] ? 'exclamation-triangle' : 'arrow-path'" class="size-7" />
                </div>
                <div class="space-y-1">
                    <flux:heading size="lg">{{ $accion['titulo'] }}</flux:heading>
                    <flux:text class="text-sm">
                        {{ $accion['texto'] }}
                        @if ($accionPendiente === 'olvidar-seleccion') ({{ count($seleccion) }} seleccionado(s)) @endif
                    </flux:text>
                </div>
                <div class="flex justify-center gap-2">
                    <flux:modal.close><flux:button variant="ghost">Cancelar</flux:button></flux:modal.close>
                    <flux:button :variant="$accion['peligro'] ? 'danger' : 'primary'" wire:click="confirmar" wire:loading.attr="disabled" wire:target="confirmar">{{ $accion['boton'] }}</flux:button>
                </div>
            </div>
        @endif
    </flux:modal>
</div>
