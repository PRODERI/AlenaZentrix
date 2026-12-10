<div class="space-y-4">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <flux:heading size="xl">Técnicos y contratistas</flux:heading>
            <flux:text class="mt-1 text-sm">Cada técnico que reporta en Survey123 aparece aquí una vez, con su código único. Asígnale su contratista una sola vez: los registros nuevos quedarán a nombre de esa contratista.</flux:text>
        </div>
        <div class="flex flex-wrap gap-2">
            <flux:button :href="route('operaciones.survey-auditoria.index')" icon="arrow-left" size="sm" wire:navigate>Volver a la lista</flux:button>
            <flux:button :href="route('operaciones.survey-auditoria.dashboard')" icon="chart-bar" size="sm" wire:navigate>Dashboard</flux:button>
        </div>
    </div>

    <div class="rounded-lg border border-zinc-200 bg-white p-4 dark:border-zinc-700 dark:bg-zinc-900" data-test="contratistas">
        <flux:heading size="lg">Contratistas</flux:heading>

        <div class="mt-3 flex flex-wrap gap-2">
            @forelse ($listaDeContratistas as $contratista)
                @if ($renombrando === $contratista->id)
                    <form wire:submit="guardarNombre" class="flex items-start gap-2">
                        <flux:input wire:model="nombreNuevo" size="sm" />
                        <flux:button type="submit" size="sm" variant="primary">Guardar</flux:button>
                        <flux:button wire:click="$set('renombrando', null)" size="sm">Cancelar</flux:button>
                    </form>
                @else
                    <div class="flex items-center gap-2 rounded-lg border border-zinc-200 px-3 py-1.5 text-sm dark:border-zinc-700" data-test="contratista">
                        <span class="font-semibold">{{ $contratista->nombre }}</span>
                        <span class="text-zinc-500">{{ $contratista->tecnicos_count }} {{ $contratista->tecnicos_count === 1 ? 'técnico' : 'técnicos' }}</span>
                        <flux:button wire:click="renombrar('{{ $contratista->id }}')" icon="pencil-square" size="xs" variant="ghost" aria-label="Cambiar nombre" />
                    </div>
                @endif
            @empty
                <flux:text class="text-sm">Aún no hay contratistas. Crea la primera para empezar a asignar técnicos.</flux:text>
            @endforelse
        </div>
        @error('nombreNuevo') <flux:text class="mt-1 text-sm text-red-600">{{ $message }}</flux:text> @enderror

        <form wire:submit="crearContratista" class="mt-4 flex flex-wrap items-start gap-2" data-test="nueva-contratista">
            <div class="w-72">
                <flux:input wire:model="nuevaContratista" placeholder="Nombre de la nueva contratista" size="sm" />
                @error('nuevaContratista') <flux:text class="mt-1 text-sm text-red-600">{{ $message }}</flux:text> @enderror
            </div>
            <flux:button type="submit" icon="plus" size="sm" variant="primary">Agregar contratista</flux:button>
        </form>
    </div>

    <div class="rounded-lg border border-zinc-200 bg-white p-4 dark:border-zinc-700 dark:bg-zinc-900">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <flux:heading size="lg">Técnicos</flux:heading>
                @if ($sinContratista > 0)
                    <flux:text class="mt-1 text-sm text-amber-700 dark:text-amber-400" data-test="pendientes">{{ $sinContratista === 1 ? 'Falta 1 técnico por asignar.' : "Faltan {$sinContratista} técnicos por asignar." }}</flux:text>
                @else
                    <flux:text class="mt-1 text-sm">Todos los técnicos tienen contratista.</flux:text>
                @endif
            </div>
            <div class="flex flex-wrap gap-2">
                <div class="w-56">
                    <flux:select wire:model.live="filtro" size="sm" data-test="filtro">
                        <flux:select.option value="">Todos</flux:select.option>
                        <flux:select.option value="sin">Sin contratista</flux:select.option>
                        @foreach ($listaDeContratistas as $contratista)
                            <flux:select.option value="{{ $contratista->id }}">{{ $contratista->nombre }}</flux:select.option>
                        @endforeach
                    </flux:select>
                </div>
                <div class="w-56">
                    <flux:input wire:model.live.debounce.400ms="buscar" placeholder="Buscar técnico" icon="magnifying-glass" size="sm" />
                </div>
            </div>
        </div>

        <div class="mt-3 overflow-x-auto">
            <table class="w-full text-sm" data-test="tabla-tecnicos">
                <thead>
                    <tr class="border-b border-zinc-200 text-left text-xs uppercase text-zinc-500 dark:border-zinc-700">
                        <th class="py-2 pr-3">Técnico</th>
                        <th class="py-2 pr-3 text-center">Registros</th>
                        <th class="py-2 pr-3">Último registro</th>
                        <th class="py-2 pr-3">Contratista</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($tecnicosPagina as $tecnico)
                        <tr class="border-b border-zinc-100 align-top dark:border-zinc-800" wire:key="tecnico-{{ $tecnico->id }}" data-test="fila-tecnico">
                            <td class="py-2 pr-3">
                                <div class="font-medium">{{ $tecnico->nombre }}</div>
                                <div class="font-mono text-xs text-zinc-400" title="Código único del técnico">{{ $tecnico->id }}</div>
                            </td>
                            <td class="py-2 pr-3 text-center">{{ number_format($tecnico->registros_count, 0, ',', '.') }}</td>
                            <td class="py-2 pr-3">{{ $tecnico->registros_max_fecha_registro ? \Illuminate\Support\Carbon::parse($tecnico->registros_max_fecha_registro)->format('d/m/Y') : '—' }}</td>
                            <td class="py-2 pr-3">
                                @if ($tecnico->contratista_id === null)
                                    <div class="flex flex-wrap items-start gap-2" data-test="asignar">
                                        <div class="w-56">
                                            <flux:select wire:model="eleccion.{{ $tecnico->id }}" size="sm" placeholder="Elige la contratista">
                                                @foreach ($listaDeContratistas as $contratista)
                                                    <flux:select.option value="{{ $contratista->id }}">{{ $contratista->nombre }}</flux:select.option>
                                                @endforeach
                                            </flux:select>
                                            @error("eleccion.{$tecnico->id}") <flux:text class="mt-1 text-sm text-red-600">{{ $message }}</flux:text> @enderror
                                        </div>
                                        <flux:button wire:click="asignar('{{ $tecnico->id }}')" size="sm" variant="primary" :disabled="$listaDeContratistas->isEmpty()">Asignar</flux:button>
                                    </div>
                                @elseif ($cambiando === $tecnico->id)
                                    <div class="space-y-2" data-test="cambiar">
                                        <div class="flex flex-wrap items-start gap-2">
                                            <div class="w-56">
                                                <flux:select wire:model="contratistaNueva" size="sm" placeholder="Nueva contratista">
                                                    @foreach ($listaDeContratistas->where('id', '!=', $tecnico->contratista_id) as $contratista)
                                                        <flux:select.option value="{{ $contratista->id }}">{{ $contratista->nombre }}</flux:select.option>
                                                    @endforeach
                                                </flux:select>
                                                @error('contratistaNueva') <flux:text class="mt-1 text-sm text-red-600">{{ $message }}</flux:text> @enderror
                                            </div>
                                            <flux:button wire:click="guardarCambio" size="sm" variant="primary">Guardar</flux:button>
                                            <flux:button wire:click="cancelarCambio" size="sm">Cancelar</flux:button>
                                        </div>
                                        <flux:checkbox wire:model="corregirAnteriores" label="Fue un error: pasar también sus registros anteriores a la nueva contratista" />
                                        <flux:text class="text-xs">Sin marcar, lo que ya reportó sigue contando para {{ $tecnico->contratista?->nombre }} y solo lo nuevo cuenta para la nueva.</flux:text>
                                    </div>
                                @else
                                    <div class="flex flex-wrap items-center gap-2">
                                        <flux:badge color="green" size="sm">{{ $tecnico->contratista?->nombre }}</flux:badge>
                                        <flux:button wire:click="cambiar('{{ $tecnico->id }}')" size="xs" variant="ghost">Cambiar</flux:button>
                                    </div>
                                    @if ($ultimo = $tecnico->cambios->first())
                                        <div class="mt-1 text-xs text-zinc-500" data-test="ultimo-cambio">
                                            {{ $ultimo->contratista_anterior_id ? 'Cambiada' : 'Asignada' }} por {{ $ultimo->usuario?->fullName() ?? 'usuario eliminado' }} el {{ $ultimo->created_at?->format('d/m/Y H:i') }}
                                        </div>
                                    @endif
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="py-6 text-center text-zinc-500">No hay técnicos con este filtro.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="mt-3">{{ $tecnicosPagina->links() }}</div>
    </div>
</div>
