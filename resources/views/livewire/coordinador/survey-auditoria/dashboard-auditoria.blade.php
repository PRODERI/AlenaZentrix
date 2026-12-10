<div class="space-y-4">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <flux:heading size="xl">Dashboard de Auditoría de Suspensiones</flux:heading>
            <flux:text class="mt-1 text-sm">Cifras de los registros de Survey123 según los filtros elegidos. Por defecto, los últimos 30 días.</flux:text>
        </div>
        <div class="flex flex-wrap gap-2">
            <flux:button :href="route('operaciones.survey-auditoria.index')" icon="arrow-left" size="sm" wire:navigate>Volver a la lista</flux:button>
            <flux:button :href="$enlacePdf" icon="arrow-down-tray" size="sm" variant="primary" data-test="exportar-pdf">Exportar PDF</flux:button>
        </div>
    </div>

    @if ($tecnicosSinContratista > 0)
        <flux:callout icon="user-group" color="amber" data-test="aviso-sin-contratista">
            <flux:callout.heading>{{ $tecnicosSinContratista === 1 ? 'Hay 1 técnico sin contratista' : "Hay {$tecnicosSinContratista} técnicos sin contratista" }}</flux:callout.heading>
            <flux:callout.text>Sus registros no cuentan para ninguna contratista hasta que se les asigne una.</flux:callout.text>
            <x-slot name="actions">
                <flux:button :href="route('operaciones.survey-auditoria.tecnicos')" size="sm" wire:navigate>Asignar contratista</flux:button>
            </x-slot>
        </flux:callout>
    @endif

    <div class="rounded-lg border border-zinc-200 bg-white p-4 dark:border-zinc-700 dark:bg-zinc-900" data-test="filtros">
        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <flux:input type="date" wire:model.live="desde" label="Desde" />
            <flux:input type="date" wire:model.live="hasta" label="Hasta" />

            <flux:select wire:model.live="estado" label="Estado">
                <flux:select.option value="">Todos</flux:select.option>
                @foreach ($opcionesDeEstado as $valor => $etiqueta)
                    <flux:select.option value="{{ $valor }}">{{ $etiqueta }}</flux:select.option>
                @endforeach
            </flux:select>

            <flux:select wire:model.live="decision" label="Decisión">
                <flux:select.option value="">Todas</flux:select.option>
                @foreach ($opcionesDeDecision as $valor => $etiqueta)
                    <flux:select.option value="{{ $valor }}">{{ $etiqueta }}</flux:select.option>
                @endforeach
            </flux:select>

            <flux:select wire:model.live="revisionIa" label="Revisión de fotos">
                <flux:select.option value="">Todas</flux:select.option>
                @foreach (\App\Exports\SurveyAuditoria\FiltrosSurveyExportacion::REVISIONES_IA as $valor => $etiqueta)
                    <flux:select.option value="{{ $valor }}">{{ $etiqueta }}</flux:select.option>
                @endforeach
            </flux:select>

            <flux:select wire:model.live="tecnico" label="Técnico">
                <flux:select.option value="">Todos</flux:select.option>
                @foreach ($listaDeTecnicos as $nombre)
                    <flux:select.option value="{{ $nombre }}">{{ $nombre }}</flux:select.option>
                @endforeach
            </flux:select>

            <flux:select wire:model.live="contratista" label="Contratista" data-test="filtro-contratista">
                <flux:select.option value="">Todas</flux:select.option>
                @foreach ($listaDeContratistas as $id => $nombre)
                    <flux:select.option value="{{ $id }}">{{ $nombre }}</flux:select.option>
                @endforeach
                <flux:select.option value="{{ \App\Exports\SurveyAuditoria\FiltrosSurveyExportacion::SIN_CONTRATISTA }}">Sin contratista</flux:select.option>
            </flux:select>

            <flux:select wire:model.live="categoria" label="Categoría">
                <flux:select.option value="">Todas</flux:select.option>
                @foreach ($listaDeCategorias as $nombre)
                    <flux:select.option value="{{ $nombre }}">{{ ucfirst($nombre) }}</flux:select.option>
                @endforeach
            </flux:select>

            <flux:select wire:model.live="metodo" label="Método de suspensión">
                <flux:select.option value="">Todos</flux:select.option>
                @foreach (\App\Models\SurveyRegistro::METODOS as $valor => $etiqueta)
                    <flux:select.option value="{{ $valor }}">{{ $etiqueta }}</flux:select.option>
                @endforeach
            </flux:select>

            <flux:select wire:model.live="ejecutada" label="Suspensión ejecutada">
                <flux:select.option value="">Todas</flux:select.option>
                <flux:select.option value="1">Sí</flux:select.option>
                <flux:select.option value="0">No</flux:select.option>
            </flux:select>

            <div class="flex items-end gap-4 pb-1">
                <flux:checkbox wire:model.live="conErrores" label="Con errores" />
                <flux:checkbox wire:model.live="conAlertas" label="Con alertas" />
            </div>

            <div class="flex items-end sm:col-span-2 lg:col-span-1 lg:col-start-4">
                <flux:button wire:click="limpiarFiltros" icon="x-mark" size="sm" data-test="limpiar-filtros">Limpiar</flux:button>
            </div>
        </div>
    </div>

    <div wire:loading.delay class="text-xs text-zinc-500">Actualizando cifras…</div>

    @if ($datos['total'] === 0)
        <div data-test="sin-datos" class="rounded-lg border border-dashed border-zinc-300 bg-white p-8 text-center dark:border-zinc-700 dark:bg-zinc-900">
            <flux:heading>No hay registros con estos filtros</flux:heading>
            <flux:text class="mt-1 text-sm">Cambia el rango de fechas o quita algún filtro con el botón «Limpiar».</flux:text>
        </div>
    @endif

    <div class="rounded-lg border border-zinc-200 bg-white p-4 dark:border-zinc-700" style="background:#FFFFFF;">
        @include('survey-auditoria.dashboard.contenido', ['ordenable' => true, 'orden' => $ordenTecnicos, 'direccion' => $direccionTecnicos, 'pestana' => $pestana])
    </div>
</div>
