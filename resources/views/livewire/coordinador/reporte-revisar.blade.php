<div class="space-y-6">

    @php
        $responsable = $orden->tipo_servicio === \App\Enums\TipoServicio::Vigilancia
            ? $reporte->personal
            : $orden->personal;
    @endphp

    {{-- Header --}}
    <div class="overflow-hidden rounded-xl border border-zinc-200 bg-white shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
        <div class="flex flex-col gap-4 p-6 sm:flex-row sm:items-start sm:justify-between">
            <div class="flex items-start gap-4">
                <div class="hidden h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-zinc-100 text-zinc-500 sm:flex dark:bg-zinc-800 dark:text-zinc-400">
                    <x-heroicon-o-document-text class="h-6 w-6" />
                </div>
                <div>
                    <flux:heading size="xl">Revisar Reporte</flux:heading>
                    <div class="mt-1.5 flex flex-wrap items-center gap-2">
                        <span class="text-sm font-semibold text-zinc-900 dark:text-white">{{ $orden->numero_orden }}</span>
                        <flux:badge color="{{ $orden->tipo_servicio->color() }}" size="sm">
                            {{ $orden->tipo_servicio->label() }}</flux:badge>
                        @if ($orden->tipo_servicio === \App\Enums\TipoServicio::AuditoriaCampo && ($datosServicio['subtipo'] ?? null))
                            <flux:badge color="zinc" size="sm">{{ $datosServicio['subtipo'] ?? '—' }}</flux:badge>
                        @endif
                        @if ($orden->estado === \App\Enums\EstadoOrden::Completada)
                            <flux:badge color="green" size="sm">Completada</flux:badge>
                        @else
                            <flux:badge color="purple" size="sm">En Revisión</flux:badge>
                        @endif
                    </div>
                </div>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                @if ($orden->tipo_servicio === \App\Enums\TipoServicio::Fraudes && auth()->user()->can('informes.fraude'))
                    <flux:button
                        href="{{ route('operaciones.ordenes-trabajo.reporte-pdf', [$orden, 'reporte' => $reporte->id]) }}"
                        icon="arrow-down-tray" variant="filled" target="_blank">
                        Descargar PDF
                    </flux:button>
                @endif
                @if ($orden->tipo_servicio === \App\Enums\TipoServicio::GestionLegal && auth()->user()->can('informes'))
                    <flux:button
                        href="{{ route('operaciones.ordenes-trabajo.reporte-gestion-legal', [$orden, 'reporte' => $reporte->id]) }}"
                        icon="arrow-down-tray" variant="filled" target="_blank">
                        Descargar PDF
                    </flux:button>
                @endif
                @if ($orden->tipo_servicio === \App\Enums\TipoServicio::AuditoriaCampo && auth()->user()->can('informes'))
                    <flux:button
                        href="{{ route('operaciones.ordenes-trabajo.reporte-auditoria-campo', [$orden, 'reporte' => $reporte->id]) }}"
                        icon="arrow-down-tray" variant="filled" target="_blank">
                        Descargar PDF
                    </flux:button>
                @endif
                @if ($orden->tipo_servicio === \App\Enums\TipoServicio::Vigilancia && $orden->estado === \App\Enums\EstadoOrden::Completada && auth()->user()->can('informes'))
                    <flux:button
                        href="{{ route('operaciones.ordenes-trabajo.reporte-vigilancia', $orden) }}"
                        icon="arrow-down-tray" variant="filled" target="_blank">
                        Descargar Informe PDF
                    </flux:button>
                @endif
                <flux:button
                    href="{{ $orden->tipo_servicio === \App\Enums\TipoServicio::Vigilancia ? route('operaciones.ordenes-trabajo.reportes', $orden) : route('operaciones.ordenes-trabajo') }}"
                    icon="arrow-left" variant="ghost" wire:navigate>
                    Volver
                </flux:button>
            </div>
        </div>

        {{-- ═══ Datos clave de un vistazo ═══ --}}
        <div class="grid grid-cols-2 gap-4 border-t border-zinc-100 bg-zinc-50/60 px-6 py-4 sm:grid-cols-4 dark:border-zinc-800 dark:bg-zinc-800/30">
            <div>
                <p class="text-xs font-medium uppercase tracking-wide text-zinc-400">Cliente</p>
                <p class="mt-0.5 truncate text-sm font-semibold text-zinc-900 dark:text-white">
                    {{ $orden->cliente ?? '—' }}</p>
            </div>
            <div>
                <p class="text-xs font-medium uppercase tracking-wide text-zinc-400">Técnico</p>
                <p class="mt-0.5 truncate text-sm font-semibold text-zinc-900 dark:text-white">
                    {{ $responsable ? "{$responsable->nombres} {$responsable->apellidos}" : '—' }}</p>
            </div>
            <div>
                <p class="text-xs font-medium uppercase tracking-wide text-zinc-400">Fecha Límite</p>
                <p class="mt-0.5 truncate text-sm font-semibold {{ $orden->fecha_limite && $orden->fecha_limite->isPast() && $orden->estado->value !== 'completada' ? 'text-red-600 dark:text-red-400' : 'text-zinc-900 dark:text-white' }}">
                    {{ $orden->fecha_limite?->format('d/m/Y H:i') ?? '—' }}</p>
            </div>
            <div>
                <p class="text-xs font-medium uppercase tracking-wide text-zinc-400">Completado</p>
                <p class="mt-0.5 truncate text-sm font-semibold text-zinc-900 dark:text-white">
                    {{ $orden->fecha_completado?->format('d/m/Y H:i') ?? '—' }}</p>
            </div>
        </div>
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">

        {{-- Columna principal --}}
        <div class="space-y-6 lg:col-span-2">

            {{-- ═══ Tipos de Servicio ═══ --}}
            @if ($orden->tipo_servicio === \App\Enums\TipoServicio::Fraudes)

                {{-- Comercio Visitado --}}
                <div class="rounded-xl border border-zinc-200 bg-white p-6 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
                    <h3 class="mb-4 border-b border-zinc-100 pb-3 text-sm font-semibold uppercase tracking-wide text-zinc-500 dark:border-zinc-800 dark:text-zinc-400">
                        Comercio Visitado</h3>
                    <dl class="grid grid-cols-1 gap-x-6 gap-y-3 sm:grid-cols-2">
                        <div>
                            <dt class="text-xs font-medium uppercase tracking-wide text-zinc-400">Nombre del Comercio
                            </dt>
                            <dd class="mt-0.5 text-sm font-medium text-zinc-900 dark:text-white">
                                {{ $reporte->comercio?->nombre_comercio ?? '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium uppercase tracking-wide text-zinc-400">Tipo de Comercio</dt>
                            <dd class="mt-0.5 text-sm font-medium text-zinc-900 dark:text-white">
                                {{ $reporte->comercio?->tipoComercio?->nombre ?? '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium uppercase tracking-wide text-zinc-400">Contrato</dt>
                            <dd class="mt-0.5 text-sm font-medium text-zinc-900 dark:text-white">
                                {{ $orden->contrato ?? '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium uppercase tracking-wide text-zinc-400">Dirección</dt>
                            <dd class="mt-0.5 text-sm font-medium text-zinc-900 dark:text-white">
                                {{ $orden->direccion }}{{ $orden->barrio ? ', ' . $orden->barrio : '' }}</dd>
                        </div>
                    </dl>
                </div>

                {{-- Datos de la Visita --}}
                <div class="rounded-xl border border-zinc-200 bg-white p-6 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
                    <h3 class="mb-4 border-b border-zinc-100 pb-3 text-sm font-semibold uppercase tracking-wide text-zinc-500 dark:border-zinc-800 dark:text-zinc-400">
                        Datos de la Visita</h3>
                    <dl class="grid grid-cols-1 gap-x-6 gap-y-3 sm:grid-cols-2">
                        <div>
                            <dt class="text-xs font-medium uppercase tracking-wide text-zinc-400">Lectura del Medidor
                            </dt>
                            <dd class="mt-0.5 text-sm font-medium text-zinc-900 dark:text-white">
                                {{ $reporte->lectura ?? '—' }}</dd>
                        </div>
                        @if ($reporte->numero_medidor)
                            <div>
                                <dt class="text-xs font-medium uppercase tracking-wide text-zinc-400">Número de Medidor
                                </dt>
                                <dd class="mt-0.5 text-sm font-medium text-zinc-900 dark:text-white">
                                    {{ $reporte->numero_medidor }}</dd>
                            </div>
                        @endif
                        @if ($reporte->tipoNotificacionAlerta)
                            <div>
                                <dt class="text-xs font-medium uppercase tracking-wide text-zinc-400">Notificación de
                                    Alerta</dt>
                                <dd class="mt-0.5 text-sm font-medium text-zinc-900 dark:text-white">
                                    {{ $reporte->tipoNotificacionAlerta->nombre }}</dd>
                            </div>
                        @endif
                        @if ($reporte->hay_fuga_gas || $reporte->excede_capacidad)
                            <div class="sm:col-span-2">
                                <dt class="text-xs font-medium uppercase tracking-wide text-zinc-400">Incidencias</dt>
                                <dd class="mt-1 flex flex-wrap gap-1">
                                    @if ($reporte->hay_fuga_gas)
                                        <flux:badge color="red" size="sm">Fuga de Gas</flux:badge>
                                    @endif
                                    @if ($reporte->excede_capacidad)
                                        <flux:badge color="orange" size="sm">Excede Capacidad</flux:badge>
                                    @endif
                                </dd>
                            </div>
                        @endif
                        @if (!empty($reporte->anomalia))
                            <div class="sm:col-span-2">
                                <dt class="text-xs font-medium uppercase tracking-wide text-zinc-400">Anomalías</dt>
                                <dd class="mt-1 flex flex-wrap gap-1">
                                    @foreach ($reporte->anomalia as $anomaliaId)
                                        @php $tipo = \App\Models\TipoAnomalia::find($anomaliaId) @endphp
                                        @if ($tipo)
                                            <flux:badge color="yellow" size="sm">{{ $tipo->nombre }}</flux:badge>
                                        @endif
                                    @endforeach
                                </dd>
                            </div>
                        @endif
                    </dl>
                </div>

                {{-- Clasificación Técnica --}}
                @if ($reporte->tipoImposibilidad || $reporte->tipoRegulador || $reporte->marcaMedidor || $reporte->marcaRegulador)
                    <div class="rounded-xl border border-zinc-200 bg-white p-6 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
                        <h3 class="mb-4 border-b border-zinc-100 pb-3 text-sm font-semibold uppercase tracking-wide text-zinc-500 dark:border-zinc-800 dark:text-zinc-400">
                            Clasificación Técnica</h3>
                        <dl class="grid grid-cols-1 gap-x-6 gap-y-3 sm:grid-cols-2">
                            @if ($reporte->tipoImposibilidad)
                                <div>
                                    <dt class="text-xs font-medium uppercase tracking-wide text-zinc-400">Tipo de
                                        Imposibilidad</dt>
                                    <dd class="mt-0.5 text-sm font-medium text-zinc-900 dark:text-white">
                                        {{ $reporte->tipoImposibilidad->nombre }}</dd>
                                </div>
                            @endif
                            @if ($reporte->tipoRegulador)
                                <div>
                                    <dt class="text-xs font-medium uppercase tracking-wide text-zinc-400">Tipo de
                                        Presión</dt>
                                    <dd class="mt-0.5 text-sm font-medium text-zinc-900 dark:text-white">
                                        {{ $reporte->tipoRegulador->nombre }}</dd>
                                </div>
                            @endif
                            @if ($reporte->marcaMedidor)
                                <div>
                                    <dt class="text-xs font-medium uppercase tracking-wide text-zinc-400">Marca del
                                        Medidor</dt>
                                    <dd class="mt-0.5 text-sm font-medium text-zinc-900 dark:text-white">
                                        {{ $reporte->marcaMedidor->nombre }}</dd>
                                </div>
                            @endif
                            @if ($reporte->marcaRegulador)
                                <div>
                                    <dt class="text-xs font-medium uppercase tracking-wide text-zinc-400">Descripción
                                        del Medidor</dt>
                                    <dd class="mt-0.5 text-sm font-medium text-zinc-900 dark:text-white">
                                        {{ $reporte->marcaRegulador->nombre }}</dd>
                                </div>
                            @endif
                        </dl>
                    </div>
                @endif

                {{-- ═══ INVESTIGACIÓN ═══ --}}
            @elseif($orden->tipo_servicio === \App\Enums\TipoServicio::Investigacion)
                <div class="rounded-xl border border-zinc-200 bg-white p-6 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
                    <h3 class="mb-4 border-b border-zinc-100 pb-3 text-sm font-semibold uppercase tracking-wide text-zinc-500 dark:border-zinc-800 dark:text-zinc-400">
                        Datos de la Investigación</h3>
                    <dl class="grid grid-cols-1 gap-x-6 gap-y-3 sm:grid-cols-2">
                        @if ($orden->tipo_investigacion)
                            <div>
                                <dt class="text-xs font-medium uppercase tracking-wide text-zinc-400">Tipo de
                                    Investigación</dt>
                               <dd class="mt-0.5">
                                    <flux:badge color="blue" size="m"> {{$orden->tipo_investigacion}}</flux:badge>
                                </dd>
                            </div>
                        @endif
                        <div>
                            <dt class="text-xs font-medium uppercase tracking-wide text-zinc-400">Convención</dt>
                            <dd class="mt-0.5 text-sm font-medium text-zinc-900 dark:text-white">
                                {{ $datosServicio['convencion'] ?? '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium uppercase tracking-wide text-zinc-400">Acompañamiento Técnico
                            </dt>
                            <dd class="mt-0.5 text-sm font-medium text-zinc-900 dark:text-white">
                                {{ $datosServicio['acompanamiento_tecnico'] ?? false ? 'Sí' : 'No' }}
                            </dd>
                        </div>
                        @if ($datosServicio['resultado'] ?? null)
                            <div class="sm:col-span-2">
                                <dt class="text-xs font-medium uppercase tracking-wide text-zinc-400">Resultado</dt>
                                <dd class="mt-0.5">
                                    <flux:badge color="blue" size="sm">{{ $datosServicio['resultado'] ?? '—' }}
                                    </flux:badge>
                                </dd>
                            </div>
                        @endif
                    </dl>
                </div>

                @if ($datosServicio['acompanamiento_tecnico'] ?? false)
                    <div class="rounded-xl border border-zinc-200 bg-white p-6 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
                        <h3 class="mb-4 border-b border-zinc-100 pb-3 text-sm font-semibold uppercase tracking-wide text-zinc-500 dark:border-zinc-800 dark:text-zinc-400">
                            Acompañante Técnico</h3>
                        <dl class="grid grid-cols-1 gap-x-6 gap-y-3 sm:grid-cols-2">
                            @if ($datosServicio['acompanante_nombre'] ?? null)
                                <div>
                                    <dt class="text-xs font-medium uppercase tracking-wide text-zinc-400">Nombre</dt>
                                    <dd class="mt-0.5 text-sm font-medium text-zinc-900 dark:text-white">
                                        {{ $datosServicio['acompanante_nombre'] ?? '—' }}</dd>
                                </div>
                            @endif
                            @if ($datosServicio['acompanante_identificacion'] ?? null)
                                <div>
                                    <dt class="text-xs font-medium uppercase tracking-wide text-zinc-400">Identificación
                                    </dt>
                                    <dd class="mt-0.5 text-sm font-medium text-zinc-900 dark:text-white">
                                        {{ $datosServicio['acompanante_identificacion'] ?? '—' }}</dd>
                                </div>
                            @endif
                            @if ($datosServicio['acompanante_cargo'] ?? null)
                                <div>
                                    <dt class="text-xs font-medium uppercase tracking-wide text-zinc-400">Cargo /
                                        Empresa</dt>
                                    <dd class="mt-0.5 text-sm font-medium text-zinc-900 dark:text-white">
                                        {{ $datosServicio['acompanante_cargo'] ?? '—' }}</dd>
                                </div>
                            @endif
                            @if ($datosServicio['acompanante_cuadrilla'] ?? null)
                                <div>
                                    <dt class="text-xs font-medium uppercase tracking-wide text-zinc-400">Código de
                                        Cuadrilla</dt>
                                    <dd class="mt-0.5 text-sm font-medium text-zinc-900 dark:text-white">
                                        {{ $datosServicio['acompanante_cuadrilla'] ?? '—' }}</dd>
                                </div>
                            @endif
                        </dl>
                    </div>
                @endif

                @if ($datosServicio['tipo_investigado'] ?? null)
                    <div class="rounded-xl border border-zinc-200 bg-white p-6 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
                        <h3
                            class="mb-4 border-b border-zinc-100 pb-3 text-sm font-semibold uppercase tracking-wide text-zinc-500 dark:border-zinc-800 dark:text-zinc-400">
                            {{ $datosServicio['tipo_investigado'] === 'persona' ? 'Persona Investigada' : 'Comercio Investigado' }}
                        </h3>
                        <dl class="grid grid-cols-1 gap-x-6 gap-y-3 sm:grid-cols-2">
                            @if ($datosServicio['tipo_investigado'] === 'persona')
                                @if ($datosServicio['nombre_investigado'] ?? null)
                                    <div>
                                        <dt class="text-xs font-medium uppercase tracking-wide text-zinc-400">Nombre
                                        </dt>
                                        <dd class="mt-0.5 text-sm font-medium text-zinc-900 dark:text-white">
                                            {{ $datosServicio['nombre_investigado'] ?? '—' }}</dd>
                                    </div>
                                @endif
                                @if ($datosServicio['identificacion'] ?? null)
                                    <div>
                                        <dt class="text-xs font-medium uppercase tracking-wide text-zinc-400">
                                            Identificación</dt>
                                        <dd class="mt-0.5 text-sm font-medium text-zinc-900 dark:text-white">
                                            {{ $datosServicio['identificacion'] ?? '—' }}</dd>
                                    </div>
                                @endif
                                @if ($datosServicio['descripcion_fisica'] ?? null)
                                    <div class="sm:col-span-2">
                                        <dt class="text-xs font-medium uppercase tracking-wide text-zinc-400">
                                            Descripción Física</dt>
                                        <dd
                                            class="mt-0.5 text-sm text-zinc-700 dark:text-zinc-300 whitespace-pre-line">
                                            {{ $datosServicio['descripcion_fisica'] ?? '—' }}</dd>
                                    </div>
                                @endif
                            @else
                                @if ($datosServicio['nombre_comercio_inv'] ?? null)
                                    <div>
                                        <dt class="text-xs font-medium uppercase tracking-wide text-zinc-400">Nombre
                                            del Comercio</dt>
                                        <dd class="mt-0.5 text-sm font-medium text-zinc-900 dark:text-white">
                                            {{ $datosServicio['nombre_comercio_inv'] ?? '—' }}</dd>
                                    </div>
                                @endif
                                @if ($datosServicio['tipo_comercio_inv'] ?? null)
                                    <div>
                                        <dt class="text-xs font-medium uppercase tracking-wide text-zinc-400">Tipo de
                                            Comercio</dt>
                                        <dd class="mt-0.5 text-sm font-medium text-zinc-900 dark:text-white">
                                            {{ $datosServicio['tipo_comercio_inv'] ?? '—' }}</dd>
                                    </div>
                                @endif
                            @endif
                        </dl>
                    </div>
                @endif

                {{-- ═══ GESTIÓN LEGAL ═══ --}}
            @elseif($orden->tipo_servicio === \App\Enums\TipoServicio::GestionLegal)
                <div class="rounded-xl border border-zinc-200 bg-white p-6 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
                    <h3 class="mb-4 border-b border-zinc-100 pb-3 text-sm font-semibold uppercase tracking-wide text-zinc-500 dark:border-zinc-800 dark:text-zinc-400">
                        Gestión Legal</h3>
                    <dl class="grid grid-cols-1 gap-x-6 gap-y-3 sm:grid-cols-2">
                        @if ($datosServicio['tipo_gestion_label'] ?? null)
                            <div class="sm:col-span-2">
                                <dt class="text-xs font-medium uppercase tracking-wide text-zinc-400">Tipo de Gestión</dt>
                                <dd class="mt-0.5">
                                    <flux:badge color="blue" size="sm">
                                        {{ $datosServicio['tipo_gestion_label'] ?? '—' }}</flux:badge>
                                </dd>
                            </div>
                        @endif
                        @if ($datosServicio['numero_noticia_criminal'] ?? null)
                            <div>
                                <dt class="text-xs font-medium uppercase tracking-wide text-zinc-400">N° Noticia
                                    Criminal</dt>
                                <dd class="mt-0.5 text-sm font-medium text-zinc-900 dark:text-white">
                                    {{ $datosServicio['numero_noticia_criminal'] ?? '—' }}</dd>
                            </div>
                        @endif
                        @if ($datosServicio['tipologia'] ?? null)
                            <div>
                                <dt class="text-xs font-medium uppercase tracking-wide text-zinc-400">Tipología</dt>
                                <dd class="mt-0.5 text-sm font-medium text-zinc-900 dark:text-white">
                                    {{ $datosServicio['tipologia'] ?? '—' }}</dd>
                            </div>
                        @endif
                        @if ($datosServicio['fecha_ejecucion'] ?? null)
                            <div>
                                <dt class="text-xs font-medium uppercase tracking-wide text-zinc-400">Fecha de
                                    Ejecución</dt>
                                <dd class="mt-0.5 text-sm font-medium text-zinc-900 dark:text-white">
                                    {{ \Illuminate\Support\Carbon::parse($datosServicio['fecha_ejecucion'])->format('d/m/Y') }}
                                </dd>
                            </div>
                        @endif
                        @if ($datosServicio['departamento'] ?? null)
                            <div>
                                <dt class="text-xs font-medium uppercase tracking-wide text-zinc-400">Departamento</dt>
                                <dd class="mt-0.5 text-sm font-medium text-zinc-900 dark:text-white">
                                    {{ $datosServicio['departamento'] ?? '—' }}</dd>
                            </div>
                        @endif
                        @if ($datosServicio['municipio'] ?? null)
                            <div>
                                <dt class="text-xs font-medium uppercase tracking-wide text-zinc-400">Municipio</dt>
                                <dd class="mt-0.5 text-sm font-medium text-zinc-900 dark:text-white">
                                    {{ $datosServicio['municipio'] ?? '—' }}</dd>
                            </div>
                        @endif
                        @if ($datosServicio['radio_objetivo'] ?? null)
                            <div class="sm:col-span-2">
                                <dt class="text-xs font-medium uppercase tracking-wide text-zinc-400">Radio del
                                    Objetivo</dt>
                                <dd class="mt-0.5 text-sm font-medium text-zinc-900 dark:text-white">
                                    {{ $datosServicio['radio_objetivo'] ?? '—' }}</dd>
                            </div>
                        @endif
                        @if ($datosServicio['resultado'] ?? null)
                            <div class="sm:col-span-2">
                                <dt class="text-xs font-medium uppercase tracking-wide text-zinc-400">Resultado</dt>
                                <dd class="mt-0.5">
                                    <flux:badge color="blue" size="sm">{{ $datosServicio['resultado'] ?? '—' }}
                                    </flux:badge>
                                </dd>
                            </div>
                        @endif
                    </dl>
                </div>

                {{-- ═══ VIGILANCIA ═══ --}}
            @elseif($orden->tipo_servicio === \App\Enums\TipoServicio::Vigilancia)
                <div class="rounded-xl border border-zinc-200 bg-white p-6 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
                    <h3 class="mb-4 border-b border-zinc-100 pb-3 text-sm font-semibold uppercase tracking-wide text-zinc-500 dark:border-zinc-800 dark:text-zinc-400">
                        Turno</h3>
                    <dl class="grid grid-cols-1 gap-x-6 gap-y-3 sm:grid-cols-3">
                        <div>
                            <dt class="text-xs font-medium uppercase tracking-wide text-zinc-400">Fecha</dt>
                            <dd class="mt-0.5 text-sm font-medium text-zinc-900 dark:text-white">
                                {{ ($datosServicio['fecha_turno'] ?? null) ? \Illuminate\Support\Carbon::parse($datosServicio['fecha_turno'])->format('d/m/Y') : '—' }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium uppercase tracking-wide text-zinc-400">Hora Inicio</dt>
                            <dd class="mt-0.5 text-sm font-medium text-zinc-900 dark:text-white">
                                {{ $datosServicio['hora_inicio'] ?? '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium uppercase tracking-wide text-zinc-400">Hora Fin</dt>
                            <dd class="mt-0.5 text-sm font-medium text-zinc-900 dark:text-white">
                                {{ $datosServicio['hora_fin'] ?? '—' }}</dd>
                        </div>
                    </dl>
                </div>

                <div class="rounded-xl border border-zinc-200 bg-white p-6 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
                    <h3 class="mb-4 border-b border-zinc-100 pb-3 text-sm font-semibold uppercase tracking-wide text-zinc-500 dark:border-zinc-800 dark:text-zinc-400">
                        Novedades</h3>
                    @if ($datosServicio['hay_novedad'] ?? false)
                        <div class="space-y-3">
                            <div class="flex gap-2">
                                <flux:badge color="yellow" size="sm">Con Novedades</flux:badge>
                                @if ($datosServicio['hay_reincidencia'] ?? false)
                                    <flux:badge color="red" size="sm">Reincidencia Detectada</flux:badge>
                                @endif
                            </div>
                            @if ($datosServicio['descripcion_novedad'] ?? null)
                                <p class="text-sm text-zinc-700 dark:text-zinc-300 whitespace-pre-line">
                                    {{ $datosServicio['descripcion_novedad'] ?? '—' }}</p>
                            @endif
                        </div>
                    @else
                        <p class="text-sm text-zinc-500 dark:text-zinc-400">Sin novedades durante el turno.</p>
                    @endif
                </div>

                @if ($datosServicio['resultado'] ?? null)
                    <div class="rounded-xl border border-zinc-200 bg-white p-6 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
                        <h3
                            class="mb-3 border-b border-zinc-100 pb-3 text-sm font-semibold uppercase tracking-wide text-zinc-500 dark:border-zinc-800 dark:text-zinc-400">
                            Resultado del Turno</h3>
                        <flux:badge color="blue" size="sm">{{ $datosServicio['resultado'] ?? '—' }}</flux:badge>
                    </div>
                @endif

                {{-- ═══ AUDITORÍA DE CAMPO ═══ --}}
            @elseif($orden->tipo_servicio === \App\Enums\TipoServicio::AuditoriaCampo)
                {{-- Subtipo --}}
                <div class="rounded-xl border border-zinc-200 bg-white p-6 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
                    <div class="grid grid-cols-2 gap-4">

                        <!-- Columna 1 -->
                        <div>
                            <h3 class="mb-1 text-xs font-semibold uppercase tracking-wide text-zinc-400">
                                Auditoría de Campo
                            </h3>
                            <p class="text-sm font-medium text-zinc-900 dark:text-white">
                                {{ $datosServicio['subtipo'] ?? '—' }}
                            </p>
                        </div>

                        <!-- Columna 2 -->
                        <div>
                            <dt class="text-xs font-medium uppercase text-zinc-400">Fecha y Hora de Atención</dt>
                            <dd class="mt-0.5 font-medium text-zinc-900 dark:text-white text-sm">
                                {{ $datosServicio['fecha_hora_atencion'] ?? '—' }}
                            </dd>
                        </div>

                    </div>
                </div>
                {{-- Sección 1: Información General --}}
                <div class="rounded-xl border border-zinc-200 bg-white p-6 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
                    <h3 class="mb-4 border-b border-zinc-100 pb-3 text-sm font-semibold uppercase tracking-wide text-zinc-500 dark:border-zinc-800 dark:text-zinc-400">1. Información General
                    </h3>
                    <dl class="grid grid-cols-2 gap-x-6 gap-y-3 text-sm sm:grid-cols-3">
                        <div>
                            <dt class="text-xs font-medium uppercase text-zinc-400">OT</dt>
                            <dd class="mt-0.5 font-medium text-zinc-900 dark:text-white">{{ $orden->numero_orden }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium uppercase text-zinc-400">Contrato</dt>
                            <dd class="mt-0.5 font-medium text-zinc-900 dark:text-white">{{ $orden->contrato ?? '—' }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium uppercase text-zinc-400">Usuario</dt>
                            <dd class="mt-0.5 font-medium text-zinc-900 dark:text-white">{{ $orden->cliente ?? '—' }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium uppercase text-zinc-400">Nombre del Técnico</dt>
                            <dd class="mt-0.5 font-medium text-zinc-900 dark:text-white">{{ $orden->tecnico ?? '—' }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium uppercase text-zinc-400">Dirección</dt>
                            <dd class="mt-0.5 font-medium text-zinc-900 dark:text-white">
                                {{ $orden->direccion ?? '—' }}</dd>
                        </div>
                        @if ($datosServicio['ciudad'] ?? null)
                            <div>
                                <dt class="text-xs font-medium uppercase text-zinc-400">Ciudad</dt>
                                <dd class="mt-0.5 font-medium text-zinc-900 dark:text-white">
                                    {{ $datosServicio['ciudad'] ?? '—' }}</dd>
                            </div>
                        @endif

                        @if ($datosServicio['comentario_usuario'] ?? null)
                            <div class="col-span-full">
                                <dt class="text-xs font-medium uppercase text-zinc-400">Solicitud del Usuario</dt>
                                <dd class="mt-0.5 text-zinc-700 dark:text-zinc-300">
                                    {{ $datosServicio['comentario_usuario'] ?? '—' }}</dd>
                            </div>
                        @endif
                        @if ($datosServicio['comentario_tecnico'] ?? null)
                            <div class="col-span-full">
                                <dt class="text-xs font-medium uppercase text-zinc-400">Comentario Técnico</dt>
                                <dd class="mt-0.5 text-zinc-700 dark:text-zinc-300">
                                    {{ $datosServicio['comentario_tecnico'] ?? '—' }}</dd>
                            </div>
                        @endif
                    </dl>
                </div>


                @if (($datosServicio['es_suspensiones'] ?? false) && ! empty($datosServicio['comparacion']['filas'] ?? []))
                    @include('livewire.coordinador.partials.comparacion-suspension', ['comparacion' => $datosServicio['comparacion'], 'resultado' => $datosServicio['resultado_comparacion'] ?? null])
                @endif

                @if (($datosServicio['es_suspensiones'] ?? false) && ($datosServicio['formato_nuevo'] ?? false))
                    @include('livewire.coordinador.partials.verificacion-campo', ['datosServicio' => $datosServicio, 'fotos' => $fotosVerificacion])
                @elseif ($datosServicio['es_suspensiones'] ?? false)
                    <div class="rounded-xl border border-zinc-200 bg-white p-6 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
                        <h3 class="mb-4 border-b border-zinc-100 pb-3 text-sm font-semibold uppercase tracking-wide text-zinc-500 dark:border-zinc-800 dark:text-zinc-400">Suspensión</h3>
                        <dl class="grid grid-cols-2 gap-x-6 gap-y-3 text-sm sm:grid-cols-3">
                            <div>
                                <dt class="text-xs font-medium uppercase text-zinc-400">Categoría</dt>
                                <dd class="mt-0.5 font-medium text-zinc-900 dark:text-white">{{ $datosServicio['categoria_campo'] ?? '—' }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs font-medium uppercase text-zinc-400">Suspensión ejecutada</dt>
                                <dd class="mt-0.5 font-medium text-zinc-900 dark:text-white">{{ ($datosServicio['suspension_ejecutada'] ?? false) ? 'Sí' : 'No' }}</dd>
                            </div>
                            @if ($datosServicio['suspension_ejecutada'] ?? false)
                            <div>
                                <dt class="text-xs font-medium uppercase text-zinc-400">Método de suspensión</dt>
                                <dd class="mt-0.5 font-medium text-zinc-900 dark:text-white">{{ $datosServicio['metodo_suspension'] ?? '—' }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs font-medium uppercase text-zinc-400">Serie sonda</dt>
                                <dd class="mt-0.5 font-medium text-zinc-900 dark:text-white">{{ $datosServicio['serie_sonda'] ?? '—' }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs font-medium uppercase text-zinc-400">Serie CAPS</dt>
                                <dd class="mt-0.5 font-medium text-zinc-900 dark:text-white">{{ $datosServicio['serie_caps'] ?? '—' }}</dd>
                            </div>
                            @else
                            <div>
                                <dt class="text-xs font-medium uppercase text-zinc-400">Motivo de no ejecución</dt>
                                <dd class="mt-0.5 font-medium text-zinc-900 dark:text-white">{{ $datosServicio['motivo_no_ejecucion'] ?? '—' }}</dd>
                            </div>
                            @endif
                        </dl>
                    </div>
                    <div x-data="{ open: false, src: '' }" @keydown.escape.window="open = false" class="rounded-xl border border-zinc-200 bg-white p-6 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
                        <h3 class="mb-4 border-b border-zinc-100 pb-3 text-sm font-semibold uppercase tracking-wide text-zinc-500 dark:border-zinc-800 dark:text-zinc-400">Fotos de Fachada ({{ count($fotosFachadaUrls) }} {{ count($fotosFachadaUrls) === 1 ? 'foto' : 'fotos' }})</h3>
                        @if (!empty($fotosFachadaUrls))
                            <div class="grid grid-cols-2 gap-3 sm:grid-cols-3">
                                @foreach ($fotosFachadaUrls as $url)
                                    <button type="button" @click="src = '{{ $url }}'; open = true"
                                        class="group relative block overflow-hidden rounded-xl border border-zinc-200 shadow-sm transition hover:shadow-md focus:outline-none focus:ring-2 focus:ring-blue-500 dark:border-zinc-700">
                                        <img src="{{ $url }}" alt="Foto de fachada"
                                            class="h-40 w-full object-cover transition duration-300 group-hover:scale-105">
                                    </button>
                                @endforeach
                            </div>
                        @else
                            <p class="text-sm text-zinc-400">Sin fotos.</p>
                        @endif

                        {{-- Lightbox --}}
                        <div x-show="open" x-transition.opacity @click.self="open = false"
                            class="fixed inset-0 z-50 flex items-center justify-center bg-black/80 p-4" style="display: none">
                            <div class="relative max-h-full max-w-4xl">
                                <button type="button" @click="open = false"
                                    class="absolute -right-3 -top-3 flex h-8 w-8 items-center justify-center rounded-full bg-white text-zinc-800 shadow-lg hover:bg-zinc-100">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                                    </svg>
                                </button>
                                <img :src="src" alt="Foto ampliada" class="max-h-[85vh] max-w-full rounded-lg object-contain shadow-2xl">
                            </div>
                        </div>
                    </div>
                    @if (! empty($datosServicio['anomalias_medidor']) || filled($datosServicio['condicion_sellos'] ?? null) || filled($datosServicio['elementos_rotos'] ?? null))
                    <div class="rounded-xl border border-zinc-200 bg-white p-6 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
                        <h3 class="mb-4 border-b border-zinc-100 pb-3 text-sm font-semibold uppercase tracking-wide text-zinc-500 dark:border-zinc-800 dark:text-zinc-400">{{ ($datosServicio['suspension_ejecutada'] ?? false) ? 'Estado del medidor' : 'Observaciones del medidor' }}</h3>
                        <dl class="grid grid-cols-2 gap-x-6 gap-y-3 text-sm sm:grid-cols-3">
                            <div>
                                <dt class="text-xs font-medium uppercase text-zinc-400">Anomalías</dt>
                                <dd class="mt-0.5 font-medium text-zinc-900 dark:text-white">
                                    @forelse ($datosServicio['anomalias_medidor'] ?? [] as $nombreAnomalia)
                                        <span class="mb-1 mr-1 inline-flex rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-semibold text-amber-800 dark:bg-amber-900/30 dark:text-amber-300">{{ $nombreAnomalia }}</span>
                                    @empty
                                        —
                                    @endforelse
                                </dd>
                            </div>
                            <div>
                                <dt class="text-xs font-medium uppercase text-zinc-400">Condición de sellos</dt>
                                <dd class="mt-0.5 font-medium text-zinc-900 dark:text-white">{{ $datosServicio['condicion_sellos'] ?? '—' }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs font-medium uppercase text-zinc-400">Elementos rotos</dt>
                                <dd class="mt-0.5 font-medium text-zinc-900 dark:text-white">{{ $datosServicio['elementos_rotos'] ?? '—' }}</dd>
                            </div>
                        </dl>
                    </div>
                    @endif
                    @if ($datosServicio['suspension_ejecutada'] ?? false)
                    <div class="rounded-xl border border-zinc-200 bg-white p-6 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
                        <h3 class="mb-4 border-b border-zinc-100 pb-3 text-sm font-semibold uppercase tracking-wide text-zinc-500 dark:border-zinc-800 dark:text-zinc-400">Lectura del medidor</h3>
                        <dl class="grid grid-cols-2 gap-x-6 gap-y-3 text-sm sm:grid-cols-3">
                            <div>
                                <dt class="text-xs font-medium uppercase text-zinc-400">Lectura registrada</dt>
                                <dd class="mt-0.5 font-medium text-zinc-900 dark:text-white">{{ $datosServicio['lectura_medidor'] ?? '—' }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs font-medium uppercase text-zinc-400">Lectura de referencia</dt>
                                <dd class="mt-0.5 font-medium text-zinc-900 dark:text-white">{{ $datosServicio['lectura_referencia'] ?? '—' }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs font-medium uppercase text-zinc-400">Verificación de lectura</dt>
                                <dd class="mt-0.5">
                                    @php $coincide = $datosServicio['lectura_coincide'] ?? null; @endphp
                                    @if ($coincide === true)
                                        <span class="inline-flex rounded-full bg-green-100 px-2.5 py-0.5 text-xs font-semibold text-green-800 dark:bg-green-900/30 dark:text-green-300">Coincide</span>
                                    @elseif ($coincide === false)
                                        <span class="inline-flex rounded-full bg-red-100 px-2.5 py-0.5 text-xs font-semibold text-red-800 dark:bg-red-900/30 dark:text-red-300">No coincide — revisar</span>
                                    @else
                                        <span class="inline-flex rounded-full bg-zinc-100 px-2.5 py-0.5 text-xs font-semibold text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300">Sin referencia</span>
                                    @endif
                                </dd>
                            </div>
                        </dl>
                    </div>
                    <div x-data="{ open: false, src: '' }" @keydown.escape.window="open = false" class="rounded-xl border border-zinc-200 bg-white p-6 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
                        <h3 class="mb-4 border-b border-zinc-100 pb-3 text-sm font-semibold uppercase tracking-wide text-zinc-500 dark:border-zinc-800 dark:text-zinc-400">Fotos del medidor ({{ count($fotosMedidorUrls) }} {{ count($fotosMedidorUrls) === 1 ? 'foto' : 'fotos' }})</h3>
                        @if (!empty($fotosMedidorUrls))
                            <div class="grid grid-cols-2 gap-3 sm:grid-cols-3">
                                @foreach ($fotosMedidorUrls as $url)
                                    <button type="button" @click="src = '{{ $url }}'; open = true"
                                        class="group relative block overflow-hidden rounded-xl border border-zinc-200 shadow-sm transition hover:shadow-md focus:outline-none focus:ring-2 focus:ring-blue-500 dark:border-zinc-700">
                                        <img src="{{ $url }}" alt="Foto del medidor"
                                            class="h-40 w-full object-cover transition duration-300 group-hover:scale-105">
                                    </button>
                                @endforeach
                            </div>
                        @else
                            <p class="text-sm text-zinc-400">Sin fotos.</p>
                        @endif

                        {{-- Lightbox --}}
                        <div x-show="open" x-transition.opacity @click.self="open = false"
                            class="fixed inset-0 z-50 flex items-center justify-center bg-black/80 p-4" style="display: none">
                            <div class="relative max-h-full max-w-4xl">
                                <button type="button" @click="open = false"
                                    class="absolute -right-3 -top-3 flex h-8 w-8 items-center justify-center rounded-full bg-white text-zinc-800 shadow-lg hover:bg-zinc-100">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                                    </svg>
                                </button>
                                <img :src="src" alt="Foto ampliada" class="max-h-[85vh] max-w-full rounded-lg object-contain shadow-2xl">
                            </div>
                        </div>
                    </div>
                    @if (!empty($fotosSuspensionUrls))
                    <div x-data="{ open: false, src: '' }" @keydown.escape.window="open = false" class="rounded-xl border border-zinc-200 bg-white p-6 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
                        <h3 class="mb-4 border-b border-zinc-100 pb-3 text-sm font-semibold uppercase tracking-wide text-zinc-500 dark:border-zinc-800 dark:text-zinc-400">Fotos de Suspensión ejecutada ({{ count($fotosSuspensionUrls) }} {{ count($fotosSuspensionUrls) === 1 ? 'foto' : 'fotos' }})</h3>
                        @if (!empty($fotosSuspensionUrls))
                            <div class="grid grid-cols-2 gap-3 sm:grid-cols-3">
                                @foreach ($fotosSuspensionUrls as $url)
                                    <button type="button" @click="src = '{{ $url }}'; open = true"
                                        class="group relative block overflow-hidden rounded-xl border border-zinc-200 shadow-sm transition hover:shadow-md focus:outline-none focus:ring-2 focus:ring-blue-500 dark:border-zinc-700">
                                        <img src="{{ $url }}" alt="Foto de suspensión"
                                            class="h-40 w-full object-cover transition duration-300 group-hover:scale-105">
                                    </button>
                                @endforeach
                            </div>
                        @else
                            <p class="text-sm text-zinc-400">Sin fotos.</p>
                        @endif

                        {{-- Lightbox --}}
                        <div x-show="open" x-transition.opacity @click.self="open = false"
                            class="fixed inset-0 z-50 flex items-center justify-center bg-black/80 p-4" style="display: none">
                            <div class="relative max-h-full max-w-4xl">
                                <button type="button" @click="open = false"
                                    class="absolute -right-3 -top-3 flex h-8 w-8 items-center justify-center rounded-full bg-white text-zinc-800 shadow-lg hover:bg-zinc-100">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                                    </svg>
                                </button>
                                <img :src="src" alt="Foto ampliada" class="max-h-[85vh] max-w-full rounded-lg object-contain shadow-2xl">
                            </div>
                        </div>
                    </div>
                    @endif
                    @else
                    <div class="rounded-xl border border-zinc-200 bg-white p-6 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
                        <h3 class="mb-4 border-b border-zinc-100 pb-3 text-sm font-semibold uppercase tracking-wide text-zinc-500 dark:border-zinc-800 dark:text-zinc-400">Justificación de no ejecución</h3>
                        <p class="whitespace-pre-line text-sm text-zinc-700 dark:text-zinc-300">{{ $datosServicio['justificacion_no_ejecucion'] ?? '—' }}</p>
                    </div>
                    <div x-data="{ open: false, src: '' }" @keydown.escape.window="open = false" class="rounded-xl border border-zinc-200 bg-white p-6 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
                        <h3 class="mb-4 border-b border-zinc-100 pb-3 text-sm font-semibold uppercase tracking-wide text-zinc-500 dark:border-zinc-800 dark:text-zinc-400">Evidencia de la causal ({{ count($fotosNoEjecucionUrls) }} {{ count($fotosNoEjecucionUrls) === 1 ? 'foto' : 'fotos' }})</h3>
                        @if (!empty($fotosNoEjecucionUrls))
                            <div class="grid grid-cols-2 gap-3 sm:grid-cols-3">
                                @foreach ($fotosNoEjecucionUrls as $url)
                                    <button type="button" @click="src = '{{ $url }}'; open = true"
                                        class="group relative block overflow-hidden rounded-xl border border-zinc-200 shadow-sm transition hover:shadow-md focus:outline-none focus:ring-2 focus:ring-blue-500 dark:border-zinc-700">
                                        <img src="{{ $url }}" alt="Evidencia de la causal"
                                            class="h-40 w-full object-cover transition duration-300 group-hover:scale-105">
                                    </button>
                                @endforeach
                            </div>
                        @else
                            <p class="text-sm text-zinc-400">Sin fotos.</p>
                        @endif

                        {{-- Lightbox --}}
                        <div x-show="open" x-transition.opacity @click.self="open = false"
                            class="fixed inset-0 z-50 flex items-center justify-center bg-black/80 p-4" style="display: none">
                            <div class="relative max-h-full max-w-4xl">
                                <button type="button" @click="open = false"
                                    class="absolute -right-3 -top-3 flex h-8 w-8 items-center justify-center rounded-full bg-white text-zinc-800 shadow-lg hover:bg-zinc-100">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                                    </svg>
                                </button>
                                <img :src="src" alt="Foto ampliada" class="max-h-[85vh] max-w-full rounded-lg object-contain shadow-2xl">
                            </div>
                        </div>
                    </div>
                    @endif
                @endif

                @unless ($datosServicio['es_suspensiones'] ?? false)
                {{-- Sección 2: Quién Atiende --}}
                <div class="rounded-xl border border-zinc-200 bg-white p-6 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
                    <h3 class="mb-4 border-b border-zinc-100 pb-3 text-sm font-semibold uppercase tracking-wide text-zinc-500 dark:border-zinc-800 dark:text-zinc-400">2. Quién Atendió la
                        Visita</h3>
                    <dl class="grid grid-cols-2 gap-x-6 gap-y-3 text-sm sm:grid-cols-3">
                        <div>
                            <dt class="text-xs font-medium uppercase text-zinc-400">Nombre</dt>
                            <dd class="mt-0.5 font-medium text-zinc-900 dark:text-white">
                                {{ $datosServicio['nombre_atiende'] ?? '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium uppercase text-zinc-400">Vínculo</dt>
                            <dd class="mt-0.5 font-medium text-zinc-900 dark:text-white">
                                {{ $datosServicio['vinculo_usuario'] ?? '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium uppercase text-zinc-400">Celular</dt>
                            <dd class="mt-0.5 font-medium text-zinc-900 dark:text-white">
                                {{ $datosServicio['celular_atiende'] ?? '—' }}</dd>
                        </div>
                    </dl>
                </div>

                {{-- Secciones 3–6: Validación, Hallazgos, Materiales, Trazabilidad --}}
                @endunless

                @unless (($datosServicio['es_medidores_digitales'] ?? false) || ($datosServicio['es_suspensiones'] ?? false))
                <div class="rounded-xl border border-zinc-200 bg-white p-6 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
                    <h3 class="mb-4 border-b border-zinc-100 pb-3 text-sm font-semibold uppercase tracking-wide text-zinc-500 dark:border-zinc-800 dark:text-zinc-400">3–6. Validación y
                        Hallazgos</h3>
                    <dl class="grid grid-cols-2 gap-x-6 gap-y-3 text-sm sm:grid-cols-3">
                        @php $yesno = fn($v) => $v ? 'Sí' : 'No'; @endphp
                        <div>
                            <dt class="text-xs font-medium uppercase text-zinc-400">Recibió visita</dt>
                            <dd class="mt-0.5 font-medium text-zinc-900 dark:text-white">
                                {{ $yesno($datosServicio['recibio_visita'] ?? null) }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium uppercase text-zinc-400">Se realizó revisión</dt>
                            <dd class="mt-0.5 font-medium text-zinc-900 dark:text-white">
                                {{ $yesno($datosServicio['se_realizo_revision'] ?? null) }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium uppercase text-zinc-400">Fecha ejecución</dt>
                            <dd class="mt-0.5 font-medium text-zinc-900 dark:text-white">
                                {{ $datosServicio['fecha_ejecucion'] ?? '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium uppercase text-zinc-400">Tiempo ejecución</dt>
                            <dd class="mt-0.5 font-medium text-zinc-900 dark:text-white">
                                {{ $datosServicio['tiempo_ejecucion'] ?? '—' }}</dd>
                        </div>
                        @if ($datosServicio['descripcion_trabajo'] ?? null)
                            <div class="col-span-full">
                                <dt class="text-xs font-medium uppercase text-zinc-400">Trabajo realizado</dt>
                                <dd class="mt-0.5 text-zinc-700 dark:text-zinc-300">
                                    {{ $datosServicio['descripcion_trabajo'] ?? '—' }}</dd>
                            </div>
                        @endif
                        <div>
                            <dt class="text-xs font-medium uppercase text-zinc-400">Fuga / falla detectada</dt>
                            <dd class="mt-0.5 font-medium text-zinc-900 dark:text-white">
                                {{ $yesno($datosServicio['se_detecto_fuga'] ?? null) }}{{ $datosServicio['ppm'] ?? null ? ' · PPM: ' . $datosServicio['ppm'] : '' }}{{ $datosServicio['vol_porcentaje'] ?? null ? ' · VOL%: ' . $datosServicio['vol_porcentaje'] : '' }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium uppercase text-zinc-400">Problema persiste</dt>
                            <dd class="mt-0.5 font-medium text-zinc-900 dark:text-white">
                                {{ $yesno($datosServicio['problema_persiste'] ?? null) }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium uppercase text-zinc-400">Evidencia reparación</dt>
                            <dd class="mt-0.5 font-medium text-zinc-900 dark:text-white">
                                {{ $yesno($datosServicio['evidencia_reparacion'] ?? null) }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium uppercase text-zinc-400">Servicio correcto</dt>
                            <dd class="mt-0.5 font-medium text-zinc-900 dark:text-white">
                                {{ $yesno($datosServicio['servicio_correcto'] ?? null) }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium uppercase text-zinc-400">Se usaron materiales</dt>
                            <dd class="mt-0.5 font-medium text-zinc-900 dark:text-white">
                                {{ $yesno($datosServicio['se_usaron_materiales'] ?? null) }}{{ $datosServicio['quien_suministro_materiales'] ?? null ? ' · ' . $datosServicio['quien_suministro_materiales'] : '' }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium uppercase text-zinc-400">Usuario asumió costo</dt>
                            <dd class="mt-0.5 font-medium text-zinc-900 dark:text-white">
                                {{ $yesno($datosServicio['usuario_asumio_costo'] ?? null) }}{{ $datosServicio['valor_pagado'] ?? null ? ' · $' . $datosServicio['valor_pagado'] . ' (' . ($datosServicio['medio_pago'] ?? '—') . ')' : '' }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium uppercase text-zinc-400">Entregó factura/IVT</dt>
                            <dd class="mt-0.5 font-medium text-zinc-900 dark:text-white">
                                {{ $yesno($datosServicio['entrego_factura'] ?? null) }}</dd>
                        </div>
                        @if ($datosServicio['tecnico_dejo_documento'] ?? null)
                            <div class="col-span-full">
                                <dt class="text-xs font-medium uppercase text-zinc-400">Documento dejado</dt>
                                <dd class="mt-0.5 text-zinc-700 dark:text-zinc-300">
                                    {{ $datosServicio['tecnico_dejo_documento'] ?? '—' }}</dd>
                            </div>
                        @endif
                        <div>
                            <dt class="text-xs font-medium uppercase text-zinc-400">Informaron que no estaba</dt>
                            <dd class="mt-0.5 font-medium text-zinc-900 dark:text-white">
                                {{ $yesno($datosServicio['informaron_no_estaba'] ?? null) }}</dd>
                        </div>
                    </dl>
                </div>
                @endunless

                {{-- Sección 3–6 (Medidores Digitales): Validación y Hallazgos --}}
                @if ($datosServicio['es_medidores_digitales'] ?? false)
                <div class="rounded-xl border border-zinc-200 bg-white p-6 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
                    <h3 class="mb-4 border-b border-zinc-100 pb-3 text-sm font-semibold uppercase tracking-wide text-zinc-500 dark:border-zinc-800 dark:text-zinc-400">3–6. Validación y
                        Hallazgos</h3>
                    <dl class="grid grid-cols-2 gap-x-6 gap-y-3 text-sm sm:grid-cols-3">
                        @php $yesno = fn($v) => $v ? 'Sí' : 'No'; @endphp
                        <div>
                            <dt class="text-xs font-medium uppercase text-zinc-400">Técnico que atendió</dt>
                            <dd class="mt-0.5 font-medium text-zinc-900 dark:text-white">
                                {{ $datosServicio['tecnico_atendio_medidor'] ?? '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium uppercase text-zinc-400">Número de medidor instalado</dt>
                            <dd class="mt-0.5 font-medium text-zinc-900 dark:text-white">
                                {{ $datosServicio['numero_medidor_instalado'] ?? '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium uppercase text-zinc-400">Resultado de la auditoría</dt>
                            <dd class="mt-0.5 font-medium text-zinc-900 dark:text-white">
                                {{ $datosServicio['resultado_medidor'] ?? '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium uppercase text-zinc-400">Informó gratuidad medidor/instalación</dt>
                            <dd class="mt-0.5 font-medium text-zinc-900 dark:text-white">
                                {{ $yesno($datosServicio['informo_gratuidad_medidor'] ?? null) }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium uppercase text-zinc-400">Solicitó, insinuó o recibió dinero</dt>
                            <dd class="mt-0.5 font-medium text-zinc-900 dark:text-white">
                                {{ $yesno($datosServicio['solicito_dinero_medidor'] ?? null) }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium uppercase text-zinc-400">Gestión conforme a procedimientos</dt>
                            <dd class="mt-0.5 font-medium text-zinc-900 dark:text-white">
                                {{ $yesno($datosServicio['gestion_conforme_medidor'] ?? null) }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium uppercase text-zinc-400">Requiere seguimiento</dt>
                            <dd class="mt-0.5 font-medium text-zinc-900 dark:text-white">
                                {{ $yesno($datosServicio['requiere_seguimiento_medidor'] ?? null) }}</dd>
                        </div>
                        @if ($datosServicio['hallazgos_medidor'] ?? null)
                            <div class="col-span-full">
                                <dt class="text-xs font-medium uppercase text-zinc-400">Hallazgos / observaciones</dt>
                                <dd class="mt-0.5 text-zinc-700 dark:text-zinc-300">
                                    {{ $datosServicio['hallazgos_medidor'] ?? '—' }}</dd>
                            </div>
                        @endif
                    </dl>
                </div>
                @endif

                @unless ($datosServicio['es_suspensiones'] ?? false)
                {{-- Sección 7: Autorización y Firmas --}}
                <div class="rounded-xl border border-zinc-200 bg-white p-6 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
                    <h3 class="mb-4 border-b border-zinc-100 pb-3 text-sm font-semibold uppercase tracking-wide text-zinc-500 dark:border-zinc-800 dark:text-zinc-400">7. Autorización y
                        Firmas</h3>
                    <p class="mb-4 text-sm"><span class="font-medium">Autoriza:</span>
                        {{ $datosServicio['autoriza'] ?? false ? 'SÍ' : 'NO' }}</p>
                    <div class="grid grid-cols-2 gap-6">
                        <div>
                            <p class="mb-1 text-xs font-medium uppercase text-zinc-400">Firma del Usuario</p>
                            @if ($datosServicio['firma_usuario'] ?? null)
                                <img src="{{ $datosServicio['firma_usuario'] ?? '—' }}" alt="Firma usuario"
                                    class="rounded border border-zinc-200 bg-white dark:border-zinc-600"
                                    style="max-height:120px;">
                            @else
                                <p class="text-sm text-zinc-400">Sin firma</p>
                            @endif
                            <p class="mt-1 text-xs text-zinc-500">Cédula:
                                {{ $datosServicio['cedula_usuario'] ?? '—' }}</p>
                        </div>
                        <div>
                            <p class="mb-1 text-xs font-medium uppercase text-zinc-400">Firma del Auditor</p>
                            @if ($datosServicio['firma_auditor'] ?? null)
                                <img src="{{ $datosServicio['firma_auditor'] ?? '—' }}" alt="Firma auditor"
                                    class="rounded border border-zinc-200 bg-white dark:border-zinc-600"
                                    style="max-height:120px;">
                            @else
                                <p class="text-sm text-zinc-400">Sin firma</p>
                            @endif
                            <p class="mt-1 text-xs text-zinc-500">Cédula:
                                {{ $datosServicio['cedula_auditor'] ?? '—' }}</p>
                        </div>
                    </div>
                </div>
                @endunless

                @if (!empty($evidenciasUrls))
                    @php
                        $evidenciasImgs = array_values(array_filter($evidenciasUrls, fn($evidencia) => $evidencia['es_imagen']));
                        $evidenciasDocs = array_values(array_filter($evidenciasUrls, fn($evidencia) => ! $evidencia['es_imagen']));
                    @endphp
                    <div x-data="{ open: false, src: '' }" @keydown.escape.window="open = false"
                        class="rounded-xl border border-zinc-200 bg-white p-6 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
                        <h3 class="mb-4 border-b border-zinc-100 pb-3 text-sm font-semibold uppercase tracking-wide text-zinc-500 dark:border-zinc-800 dark:text-zinc-400">
                            URLs de Evidencia / Documentos</h3>

                        @if (!empty($evidenciasImgs))
                            <div class="mb-4 grid grid-cols-2 gap-3 sm:grid-cols-3">
                                @foreach ($evidenciasImgs as $archivo)
                                    <button type="button" @click="src = '{{ $archivo['url'] }}'; open = true"
                                        class="group relative block overflow-hidden rounded-xl border border-zinc-200 shadow-sm transition hover:shadow-md focus:outline-none focus:ring-2 focus:ring-blue-500 dark:border-zinc-700">
                                        <img src="{{ $archivo['url'] }}" alt="{{ $archivo['nombre'] }}"
                                            class="h-40 w-full object-cover transition duration-300 group-hover:scale-105">
                                    </button>
                                @endforeach
                            </div>
                        @endif

                        @if (!empty($evidenciasDocs))
                            <ul class="space-y-2">
                                @foreach ($evidenciasDocs as $archivo)
                                    <li
                                        class="flex items-center gap-3 rounded-lg border border-zinc-200 bg-zinc-50 p-3 transition hover:bg-zinc-100 dark:border-zinc-700 dark:bg-zinc-800 dark:hover:bg-zinc-700/60">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6 shrink-0 text-zinc-400"
                                            fill="none" viewBox="0 0 24 24" stroke="currentColor"
                                            stroke-width="1.5">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 00-9-9z" />
                                        </svg>
                                        <div class="min-w-0 flex-1">
                                            <p class="truncate text-sm font-medium text-zinc-700 dark:text-zinc-300">
                                                {{ $archivo['nombre'] }}
                                            </p>
                                            @if ($archivo['extension'])
                                                <p class="text-xs uppercase tracking-wide text-zinc-400">
                                                    {{ $archivo['extension'] }}
                                                </p>
                                            @endif
                                        </div>
                                        <a href="{{ $archivo['url'] }}" target="_blank" rel="noopener"
                                            class="inline-flex items-center gap-1.5 rounded-md bg-blue-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-blue-700">
                                            Abrir
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                        @endif

                        <div x-show="open" x-transition.opacity @click.self="open = false"
                            class="fixed inset-0 z-50 flex items-center justify-center bg-black/80 p-4"
                            style="display: none">
                            <div class="relative max-h-full max-w-4xl">
                                <button type="button" @click="open = false"
                                    class="absolute -right-3 -top-3 flex h-8 w-8 items-center justify-center rounded-full bg-white text-zinc-800 shadow-lg hover:bg-zinc-100">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none"
                                        viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                        <path stroke-linecap="round" stroke-linejoin="round"
                                            d="M6 18L18 6M6 6l12 12" />
                                    </svg>
                                </button>
                                <img :src="src" alt="Evidencia ampliada"
                                    class="max-h-[85vh] max-w-full rounded-lg object-contain shadow-2xl">
                            </div>
                        </div>
                    </div>
                @endif

            @endif
            {{-- ═══ FIN secciones por servicio ═══ --}}

            {{-- ═══ Actividades ═══ --}}
            @if (!empty($reporte->actividades) && is_array($reporte->actividades))
                <div class="rounded-xl border border-zinc-200 bg-white p-6 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
                    <h3 class="mb-4 border-b border-zinc-100 pb-3 text-sm font-semibold uppercase tracking-wide text-zinc-500 dark:border-zinc-800 dark:text-zinc-400">
                        Actividades Realizadas</h3>
                    <ul class="space-y-4">
                        @foreach ($reporte->actividades as $actividad)
                            <li class="pb-4 border-b border-zinc-100 last:border-b-0 last:pb-0 dark:border-zinc-800">
                                @if (!empty($actividad['descripcion_orden']))
                                    <p
                                        class="mb-1 text-xs font-semibold uppercase tracking-wide text-zinc-400 dark:text-zinc-500">
                                        Actividad asignada</p>
                                    <p class="mb-2 text-sm text-zinc-500 dark:text-zinc-400">
                                        {{ $actividad['descripcion_orden'] ?? '' }}</p>
                                    <p
                                        class="mb-1 text-xs font-semibold uppercase tracking-wide text-zinc-400 dark:text-zinc-500">
                                        Respuesta del investigador</p>
                                @endif
                                <div class="flex items-start gap-3">
                                    <div
                                        class="flex h-5 w-5 items-center justify-center rounded-full bg-blue-500 text-white text-xs font-bold shrink-0 mt-0.5">
                                        ✓
                                    </div>
                                    <p class="text-sm text-zinc-900 dark:text-white wrap-break-word">
                                        {{ $actividad['actividades'] ?? '—' }}</p>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif

            {{-- ═══ Observaciones (todos los servicios) ═══ --}}
            @if ($reporte->observaciones)
                <div class="rounded-xl border border-zinc-200 bg-white p-6 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
                    <h3 class="mb-3 border-b border-zinc-100 pb-3 text-sm font-semibold uppercase tracking-wide text-zinc-500 dark:border-zinc-800 dark:text-zinc-400">
                        Observaciones</h3>
                    <p class="text-sm text-zinc-700 dark:text-zinc-300 whitespace-pre-line">
                        {{ $reporte->observaciones }}</p>
                </div>
            @endif

            {{-- ═══ Evidencias ═══ --}}

            @if (!empty($archivosUrls))
                    @php
                        $imgs = array_values(array_filter($archivosUrls, fn($a) => $a['es_imagen']));
                        $docs = array_values(array_filter($archivosUrls, fn($a) => !$a['es_imagen']));
                    @endphp
                    <div x-data="{ open: false, src: '' }" @keydown.escape.window="open = false"
                        class="rounded-xl border border-zinc-200 bg-white p-6 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
                        <h3
                            class="mb-4 border-b border-zinc-100 pb-3 text-sm font-semibold uppercase tracking-wide text-zinc-500 dark:border-zinc-800 dark:text-zinc-400">
                            Evidencias ({{ count($archivosUrls) }}
                            {{ count($archivosUrls) === 1 ? 'archivo' : 'archivos' }})</h3>

                        @if (!empty($imgs))
                            <div class="mb-4 grid grid-cols-2 gap-3 sm:grid-cols-3">
                                @foreach ($imgs as $archivo)
                                    <button type="button" @click="src = '{{ $archivo['url'] }}'; open = true"
                                        class="group relative block overflow-hidden rounded-xl border border-zinc-200 shadow-sm transition hover:shadow-md focus:outline-none focus:ring-2 focus:ring-blue-500 dark:border-zinc-700">
                                        <img src="{{ $archivo['url'] }}" alt="{{ $archivo['nombre'] }}"
                                            class="h-40 w-full object-cover transition duration-300 group-hover:scale-105">
                                    </button>
                                @endforeach
                            </div>
                        @endif

                        @if (!empty($docs))
                            <ul class="space-y-2">
                                @foreach ($docs as $archivo)
                                    <li
                                        class="flex items-center gap-3 rounded-lg border border-zinc-200 bg-zinc-50 p-3 transition hover:bg-zinc-100 dark:border-zinc-700 dark:bg-zinc-800 dark:hover:bg-zinc-700/60">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6 shrink-0 text-zinc-400"
                                            fill="none" viewBox="0 0 24 24" stroke="currentColor"
                                            stroke-width="1.5">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 00-9-9z" />
                                        </svg>
                                        <span
                                            class="flex-1 truncate text-sm text-zinc-700 dark:text-zinc-300">{{ $archivo['nombre'] }}</span>
                                        <a href="{{ $archivo['url'] }}" target="_blank" rel="noopener"
                                            class="inline-flex items-center gap-1.5 rounded-md bg-blue-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-blue-700">
                                            <svg xmlns="http://www.w3.org/2000/svg" class="h-3.5 w-3.5"
                                                fill="none" viewBox="0 0 24 24" stroke="currentColor"
                                                stroke-width="2">
                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                    d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" />
                                            </svg>
                                            Abrir
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                        @endif

                        {{-- Lightbox --}}
                        <div x-show="open" x-transition.opacity @click.self="open = false"
                            class="fixed inset-0 z-50 flex items-center justify-center bg-black/80 p-4"
                            style="display: none">
                            <div class="relative max-h-full max-w-4xl">
                                <button type="button" @click="open = false"
                                    class="absolute -right-3 -top-3 flex h-8 w-8 items-center justify-center rounded-full bg-white text-zinc-800 shadow-lg hover:bg-zinc-100">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none"
                                        viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                        <path stroke-linecap="round" stroke-linejoin="round"
                                            d="M6 18L18 6M6 6l12 12" />
                                    </svg>
                                </button>
                                <img :src="src" alt="Foto ampliada"
                                    class="max-h-[85vh] max-w-full rounded-lg object-contain shadow-2xl">
                            </div>
                        </div>
                    </div>
            @elseif (!empty($imagenUrls))
                <div x-data="{ open: false, src: '' }" @keydown.escape.window="open = false"
                    class="rounded-xl border border-zinc-200 bg-white p-6 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
                    <h3 class="mb-4 border-b border-zinc-100 pb-3 text-sm font-semibold uppercase tracking-wide text-zinc-500 dark:border-zinc-800 dark:text-zinc-400">
                        Evidencias ({{ count($imagenUrls) }} fotos)</h3>
                    <div class="grid grid-cols-2 gap-3 sm:grid-cols-3">
                        @foreach ($imagenUrls as $url)
                            <button type="button" @click="src = '{{ $url }}'; open = true"
                                class="group relative block overflow-hidden rounded-xl border border-zinc-200 shadow-sm transition hover:shadow-md focus:outline-none focus:ring-2 focus:ring-blue-500 dark:border-zinc-700">
                                <img src="{{ $url }}" alt="Evidencia"
                                    class="h-40 w-full object-cover transition duration-300 group-hover:scale-105">
                            </button>
                        @endforeach
                    </div>

                    {{-- Lightbox --}}
                    <div x-show="open" x-transition.opacity @click.self="open = false"
                        class="fixed inset-0 z-50 flex items-center justify-center bg-black/80 p-4"
                        style="display: none">
                        <div class="relative max-h-full max-w-4xl">
                            <button type="button" @click="open = false"
                                class="absolute -right-3 -top-3 flex h-8 w-8 items-center justify-center rounded-full bg-white text-zinc-800 shadow-lg hover:bg-zinc-100">
                                <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none"
                                    viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                                </svg>
                            </button>
                            <img :src="src" alt="Foto ampliada"
                                class="max-h-[85vh] max-w-full rounded-lg object-contain shadow-2xl">
                        </div>
                    </div>
                </div>
            @endif

            {{-- ═══ Resultado de la Auditoría (solo lectura, cuando existe) ═══ --}}
            @if ($reporte->auditoria)
                @php
                    $auditoriaAccent = match ($reporte->auditoria->estado) {
                        \App\Enums\EstadoAuditoria::Confirmado => 'border-l-green-500',
                        \App\Enums\EstadoAuditoria::Negativo => 'border-l-red-500',
                        default => 'border-l-amber-500',
                    };
                @endphp
                <div x-data="{ open: false, src: '' }" @keydown.escape.window="open = false"
                    class="rounded-xl border border-l-4 border-zinc-200 bg-white p-6 shadow-sm dark:border-zinc-700 dark:bg-zinc-900 {{ $auditoriaAccent }}">
                    <h3 class="mb-4 flex items-center gap-2 border-b border-zinc-100 pb-3 text-sm font-semibold uppercase tracking-wide text-zinc-500 dark:border-zinc-800 dark:text-zinc-400">
                        <x-heroicon-o-shield-check class="h-4 w-4" />
                        Resultado de la Auditoría</h3>
                    @if ($reporte->auditoria->estado === \App\Enums\EstadoAuditoria::PendienteAuditoria)
                        <flux:badge color="amber">Pendiente por auditar</flux:badge>
                    @else
                        <dl class="grid grid-cols-1 gap-x-6 gap-y-4 sm:grid-cols-2">
                            <div>
                                <dt class="text-xs font-medium uppercase tracking-wide text-zinc-400">Resultado</dt>
                                <dd class="mt-1">
                                    @if ($reporte->auditoria->estado === \App\Enums\EstadoAuditoria::Confirmado)
                                        <flux:badge color="green">Confirmado</flux:badge>
                                    @else
                                        <flux:badge color="red">Negativo</flux:badge>
                                    @endif
                                </dd>
                            </div>
                            <div>
                                <dt class="text-xs font-medium uppercase tracking-wide text-zinc-400">Fecha de Auditoría</dt>
                                <dd class="mt-0.5 text-sm text-zinc-900 dark:text-white">
                                    {{ $reporte->auditoria->fecha_auditoria?->format('d/m/Y H:i') ?? '—' }}
                                </dd>
                            </div>
                            @if ($reporte->auditoria->auditadoPor)
                                <div>
                                    <dt class="text-xs font-medium uppercase tracking-wide text-zinc-400">Auditado por</dt>
                                    <dd class="mt-0.5 text-sm text-zinc-900 dark:text-white">
                                        {{ $reporte->auditoria->auditadoPor->fullName() }}
                                    </dd>
                                </div>
                            @endif
                            @if ($reporte->auditoria->tipoAnomalia)
                                <div>
                                    <dt class="text-xs font-medium uppercase tracking-wide text-zinc-400">Tipo de Anomalía</dt>
                                    <dd class="mt-0.5 text-sm font-medium text-zinc-900 dark:text-white">
                                        {{ $reporte->auditoria->tipoAnomalia->nombre }}</dd>
                                </div>
                            @endif
                            @if ($reporte->auditoria->metros_cubicos_recuperados !== null)
                                <div>
                                    <dt class="text-xs font-medium uppercase tracking-wide text-zinc-400">Posibles M³ Recuperados</dt>
                                    <dd class="mt-0.5 text-sm font-medium text-zinc-900 dark:text-white">
                                        {{ $reporte->auditoria->metros_cubicos_recuperados }}</dd>
                                </div>
                            @else
                                <div>
                                    <dt class="text-xs font-medium uppercase tracking-wide text-zinc-400">M³ Recuperados</dt>
                                    <dd class="mt-1">
                                        <flux:modal.trigger name="agregar-metros-cubicos">
                                            <flux:button size="sm" variant="ghost" icon="plus-circle">Agregar M³ Recuperados</flux:button>
                                        </flux:modal.trigger>
                                    </dd>
                                </div>
                            @endif
                            @if ($reporte->auditoria->capacidad_instalada !== null)
                                <div>
                                    <dt class="text-xs font-medium uppercase tracking-wide text-zinc-400">Capacidad Instalada</dt>
                                    <dd class="mt-0.5 text-sm font-medium text-zinc-900 dark:text-white">
                                        {{ $reporte->auditoria->capacidad_instalada }}</dd>
                                </div>
                            @endif
                            @if ($reporte->auditoria->observaciones)
                                <div class="sm:col-span-2">
                                    <dt class="text-xs font-medium uppercase tracking-wide text-zinc-400">Observaciones</dt>
                                    <dd class="mt-0.5 whitespace-pre-line text-sm text-zinc-700 dark:text-zinc-300">
                                        {{ $reporte->auditoria->observaciones }}</dd>
                                </div>
                            @endif
                        </dl>

                        @if (!empty($auditoriaArchivosUrls))
                            @php
                                $auditoriaImgs = array_values(array_filter($auditoriaArchivosUrls, fn ($a) => $a['es_imagen']));
                                $auditoriaDocs = array_values(array_filter($auditoriaArchivosUrls, fn ($a) => ! $a['es_imagen']));
                            @endphp
                            <div class="mt-5 border-t border-zinc-100 pt-5 dark:border-zinc-800">
                                <h4 class="mb-3 text-xs font-medium uppercase tracking-wide text-zinc-400">
                                    Evidencias de la Auditoría ({{ count($auditoriaArchivosUrls) }}
                                    {{ count($auditoriaArchivosUrls) === 1 ? 'archivo' : 'archivos' }})</h4>

                                @if (!empty($auditoriaImgs))
                                    <div class="mb-4 grid grid-cols-2 gap-3 sm:grid-cols-3">
                                        @foreach ($auditoriaImgs as $archivo)
                                            <button type="button" @click="src = '{{ $archivo['url'] }}'; open = true"
                                                class="group relative block overflow-hidden rounded-xl border border-zinc-200 shadow-sm transition hover:shadow-md focus:outline-none focus:ring-2 focus:ring-blue-500 dark:border-zinc-700">
                                                <img src="{{ $archivo['url'] }}" alt="{{ $archivo['nombre'] }}"
                                                    class="h-40 w-full object-cover transition duration-300 group-hover:scale-105">
                                            </button>
                                        @endforeach
                                    </div>
                                @endif

                                @if (!empty($auditoriaDocs))
                                    <ul class="space-y-2">
                                        @foreach ($auditoriaDocs as $archivo)
                                            <li
                                                class="flex items-center gap-3 rounded-lg border border-zinc-200 bg-zinc-50 p-3 transition hover:bg-zinc-100 dark:border-zinc-700 dark:bg-zinc-800 dark:hover:bg-zinc-700/60">
                                                <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6 shrink-0 text-zinc-400"
                                                    fill="none" viewBox="0 0 24 24" stroke="currentColor"
                                                    stroke-width="1.5">
                                                    <path stroke-linecap="round" stroke-linejoin="round"
                                                        d="M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 00-9-9z" />
                                                </svg>
                                                <span
                                                    class="flex-1 truncate text-sm text-zinc-700 dark:text-zinc-300">{{ $archivo['nombre'] }}</span>
                                                <a href="{{ $archivo['url'] }}" target="_blank" rel="noopener"
                                                    class="inline-flex items-center gap-1.5 rounded-md bg-blue-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-blue-700">
                                                    Abrir
                                                </a>
                                            </li>
                                        @endforeach
                                    </ul>
                                @endif

                                {{-- Lightbox --}}
                                <div x-show="open" x-transition.opacity @click.self="open = false"
                                    class="fixed inset-0 z-50 flex items-center justify-center bg-black/80 p-4"
                                    style="display: none">
                                    <div class="relative max-h-full max-w-4xl">
                                        <button type="button" @click="open = false"
                                            class="absolute -right-3 -top-3 flex h-8 w-8 items-center justify-center rounded-full bg-white text-zinc-800 shadow-lg hover:bg-zinc-100">
                                            <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none"
                                                viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                    d="M6 18L18 6M6 6l12 12" />
                                            </svg>
                                        </button>
                                        <img :src="src" alt="Evidencia de auditoría ampliada"
                                            class="max-h-[85vh] max-w-full rounded-lg object-contain shadow-2xl">
                                    </div>
                                </div>
                            </div>
                        @endif
                    @endif
                </div>
            @endif

            {{-- ═══ Video ═══ --}}
            @if ($reporte->video)
                <div class="rounded-xl border border-zinc-200 bg-white p-6 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
                    <h3 class="mb-3 border-b border-zinc-100 pb-3 text-sm font-semibold uppercase tracking-wide text-zinc-500 dark:border-zinc-800 dark:text-zinc-400">
                        Video</h3>
                    <a href="{{ $reporte->video }}" target="_blank" rel="noopener"
                        class="inline-flex items-center gap-2 px-4 py-2 text-sm font-medium text-white transition-all bg-blue-600 rounded-lg shadow-sm hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2 dark:bg-blue-500 dark:hover:bg-blue-600 dark:focus:ring-offset-slate-900">
                        <svg class="w-4 h-4 text-white" fill="currentColor" viewBox="0 0 20 20"
                            xmlns="http://www.w3.org/2000/svg">
                            <path
                                d="M6.3 2.841A1.5 1.5 0 004 4.11v11.78a1.5 1.5 0 002.3 1.269l9.344-5.89a1.5 1.5 0 000-2.538L6.3 2.84z">
                            </path>
                        </svg>
                        Ver video
                    </a>
                </div>
            @endif

        </div>

        {{-- Columna lateral --}}
        <div class="space-y-6">

            {{-- ═══ Información de la Orden ═══ --}}
            @if ($orden->proceso || $orden->cliente || $orden->direccion || $orden->numero_noticia_criminal)
                <div class="rounded-xl border border-zinc-200 bg-white p-6 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
                    <h3 class="mb-4 border-b border-zinc-100 pb-3 text-sm font-semibold uppercase tracking-wide text-zinc-500 dark:border-zinc-800 dark:text-zinc-400">
                        Orden
                    </h3>
                    <dl class="space-y-2">
                        @if ($orden->proceso)
                            <div>
                                <dt class="text-xs font-medium uppercase tracking-wide text-zinc-400">Proceso</dt>
                                <dd class="mt-0.5 text-sm font-medium text-zinc-900 dark:text-white">
                                    {{ $orden->proceso->nombre }}
                                </dd>
                            </div>
                        @endif
                        @if ($orden->cliente)
                            <div>
                                <dt class="text-xs font-medium uppercase tracking-wide text-zinc-400">Cliente /
                                    Referencia
                                </dt>
                                <dd class="mt-0.5 text-sm font-medium text-zinc-900 dark:text-white">
                                    {{ $orden->cliente }}
                                </dd>
                            </div>
                        @endif
                        @if ($orden->direccion)
                            <div>
                                <dt class="text-xs font-medium uppercase tracking-wide text-zinc-400">Dirección</dt>
                                <dd class="mt-0.5 text-sm text-zinc-900 dark:text-white">{{ $orden->direccion }}</dd>
                            </div>
                        @endif
                        @if ($orden->numero_noticia_criminal)
                            <div>
                                <dt class="text-xs font-medium uppercase tracking-wide text-zinc-400">N° Noticia
                                    Criminal
                                </dt>
                                <dd class="mt-0.5 text-sm font-medium text-zinc-900 dark:text-white">
                                    {{ $orden->numero_noticia_criminal }}</dd>
                            </div>
                        @endif
                    </dl>
                </div>
            @endif


            {{-- ═══ Investigador ═══ --}}
            <div class="rounded-xl border border-zinc-200 bg-white p-6 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
                <h3 class="mb-4 border-b border-zinc-100 pb-3 text-sm font-semibold uppercase tracking-wide text-zinc-500 dark:border-zinc-800 dark:text-zinc-400">
                    Investigador
                </h3>
                <dl class="space-y-2">
                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wide text-zinc-400">Nombre</dt>
                        <dd class="mt-0.5 text-sm font-medium text-zinc-900 dark:text-white">
                            {{ $responsable ? "{$responsable->nombres} {$responsable->apellidos}" : '—' }}
                        </dd>
                    </div>
                    @if ($responsable?->celular)
                        <div>
                            <dt class="text-xs font-medium uppercase tracking-wide text-zinc-400">Teléfono</dt>
                            <dd class="mt-0.5 text-sm text-zinc-900 dark:text-white">{{ $responsable->celular }}</dd>
                        </div>
                    @endif
                </dl>
            </div>
               {{-- Fechas --}}
            <div class="rounded-xl border border-zinc-200 bg-white p-6 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
                <h3 class="mb-4 border-b border-zinc-100 pb-3 text-sm font-semibold uppercase tracking-wide text-zinc-500 dark:border-zinc-800 dark:text-zinc-400">Fechas
                </h3>
                <dl class="space-y-3">
                    <div>
                        <dt class="text-xs font-medium text-zinc-400 uppercase tracking-wide">Asignación</dt>
                        <dd class="mt-0.5 text-sm text-zinc-900 dark:text-white">
                            {{ $orden->fecha_asignacion?->format('d/m/Y H:i') ?? '—' }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs font-medium text-zinc-400 uppercase tracking-wide">Fecha Límite</dt>
                        <dd
                            class="mt-0.5 text-sm font-semibold {{ $orden->fecha_limite && $orden->fecha_limite->isPast() && $orden->estado->value !== 'completada' ? 'text-red-600' : 'text-zinc-900 dark:text-white' }}">
                            {{ $orden->fecha_limite?->format('d/m/Y H:i') ?? '—' }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs font-medium text-zinc-400 uppercase tracking-wide">Completado</dt>
                        <dd class="mt-0.5 text-sm text-zinc-900 dark:text-white">
                            {{ $orden->fecha_completado?->format('d/m/Y H:i') ?? '—' }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs font-medium text-zinc-400 uppercase tracking-wide">Fecha de Entrega</dt>
                        @if ($orden->fecha_entrega)
                            <dd class="mt-0.5 text-sm text-zinc-900 dark:text-white">
                                {{ $orden->fecha_entrega->format('d/m/Y H:i') }}
                            </dd>
                        @else
                            <dd class="mt-1">
                                <flux:modal.trigger name="agregar-fecha-entrega">
                                    <flux:button size="sm" variant="ghost" icon="plus-circle">Agregar Fecha de Entrega</flux:button>
                                </flux:modal.trigger>
                            </dd>
                        @endif
                    </div>
                </dl>
            </div>


            {{-- ═══ Ubicación GPS ═══ --}}
            @if ($reporte->ubicacion?->latitud && $reporte->ubicacion?->longitud)
                <div class="rounded-xl border border-zinc-200 bg-white p-6 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
                    <h3 class="mb-3 border-b border-zinc-100 pb-3 text-sm font-semibold uppercase tracking-wide text-zinc-500 dark:border-zinc-800 dark:text-zinc-400">
                        Ubicación GPS</h3>
                    <p class="text-xs text-zinc-500 dark:text-zinc-400">
                        {{ number_format((float) $reporte->ubicacion->latitud, 6) }},
                        {{ number_format((float) $reporte->ubicacion->longitud, 6) }}
                    </p>
                    <a href="https://www.google.com/maps?q={{ $reporte->ubicacion->latitud }},{{ $reporte->ubicacion->longitud }}"
                        target="_blank" rel="noopener"
                        class="mt-2 inline-flex items-center gap-1 text-sm text-blue-600 underline hover:text-blue-800 dark:text-blue-400">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24"
                            stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" />
                            <path stroke-linecap="round" stroke-linejoin="round"
                                d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" />
                        </svg>
                        Ver en Google Maps
                    </a>
                </div>
            @endif

            {{-- ═══ Conclusión del coordinador ═══ --}}
            @if ($reporte->conclusion)
                <div
                    class="rounded-xl border border-l-4 border-green-200 border-l-green-500 bg-green-50 p-6 shadow-sm dark:border-green-800 dark:bg-green-950">
                    <h3
                        class="mb-2 flex items-center gap-2 text-sm font-semibold uppercase tracking-wide text-green-700 dark:text-green-400">
                        <x-heroicon-o-check-badge class="h-4 w-4" />
                        Conclusión</h3>
                    <p class="text-sm text-zinc-900 dark:text-white">{{ $reporte->conclusion }}</p>
                </div>
            @endif

            {{-- ═══ Decisión: Vigilancia rechaza/edita por turno individual; el resto decide una vez por orden ═══ --}}
            @if (
                $orden->tipo_servicio === \App\Enums\TipoServicio::Vigilancia &&
                    in_array($orden->estado, [\App\Enums\EstadoOrden::EnProgreso, \App\Enums\EstadoOrden::EnRevision], true))
                <div class="rounded-xl border border-zinc-200 bg-white p-6 shadow-sm dark:border-zinc-700 dark:bg-zinc-900"
                    x-data="{ rechazo: @entangle('mostrarFormRechazo') }">
                    <h3 class="mb-4 border-b border-zinc-100 pb-3 text-sm font-semibold uppercase tracking-wide text-zinc-500 dark:border-zinc-800 dark:text-zinc-400">
                        Decisión del Turno</h3>

                    @if ($reporte->requiere_correccion)
                        <div
                            class="rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-700 dark:border-amber-800 dark:bg-amber-900/20 dark:text-amber-300">
                            Este turno fue marcado para corrección. El investigador podrá editarlo sin afectar el
                            resto de la orden.
                        </div>
                    @else
                        <div x-show="!rechazo" class="flex flex-col gap-3">
                            <flux:button variant="danger" icon="x-circle" class="w-full justify-center"
                                @click="rechazo = true">
                                Rechazar este Turno
                            </flux:button>
                        </div>

                        <div x-show="rechazo" x-cloak>
                            <p class="mb-3 text-sm text-zinc-600 dark:text-zinc-400">
                                Indica el motivo del rechazo. Solo este turno quedará marcado para corrección; el
                                resto de la orden no se ve afectado y el investigador puede seguir agregando turnos.
                            </p>
                            <textarea wire:model="comentarios" rows="4"
                                placeholder="Describe el motivo del rechazo..."
                                class="w-full rounded-lg border border-zinc-300 px-3 py-2 text-sm text-zinc-900 placeholder-zinc-400 focus:border-blue-500 focus:outline-none focus:ring-1 focus:ring-blue-500 dark:border-zinc-600 dark:bg-zinc-800 dark:text-white dark:placeholder-zinc-500"></textarea>
                            @error('comentarios')
                                <p class="mt-1 text-xs text-red-600 dark:text-red-400">{{ $message }}</p>
                            @enderror
                            <div class="mt-3 flex gap-2">
                                <flux:button variant="danger" class="flex-1" wire:click="rechazar"
                                    wire:loading.attr="disabled">
                                    <span wire:loading.remove wire:target="rechazar">Confirmar Rechazo</span>
                                    <span wire:loading wire:target="rechazar">Enviando...</span>
                                </flux:button>
                                <flux:button variant="ghost" @click="rechazo = false; $wire.set('comentarios', '')">
                                    Cancelar
                                </flux:button>
                            </div>
                        </div>
                    @endif
                </div>
            @elseif (
                $orden->estado === \App\Enums\EstadoOrden::EnRevision &&
                    $orden->tipo_servicio !== \App\Enums\TipoServicio::Vigilancia)
                <div class="rounded-xl border border-zinc-200 bg-white p-6 shadow-sm dark:border-zinc-700 dark:bg-zinc-900"
                    x-data="{ rechazo: @entangle('mostrarFormRechazo'), conclusion: false }">
                    <h3 class="mb-4 border-b border-zinc-100 pb-3 text-sm font-semibold uppercase tracking-wide text-zinc-500 dark:border-zinc-800 dark:text-zinc-400">
                        Decisión</h3>

                    <div x-show="!rechazo && !conclusion" class="flex flex-col items-stretch gap-3">
                        <button type="button" @click="conclusion = true"
                            class="flex w-full items-center justify-center gap-2 rounded-lg bg-green-600 px-4 py-2 text-sm font-semibold text-white hover:bg-green-700 dark:bg-green-700 dark:hover:bg-green-600">
                            <x-heroicon-o-check-circle class="h-5 w-5" />
                            Marcar como Completada
                        </button>

                        <flux:button variant="danger" icon="x-circle" class="w-full justify-center"
                            @click="rechazo = true">
                            Rechazar Reporte
                        </flux:button>
                    </div>

                    <div x-show="conclusion" x-cloak>
                        <p class="mb-3 text-sm text-zinc-600 dark:text-zinc-400">
                            Escribe la conclusión de la orden. Quedará registrada en el reporte.
                        </p>

                        <!-- Nuevo Campo de Resultado -->
                        <div class="mb-3">
                            <label for="resultado"
                                class="block mb-1 text-xs font-medium text-zinc-500 dark:text-zinc-400">
                                Resultado del Reporte
                            </label>
                            <select wire:model="resultado" id="resultado"
                                class="w-full rounded-lg border border-zinc-300 px-3 py-2 text-sm text-zinc-900 focus:border-blue-500 focus:outline-none focus:ring-1 focus:ring-blue-500 dark:border-zinc-600 dark:bg-zinc-800 dark:text-white">
                                <option value="">Selecciona un resultado...</option>
                                <option value="positivo">Positivo</option>
                                <option value="negativo">Negativo</option>
                                <option value="no_concluyente">No concluyente (no se pudo verificar)</option>
                            </select>
                            @error('resultado')
                                <p class="mt-1 text-xs text-red-600 dark:text-red-400">{{ $message }}</p>
                            @enderror
                        </div>

                        <textarea wire:model="conclusion" rows="4" placeholder="Escribe la conclusión del reporte..."
                            class="w-full rounded-lg border border-zinc-300 px-3 py-2 text-sm text-zinc-900 placeholder-zinc-400 focus:border-blue-500 focus:outline-none focus:ring-1 focus:ring-blue-500 dark:border-zinc-600 dark:bg-zinc-800 dark:text-white dark:placeholder-zinc-500"></textarea>

                        @error('conclusion')
                            <p class="mt-1 text-xs text-red-600 dark:text-red-400">{{ $message }}</p>
                        @enderror

                        <!-- Botones -->
                        <div class="mt-3 flex gap-2">
                            <button type="button" wire:click="completar" wire:loading.attr="disabled"
                                class="flex flex-1 items-center justify-center rounded-lg bg-green-600 px-4 py-2 text-sm font-semibold text-white hover:bg-green-700 disabled:opacity-60 dark:bg-green-700 dark:hover:bg-green-600">
                                <span wire:loading.remove wire:target="completar">Confirmar Completar</span>
                                <span wire:loading wire:target="completar">Guardando...</span>
                            </button>
                            <flux:button variant="ghost"
                                @click="conclusion = false; $wire.set('conclusion', ''); $wire.set('resultado', '')">
                                Cancelar
                            </flux:button>
                        </div>
                    </div>

                    <div x-show="rechazo" x-cloak>
                        <p class="mb-3 text-sm text-zinc-600 dark:text-zinc-400">
                            Indica el motivo del rechazo. El investigador lo verá al editar el reporte.
                        </p>
                        <textarea wire:model="comentarios" rows="4" placeholder="Describe el motivo del rechazo..."
                            class="w-full rounded-lg border border-zinc-300 px-3 py-2 text-sm text-zinc-900 placeholder-zinc-400 focus:border-blue-500 focus:outline-none focus:ring-1 focus:ring-blue-500 dark:border-zinc-600 dark:bg-zinc-800 dark:text-white dark:placeholder-zinc-500"></textarea>
                        @error('comentarios')
                            <p class="mt-1 text-xs text-red-600 dark:text-red-400">{{ $message }}</p>
                        @enderror
                        <div class="mt-3 flex gap-2">
                            <flux:button variant="danger" class="flex-1" wire:click="rechazar"
                                wire:loading.attr="disabled">
                                <span wire:loading.remove wire:target="rechazar">Confirmar Rechazo</span>
                                <span wire:loading wire:target="rechazar">Enviando...</span>
                            </flux:button>
                            <flux:button variant="ghost" @click="rechazo = false; $wire.set('comentarios', '')">
                                Cancelar
                            </flux:button>
                        </div>
                    </div>
                </div>
            @endif

        </div>
    </div>

    <x-filament-actions::modals />

    {{-- Modal: Agregar Metros Cúbicos Recuperados --}}
    <flux:modal name="agregar-metros-cubicos" class="w-full max-w-sm">
        <div class="space-y-5">
            <flux:heading size="lg">Completar M³ Recuperados</flux:heading>
            <form wire:submit="guardarMetrosCubicosRecuperados" class="space-y-4">
                <flux:input type="number" step="any" wire:model="metrosCubicosRecuperados"
                    label="Metros Cúbicos Recuperados" />
                <div class="flex justify-end gap-2">
                    <flux:modal.close>
                        <flux:button variant="ghost">Cancelar</flux:button>
                    </flux:modal.close>
                    <flux:button type="submit" variant="primary" wire:loading.attr="disabled">
                        <span wire:loading.remove wire:target="guardarMetrosCubicosRecuperados">Guardar</span>
                        <span wire:loading wire:target="guardarMetrosCubicosRecuperados">Guardando...</span>
                    </flux:button>
                </div>
            </form>
        </div>
    </flux:modal>

    {{-- Modal: Agregar Fecha de Entrega --}}
    <flux:modal name="agregar-fecha-entrega" class="w-full max-w-sm">
        <div class="space-y-5">
            <flux:heading size="lg">Registrar Fecha de Entrega</flux:heading>
            <form wire:submit="guardarFechaEntrega" class="space-y-4">
                <flux:input type="datetime-local" wire:model="fechaEntrega" label="Fecha de Entrega" />
                <div class="flex justify-end gap-2">
                    <flux:modal.close>
                        <flux:button variant="ghost">Cancelar</flux:button>
                    </flux:modal.close>
                    <flux:button type="submit" variant="primary" wire:loading.attr="disabled">
                        <span wire:loading.remove wire:target="guardarFechaEntrega">Guardar</span>
                        <span wire:loading wire:target="guardarFechaEntrega">Guardando...</span>
                    </flux:button>
                </div>
            </form>
        </div>
    </flux:modal>
</div>
