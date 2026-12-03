<div class="space-y-4 sm:space-y-6">

    {{-- Header --}}
    <div class="flex items-center justify-between">
        <div>
            <flux:heading size="xl">Orden: {{ $orden->numero_orden }}</flux:heading>
            <flux:text class="mt-1 text-sm">Creada el {{ $orden->created_at->format('d/m/Y') }}</flux:text>
        </div>
        <flux:button href="{{ route('tecnico.mis-ordenes') }}" icon="arrow-left" variant="ghost" wire:navigate>
            Volver
        </flux:button>
    </div>

    <div class="grid grid-cols-1 gap-4 sm:gap-6 lg:grid-cols-3">

        {{-- Columna principal --}}
        <div class="space-y-4 sm:space-y-6 lg:col-span-2">

            {{-- Para ubicar el predio: foto de fachada (solo auditoría de suspensiones) y mapa (punto de la visita o del contrato en el GIS) --}}
            @if ($conFachada || $punto)
                <div class="rounded-lg border border-zinc-200 bg-white p-4 sm:p-5 dark:border-zinc-700 dark:bg-zinc-900" data-test="referencia-del-predio">
                    <h3 class="mb-4 text-sm font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400">Ubicación del predio</h3>
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        @if ($conFachada)
                            <figure>
                                <img src="{{ route('tecnico.ordenes.referencia.fachada', $orden) }}" alt="Fachada del predio" loading="lazy"
                                    class="aspect-4/3 w-full rounded-lg border border-zinc-200 bg-zinc-100 object-cover dark:border-zinc-700 dark:bg-zinc-800">
                                <figcaption class="mt-1 text-xs text-zinc-500">Fachada, foto del técnico</figcaption>
                            </figure>
                        @elseif ($orden->surveyRegistro?->adjuntos()->where('campo', 'foto_fachada')->exists())
                            <div class="flex w-full items-center justify-center rounded-lg border border-dashed sm:aspect-4/3 border-zinc-300 p-4 text-center text-xs text-zinc-500 dark:border-zinc-600" data-test="fachada-sin-verificar">
                                La foto de fachada aún no está verificada.
                            </div>
                        @endif
                        @if ($punto)
                            <figure>
                                <img src="{{ route('tecnico.ordenes.referencia.mapa', $orden) }}" alt="Mapa del lugar" loading="lazy"
                                    class="aspect-4/3 w-full rounded-lg border border-zinc-200 bg-zinc-100 object-cover dark:border-zinc-700 dark:bg-zinc-800">
                                <figcaption class="mt-1 text-xs text-zinc-500">{{ $punto['origen'] === 'gis' ? 'Mapa: el punto rojo marca el predio según el GIS' : 'Mapa: el punto rojo marca el lugar de la visita' }}</figcaption>
                                <flux:button
                                    href="https://www.google.com/maps/search/?api=1&query={{ $punto['latitud'] }},{{ $punto['longitud'] }}"
                                    target="_blank" rel="noopener noreferrer" icon="map-pin" variant="primary" size="sm"
                                    class="mt-3 w-full sm:w-auto" data-test="abrir-google-maps">
                                    Cómo llegar
                                </flux:button>
                            </figure>
                        @endif
                    </div>
                </div>
            @endif

            {{-- Datos del punto de servicio --}}
            @if (
                $orden->contrato ||
                    $orden->cliente ||
                    $orden->direccion ||
                    $orden->barrio ||
                    $orden->medidor ||
                    $orden->tipo_medidor ||
                    $orden->ciclo)
                <div class="rounded-lg border border-zinc-200 bg-white p-4 sm:p-5 dark:border-zinc-700 dark:bg-zinc-900">
                    <h3 class="mb-4 text-sm font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400">
                        Datos del Punto de Servicio</h3>
                    <dl class="grid grid-cols-2 gap-x-4 gap-y-3 sm:gap-x-6" data-test="datos-punto-servicio">

                        @if ($orden->contrato)
                            <div>
                                <dt class="text-xs font-medium text-zinc-400 uppercase tracking-wide">Contrato</dt>
                                <dd class="mt-0.5 text-sm font-medium text-zinc-900 dark:text-white">
                                    {{ $orden->contrato }}</dd>
                            </div>
                        @endif

                        @if ($orden->cliente)
                            <div class="col-span-2 sm:col-span-1">
                                <dt class="text-xs font-medium text-zinc-400 uppercase tracking-wide">Cliente</dt>
                                <dd class="mt-0.5 text-sm font-medium text-zinc-900 dark:text-white">
                                    {{ $orden->cliente }}
                                </dd>
                            </div>
                        @endif

                        @if ($orden->direccion)
                            <div class="col-span-2 sm:col-span-1">
                                <dt class="text-xs font-medium text-zinc-400 uppercase tracking-wide">Dirección</dt>
                                <dd class="mt-0.5 text-sm font-medium text-zinc-900 dark:text-white">
                                    {{ $orden->direccion }}
                                </dd>
                            </div>
                        @endif

                        @if ($orden->barrio)
                            <div>
                                <dt class="text-xs font-medium text-zinc-400 uppercase tracking-wide">Barrio</dt>
                                <dd class="mt-0.5 text-sm font-medium text-zinc-900 dark:text-white">
                                    {{ $orden->barrio }}
                                </dd>
                            </div>
                        @endif

                        @if ($orden->medidor)
                            <div>
                                <dt class="text-xs font-medium text-zinc-400 uppercase tracking-wide">N° Medidor</dt>
                                <dd class="mt-0.5 text-sm font-medium text-zinc-900 dark:text-white">
                                    {{ $orden->medidor }}
                                </dd>
                            </div>
                        @endif

                        @if ($orden->tipo_medidor)
                            <div>
                                <dt class="text-xs font-medium text-zinc-400 uppercase tracking-wide">Tipo de Medidor
                                </dt>
                                <dd class="mt-0.5 text-sm font-medium text-zinc-900 dark:text-white">
                                    {{ $orden->tipo_medidor }}</dd>
                            </div>
                        @endif

                        @if ($orden->ciclo)
                            <div class="col-span-2">
                                <dt class="text-xs font-medium text-zinc-400 uppercase tracking-wide">Ciclo</dt>
                                <dd class="mt-0.5 text-sm font-medium text-zinc-900 dark:text-white">{{ $orden->ciclo }}
                                </dd>
                            </div>
                        @endif

                    </dl>
                </div>
            @endif

            {{-- Datos del tecnico --}}
            @if ($orden->tecnico)
                <div class="rounded-lg border border-zinc-200 bg-white p-4 sm:p-5 dark:border-zinc-700 dark:bg-zinc-900" data-test="datos-del-tecnico">
                    <h3 class="mb-3 text-sm font-semibold uppercase tracking-wide text-zinc-500 sm:mb-4 dark:text-zinc-400">
                        Datos del Técnico</h3>
                    <dl>
                        <dt class="text-xs font-medium text-zinc-400 uppercase tracking-wide">Nombre del Técnico</dt>
                        <dd class="mt-0.5 text-sm font-medium text-zinc-900 dark:text-white">
                            {{ $orden->tecnico }}
                        </dd>
                    </dl>
                </div>
            @endif

            {{-- comentarios usuario --}}
            @if ($orden->comentario_usuario)
                <div class="rounded-lg border border-zinc-200 bg-white p-4 sm:p-5 dark:border-zinc-700 dark:bg-zinc-900">
                    <h3 class="mb-4 text-sm font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400">
                        {{ $orden->tipo_auditoria_campo === 'visita_calidad_suspensiones' ? 'Observaciones / indicaciones' : 'Comentarios del Usuario' }}</h3>
                    <p class="mb-2 whitespace-pre-line font-semibold text-zinc-900 dark:text-white">{{ $orden->comentario_usuario }}</p>
                </div>
            @endif

            {{-- comentarios tecnico --}}
            @if ($orden->comentario_tecnico)
                <div class="rounded-lg border border-zinc-200 bg-white p-4 sm:p-5 dark:border-zinc-700 dark:bg-zinc-900">
                    <h3 class="mb-4 text-sm font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400">
                        Comentarios del Técnico en la Solicitud</h3>
                    <p class="mb-2 font-semibold text-zinc-900 dark:text-white">{{ $orden->comentario_tecnico }}</p>
                </div>
            @endif

            {{-- Descripción --}}
            @if ($orden->antecedente)
                <div class="rounded-lg border border-zinc-200 bg-white p-4 sm:p-5 dark:border-zinc-700 dark:bg-zinc-900">
                    <h3 class="mb-4 text-sm font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400">
                        Antecedentes de la Orden</h3>
                    <p class="mb-2 font-semibold text-zinc-900 dark:text-white">{{ $orden->antecedente }}</p>
                </div>
            @endif

            {{-- Objetivo --}}
            @if ($orden->objetivo)
                <div class="rounded-lg border border-zinc-200 bg-white p-4 sm:p-5 dark:border-zinc-700 dark:bg-zinc-900">
                    <h3 class="mb-4 text-sm font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400">
                        Objetivo de la Orden</h3>
                    <p class="mb-2 font-semibold text-zinc-900 dark:text-white">{{ $orden->objetivo }}</p>
                </div>
            @endif

            {{-- Actividades --}}
            @if (!empty($orden->actividades))
                <div class="rounded-lg border border-zinc-200 bg-white p-4 sm:p-5 dark:border-zinc-700 dark:bg-zinc-900">
                    <h3 class="mb-4 text-sm font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400">
                        Actividades a Realizar</h3>
                    <ul class="list-disc space-y-1 pl-5">
                        @foreach ($orden->actividades as $actividad)
                            <li class="mb-2 font-semibold text-zinc-900 dark:text-white">
                                {{ $actividad['descripcion'] ?? '' }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            {{-- Documentos --}}
            @if (!empty($documentoUrls))
                <div x-data="{ open: false, src: '' }" @keydown.escape.window="open = false"
                    class="rounded-lg border border-zinc-200 bg-white p-4 sm:p-5 dark:border-zinc-700 dark:bg-zinc-900">
                    <h3 class="mb-4 text-sm font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400">
                        Documentos ({{ count($documentoUrls) }})</h3>
                    <div class="grid grid-cols-2 gap-3 sm:grid-cols-3">
                        @foreach ($documentoUrls as $url)
                            @php
                                $extension = '';
                                $query = parse_url($url, PHP_URL_QUERY);
                                if ($query) {
                                    parse_str($query, $qs);
                                    $pathParam = $qs['path'] ?? '';
                                    $extension = strtolower(pathinfo(urldecode($pathParam), PATHINFO_EXTENSION));
                                }

                                $isImage = in_array($extension, ['jpg', 'jpeg', 'jpe', 'jfif', 'png', 'gif', 'webp', 'bmp', 'svg', 'heic', 'heif', 'avif']);
                            @endphp
                            @if ($isImage)
                                <button type="button" @click="src = '{{ $url }}'; open = true"
                                    class="block overflow-hidden rounded-lg border border-zinc-100 focus:outline-none focus:ring-2 focus:ring-blue-500 dark:border-zinc-700">
                                    <img src="{{ $url }}" alt="Documento de orden"
                                        class="h-44 w-full object-cover transition hover:opacity-80">
                                </button>
                            @else
                                <a href="{{ $url }}" download
                                    class="flex flex-col items-center justify-center gap-2 rounded-lg border border-zinc-100 bg-zinc-50 p-4 transition hover:bg-zinc-100 focus:outline-none focus:ring-2 focus:ring-blue-500 dark:border-zinc-700 dark:bg-zinc-800 dark:hover:bg-zinc-700">
                                    <svg xmlns="http://www.w3.org/2000/svg"
                                        class="h-8 w-8 text-zinc-600 dark:text-zinc-300" fill="none"
                                        viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                        <path stroke-linecap="round" stroke-linejoin="round"
                                            d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                                    </svg>
                                    <span class="text-xs font-medium text-zinc-600 dark:text-zinc-300">
                                        {{ strtoupper($extension) }}
                                    </span>
                                </a>
                            @endif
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

        </div>
        {{-- Columna lateral --}}
        <div class="space-y-4 sm:space-y-6">

            {{-- Estado y prioridad --}}
            <div class="rounded-lg border border-zinc-200 bg-white p-4 sm:p-5 dark:border-zinc-700 dark:bg-zinc-900" data-test="tarjeta-gestion">
                <h3 class="mb-3 text-sm font-semibold uppercase tracking-wide text-zinc-500 sm:mb-4 dark:text-zinc-400">Gestión
                </h3>
                <dl class="grid grid-cols-2 gap-x-4 gap-y-3 lg:grid-cols-1">
                    <div class="col-span-2 lg:col-span-1">
                        <dt class="text-xs font-medium text-zinc-400 uppercase tracking-wide">Tipo de Servicio</dt>
                        <dd class="mt-1">
                            <flux:badge
                                :color="match($orden->tipo_servicio->value) {
                                                                                                    'fraudes'           => 'zinc',
                                                                                                    'investigacion'     => 'blue',
                                                                                                    'gestion_legal'     => 'info',
                                                                                                    'vigilancia'        => 'green',
                                                                                                    'Gestión de Riesgo' => 'purple',
                                                                                                    default             => 'zinc',
                                                                                                }">
                                {{ $orden->tipo_servicio->label() }}
                            </flux:badge>
                        </dd>
                    </div>
                    <div class="col-span-2 lg:col-span-1">
                        <dt class="text-xs font-medium text-zinc-400 uppercase tracking-wide">Tipo</dt>
                        <dd class="mt-1">
                            <flux:badge size="m"> {{ $orden->subtipoLabel() }}
                            </flux:badge>
                        </dd>
                    </div>
                        <div>
                            <dt class="text-xs font-medium text-zinc-400 uppercase tracking-wide">Prioridad</dt>
                            <dd class="mt-1">
                                <flux:badge
                                    :color="match($orden->prioridad->value) {
                                                                                                        'baja'    => 'zinc',
                                                                                                        'media'   => 'blue',
                                                                                                        'alta'    => 'yellow',
                                                                                                        'urgente' => 'red',
                                                                                                        default   => 'zinc',
                                                                                                    }">
                                    {{ $orden->prioridad->label() }}
                                </flux:badge>
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium text-zinc-400 uppercase tracking-wide">Estado</dt>
                            <dd class="mt-1">
                                <flux:badge
                                    :color="match($orden->estado->value) {
                                                                                                        'pendiente'   => 'zinc',
                                                                                                        'asignada'    => 'blue',
                                                                                                        'en_progreso' => 'yellow',
                                                                                                        'en_revision' => 'purple',
                                                                                                        'completada'  => 'green',
                                                                                                        'rechazada'   => 'red',
                                                                                                        'cancelada'   => 'zinc',
                                                                                                        default       => 'zinc',
                                                                                                    }">
                                    {{ $orden->estado->label() }}
                                </flux:badge>
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium text-zinc-400 uppercase tracking-wide">Servicio</dt>
                            <dd class="mt-1">
                                <flux:badge :color="$orden->estado_servicio ? 'green' : 'zinc'">
                                    {{ $orden->estado_servicio ? 'Activo' : 'Inactivo' }}
                                </flux:badge>
                            </dd>
                        </div>
                        <div class="col-span-2 lg:col-span-1">
                            <dt class="text-xs font-medium text-zinc-400 uppercase tracking-wide">Orden Asignada a</dt>
                            <dd class="mt-0.5 text-sm font-medium text-zinc-900 dark:text-white">
                                {{ $orden->personal ? "{$orden->personal->nombres} {$orden->personal->apellidos}" : '—' }}
                            </dd>
                        </div>
                </dl>
            </div>

            {{-- Fechas --}}
            <div class="rounded-lg border border-zinc-200 bg-white p-4 sm:p-5 dark:border-zinc-700 dark:bg-zinc-900" data-test="tarjeta-fechas">
                <h3 class="mb-3 text-sm font-semibold uppercase tracking-wide text-zinc-500 sm:mb-4 dark:text-zinc-400">Fechas
                </h3>
                <dl class="grid grid-cols-2 gap-x-4 gap-y-3 lg:grid-cols-1">
                    <div>
                        <dt class="text-xs font-medium text-zinc-400 uppercase tracking-wide">Asignación</dt>
                        <dd class="mt-0.5 text-sm text-zinc-900 dark:text-white">
                            {{ $orden->fecha_asignacion?->format('d/m/Y H:i') ?? '—' }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs font-medium text-zinc-400 uppercase tracking-wide">Fecha Límite</dt>
                        @php($vencimiento = $orden->vencimiento())
                        <dd @class([
                            'mt-0.5 text-sm font-semibold',
                            'text-red-600 dark:text-red-400' => $vencimiento === 'vencida',
                            'text-amber-600 dark:text-amber-400' => $vencimiento === 'proxima',
                            'text-zinc-900 dark:text-white' => $vencimiento === null,
                        ]) data-test="fecha-limite-{{ $vencimiento ?? 'normal' }}">
                            {{ $orden->fecha_limite?->format('d/m/Y H:i') ?? '—' }}
                        </dd>
                    </div>
                    @if($orden->fecha_completado)
                    <div>
                        <dt class="text-xs font-medium text-zinc-400 uppercase tracking-wide">Completado</dt>
                        <dd class="mt-0.5 text-sm text-zinc-900 dark:text-white">
                            {{ $orden->fecha_completado?->format('d/m/Y H:i') ?? '—' }}
                        </dd>
                    </div>
                    @endif
                </dl>
            </div>

        </div>
    </div>
</div>
