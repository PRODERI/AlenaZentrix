@php
    $dato = fn ($valor) => filled($valor) ? $valor : '—';
    $tarjeta = 'rounded-xl border border-zinc-200 bg-white p-5 shadow-sm dark:border-zinc-700 dark:bg-zinc-900';

    $todas = $grupos->flatMap(fn ($grupo) => $grupo)->values();
    $posicion = $todas->pluck('id')->flip();
    $paraElVisor = $todas->map(fn ($f) => [
        'src' => route('operaciones.survey-auditoria.adjuntos.show', $f),
        'nombre' => $f->nombre,
        'tipo' => $this->etiquetaFoto($f->campo ?? 'otros'),
    ])->values();
@endphp

<div class="space-y-5">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <flux:heading size="xl">Registro OT {{ $registro->orden_trabajo }}</flux:heading>
            <flux:text class="mt-1 text-sm">Contrato {{ $dato($registro->contrato) }} · ObjectID {{ $dato($registro->object_id) }} · Técnico {{ $dato($registro->tecnico) }}</flux:text>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <flux:button :href="route('operaciones.survey-auditoria.index', $registro->suspension_ejecutada === false ? ['vista' => 'no_ejecutadas'] : [])" icon="arrow-left" size="sm" wire:navigate>Volver a la lista</flux:button>
            @if ($anteriorId)
                <flux:button :href="route('operaciones.survey-auditoria.show', $anteriorId)" icon="chevron-left" size="sm" wire:navigate>Anterior</flux:button>
            @else
                <flux:button icon="chevron-left" size="sm" disabled>Anterior</flux:button>
            @endif
            @if ($siguienteId)
                <flux:button :href="route('operaciones.survey-auditoria.show', $siguienteId)" icon-trailing="chevron-right" size="sm" wire:navigate>Siguiente</flux:button>
            @else
                <flux:button icon-trailing="chevron-right" size="sm" disabled>Siguiente</flux:button>
            @endif
            @can('ordenes.ver')
                <flux:button :href="route('operaciones.survey-auditoria.pdf', $registro)" target="_blank" icon="arrow-down-tray" size="sm">Descargar PDF</flux:button>
            @endcan
            @if ($puedeEliminar)
                <flux:modal.trigger name="eliminar-registro">
                    <flux:button size="sm" icon="trash" variant="danger">Eliminar</flux:button>
                </flux:modal.trigger>
            @endif
        </div>
    </div>

    <div class="grid items-start gap-5 lg:grid-cols-3">
        {{-- Columna lateral: la decisión siempre a la vista --}}
        <div class="space-y-5 lg:sticky lg:top-4 lg:order-2 lg:max-h-[calc(100vh-2rem)] lg:overflow-y-auto" data-test="panel-decision">
        @php $vigente = $decisiones->last(); @endphp
        <div class="{{ $tarjeta }}">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h3 class="text-base font-semibold text-zinc-900 dark:text-white">Decisión de la auditoría</h3>
                @if ($vigente)
                    <flux:badge :color="$vigente->conclusion->color()" size="sm">{{ $vigente->ronda > 1 ? "Ronda {$vigente->ronda}: " : '' }}{{ $vigente->conclusion->label() }}</flux:badge>
                @else
                    <flux:badge color="zinc" size="sm">Sin decisión</flux:badge>
                @endif
            </div>

            @if ($seguimiento)
                @php $resueltas = collect($seguimiento['correcciones'])->where('resuelta', true)->count(); @endphp
                <div class="mt-4 rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm dark:border-amber-900 dark:bg-amber-950/30">
                    <div class="font-medium text-amber-900 dark:text-amber-200">
                        Correcciones pedidas en la ronda {{ $seguimiento['decision']->ronda }}
                        <span class="font-normal">· {{ $resueltas }} de {{ count($seguimiento['correcciones']) }} ya corregidas</span>
                    </div>
                    <flux:text class="mt-1 text-xs">
                        @if ($seguimiento['recibida_en'])
                            <span class="font-semibold text-blue-700 dark:text-blue-300">Corrección recibida:</span>
                            el técnico envió cambios desde Survey123 el {{ $seguimiento['recibida_en']->format('d/m/Y h:i a') }}. Verifica y registra la decisión.
                        @else
                            Todavía no ha llegado ningún cambio del técnico desde que se pidieron. Las correcciones se hacen en Survey123 y llegan con la sincronización.
                        @endif
                    </flux:text>
                    <ul class="mt-2 space-y-1">
                        @foreach ($seguimiento['correcciones'] as $correccion)
                            <li class="flex items-start gap-2 text-xs">
                                @if ($correccion['resuelta'])
                                    <span class="rounded-full bg-green-100 px-2 py-0.5 font-semibold text-green-800">Corregida</span>
                                @else
                                    <span class="rounded-full bg-amber-100 px-2 py-0.5 font-semibold text-amber-800">Pendiente</span>
                                @endif
                                <span>{{ $correccion['mensaje'] }}</span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @if ($cerrado && ! $cambiandoDecision)
                <div class="mt-4 rounded-lg border border-zinc-200 p-3 text-sm dark:border-zinc-700" data-test="decision-cerrada">
                    <div class="font-medium text-zinc-900 dark:text-white">Registro cerrado con la decisión «{{ $vigente->conclusion->label() }}»</div>
                    <flux:text class="mt-1 text-xs">{{ $vigente->created_at->format('d/m/Y h:i a') }} · {{ $vigente->usuario?->fullName() ?? 'Usuario eliminado' }}</flux:text>
                    @if ($vigente->comentario)
                        <p class="mt-2 whitespace-pre-line text-xs text-zinc-600 dark:text-zinc-300">{{ $vigente->comentario }}</p>
                    @endif
                    @if ($puedeDecidir)
                        <flux:button size="sm" icon="pencil-square" class="mt-3" wire:click="cambiarDecision">Cambiar decisión</flux:button>
                    @endif
                </div>
            @elseif ($puedeDecidir)
                <form wire:submit="registrarDecision" class="mt-4 space-y-4">
                    @if ($cambiandoDecision)
                        <flux:callout variant="warning" icon="exclamation-triangle" heading="Estás cambiando una decisión ya registrada">
                            <flux:callout.text>La decisión anterior queda en el historial. Explica en el comentario por qué la cambias.</flux:callout.text>
                        </flux:callout>
                    @endif
                    @php
                        $estilos = [
                            'success' => ['caja' => 'border-green-200 bg-green-50 dark:border-green-900 dark:bg-green-950/30', 'titulo' => 'text-green-900 dark:text-green-200', 'linea' => 'border-green-200 dark:border-green-900'],
                            'warning' => ['caja' => 'border-amber-200 bg-amber-50 dark:border-amber-900 dark:bg-amber-950/30', 'titulo' => 'text-amber-900 dark:text-amber-200', 'linea' => 'border-amber-200 dark:border-amber-900'],
                            'danger' => ['caja' => 'border-red-200 bg-red-50 dark:border-red-900 dark:bg-red-950/30', 'titulo' => 'text-red-900 dark:text-red-200', 'linea' => 'border-red-200 dark:border-red-900'],
                        ];
                        $estilo = $estilos[$sugerencia['conclusion']->color()] ?? $estilos['warning'];
                    @endphp
                    <div class="rounded-lg border p-3 text-sm {{ $estilo['caja'] }}" wire:key="sugerencia">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <span class="text-xs font-semibold uppercase text-zinc-500">Sugerencia de la auditoría</span>
                                <div class="font-semibold {{ $estilo['titulo'] }}">{{ $sugerencia['conclusion']->label() }}</div>
                            </div>
                            @if ($conclusion !== $sugerencia['conclusion']->value)
                                <flux:button size="xs" icon="sparkles" wire:click="usarSugerencia">Usar esta sugerencia</flux:button>
                            @endif
                        </div>
                        @if ($sugerencia['motivos'])
                            <details class="mt-2 text-xs text-zinc-700 dark:text-zinc-300">
                                <summary class="cursor-pointer font-medium">Ver motivos ({{ count($sugerencia['motivos']) }})</summary>
                                <ul class="mt-1 list-disc space-y-0.5 pl-5">
                                    @foreach ($sugerencia['motivos'] as $motivoDeLaSugerencia)
                                        <li>{{ $motivoDeLaSugerencia }}</li>
                                    @endforeach
                                </ul>
                            </details>
                        @else
                            <flux:text class="mt-1 text-xs">No hay errores ni alertas.</flux:text>
                        @endif
                        <div class="mt-2 border-t pt-2 text-xs {{ $estilo['linea'] }}">
                            @if ($sugerencia['ia'])
                                <span class="font-semibold">La revisión de fotos opina:</span> {{ $sugerencia['ia']['conclusion']->label() }}@if ($sugerencia['ia']['razon']) — {{ $sugerencia['ia']['razon'] }}@endif
                                @if ($sugerencia['coincide'] === false)
                                    <div class="mt-1 font-medium text-amber-700 dark:text-amber-300">La revisión de fotos no coincide con la regla: revisa con cuidado.</div>
                                @endif
                            @elseif ($sugerencia['hay_revision_ia'])
                                La revisión de fotos aún no opinó sobre la conclusión: vuelve a revisar las fotos para que lo haga.
                            @else
                                Todavía no se han revisado las fotos; la sugerencia sale solo de los hallazgos de la auditoría.
                            @endif
                        </div>
                    </div>

                    <flux:select wire:model.live="conclusion" label="Conclusión" placeholder="Elige una conclusión…">
                        @foreach ($opcionesDeConclusion as $valor => $etiqueta)
                            <flux:select.option value="{{ $valor }}">{{ $etiqueta }}</flux:select.option>
                        @endforeach
                    </flux:select>

                    @if ($conclusion === 'aprobada_con_correcciones')
                        <div class="space-y-2">
                            <flux:label>Qué hay que corregir</flux:label>
                            @forelse ($correccionesPosibles as $llave => $hallazgo)
                                <flux:checkbox wire:model="correccionesElegidas" value="{{ $llave }}" label="{{ ($hallazgo['severidad'] ?? '') === 'error' ? '✖' : '⚠' }} {{ $hallazgo['mensaje'] }}" wire:key="correccion-{{ $llave }}" />
                            @empty
                                <flux:text class="text-sm">El registro no tiene hallazgos. Escribe lo que se debe corregir en el comentario.</flux:text>
                            @endforelse
                            @error('correccionesElegidas') <flux:text class="text-xs text-red-600">{{ $message }}</flux:text> @enderror
                        </div>
                    @endif

                    <flux:textarea wire:model="comentarioDecision" label="Comentario" rows="2" :placeholder="$cambiandoDecision ? 'Obligatorio: motivo del cambio.' : 'Opcional; obligatorio si no se aprueba.'" />
                    @error('conclusion') <flux:text class="text-xs text-red-600">{{ $message }}</flux:text> @enderror
                    @error('comentarioDecision') <flux:text class="text-xs text-red-600">{{ $message }}</flux:text> @enderror

                    <div class="flex flex-wrap gap-2">
                        <flux:button type="submit" variant="primary" icon="check" wire:loading.attr="disabled" wire:target="registrarDecision">Registrar decisión</flux:button>
                        @if ($cambiandoDecision)
                            <flux:button variant="ghost" wire:click="cancelarCambioDeDecision">Cancelar</flux:button>
                        @endif
                    </div>
                </form>
            @endif

        </div>

            <div class="{{ $tarjeta }}">
                <h3 class="mb-3 text-base font-semibold text-zinc-900 dark:text-white">Fotos requeridas</h3>
                <ul class="space-y-2 text-sm">
                    @foreach ($listaFotos as $item)
                        @php
                            $estado = ! $item['aplica'] ? 'na' : ($item['completa'] ? 'ok' : 'falta');
                        @endphp
                        <li class="flex items-center justify-between rounded-lg border px-3 py-2
                            {{ $estado === 'ok' ? 'border-green-200 bg-green-50 text-green-800 dark:border-green-900 dark:bg-green-900/20 dark:text-green-300' : '' }}
                            {{ $estado === 'falta' ? 'border-red-200 bg-red-50 text-red-800 dark:border-red-900 dark:bg-red-900/20 dark:text-red-300' : '' }}
                            {{ $estado === 'na' ? 'border-zinc-200 bg-zinc-50 text-zinc-500 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-400' : '' }}">
                            <span>{{ $item['etiqueta'] }}</span>
                            <span class="font-semibold">
                                @if ($estado === 'na')
                                    No aplica
                                @else
                                    {{ $estado === 'ok' ? '✔' : '✖' }} {{ $item['subidas'] }} de {{ $item['requeridas'] }}
                                @endif
                            </span>
                        </li>
                    @endforeach
                </ul>
            </div>
        </div>

        {{-- Columna principal --}}
        <div class="space-y-5 lg:order-1 lg:col-span-2">
            {{-- Hallazgos de la auditoría: lo primero que se lee --}}
            <div class="{{ $tarjeta }}">
                <h3 class="mb-2 text-base font-semibold text-zinc-900 dark:text-white">Hallazgos de la auditoría</h3>
                <div class="mb-3 flex flex-wrap gap-2">
                    <span class="inline-flex rounded-full bg-red-100 px-3 py-1 text-xs font-semibold text-red-800 dark:bg-red-900/30 dark:text-red-300">{{ $registro->total_errores }} {{ $registro->total_errores === 1 ? 'error' : 'errores' }}</span>
                    <span class="inline-flex rounded-full bg-amber-100 px-3 py-1 text-xs font-semibold text-amber-800 dark:bg-amber-900/30 dark:text-amber-300">{{ $registro->total_alertas }} {{ $registro->total_alertas === 1 ? 'alerta' : 'alertas' }}</span>
                    <span class="inline-flex rounded-full bg-zinc-100 px-3 py-1 text-xs font-semibold text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300">{{ $registro->estado->label() }}</span>
                </div>
                @if ($registro->auditado_en === null)
                    <flux:text class="text-sm">Este registro todavía no se ha auditado.</flux:text>
                @elseif ($hallazgos->isEmpty())
                    <flux:text class="text-sm">Sin hallazgos: el registro cumple todas las reglas.</flux:text>
                @else
                    <ul class="space-y-2 text-sm">
                        @foreach ($hallazgos as $hallazgo)
                            <li class="flex gap-2">
                                <span class="{{ $hallazgo['severidad'] === 'error' ? 'text-red-600' : 'text-amber-600' }} shrink-0 font-semibold">{{ $hallazgo['severidad'] === 'error' ? 'Error' : 'Alerta' }}</span>
                                <span class="text-zinc-700 dark:text-zinc-300">{{ $hallazgo['mensaje'] }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>

            {{-- Datos reportados por el técnico --}}
            <div class="{{ $tarjeta }}">
                <h3 class="mb-3 text-base font-semibold text-zinc-900 dark:text-white">Datos reportados por el técnico</h3>
                <dl class="grid grid-cols-2 gap-x-6 gap-y-3 text-sm md:grid-cols-3">
                    @foreach ([
                        'Fecha de registro' => $registro->fecha_registro?->format('d/m/Y h:i a'),
                        'Enviado' => $registro->creado_en_origen?->format('d/m/Y h:i a'),
                        'Última edición' => $registro->editado_en_origen?->format('d/m/Y h:i a'),
                        'Categoría' => $registro->categoria ? ucfirst($registro->categoria) : null,
                        'Actividad' => $registro->actividad ? ucfirst($registro->actividad) : null,
                        '¿Suspensión ejecutada?' => $registro->suspension_ejecutada === null ? null : ($registro->suspension_ejecutada ? 'Sí' : 'No'),
                        'Método de suspensión' => $metodo,
                        'Serie del medidor' => $registro->serie_medidor,
                        'Lectura del medidor' => $registro->lectura_medidor,
                        'Serie de la sonda' => $registro->serie_sonda,
                        'Serie del Caps' => $registro->serie_caps,
                        'Motivo de no ejecución' => $motivo,
                    ] as $etiqueta => $valor)
                        <div>
                            <dt class="text-xs font-medium uppercase text-zinc-400">{{ $etiqueta }}</dt>
                            <dd class="mt-0.5 font-medium text-zinc-900 dark:text-white">{{ $dato($valor) }}</dd>
                        </div>
                    @endforeach
                    <div>
                        <dt class="text-xs font-medium uppercase text-zinc-400">Ubicación de la visita</dt>
                        <dd class="mt-0.5 font-medium text-zinc-900 dark:text-white">
                            @if ($registro->latitud !== null && $registro->longitud !== null)
                                @if ($ubicacionContrato)
                                    <a href="{{ $ubicacionContrato['ruta'] }}" target="_blank" rel="noopener noreferrer" class="text-orange-600 hover:underline" title="Origen: ubicación del técnico · Destino: ubicación del contrato">Ver técnico y contrato en el mapa</a>
                                @else
                                    <a href="https://www.google.com/maps/place/{{ $registro->latitud }},{{ $registro->longitud }}" target="_blank" rel="noopener noreferrer" class="text-orange-600 hover:underline">Ver en el mapa</a>
                                @endif
                                <span class="block text-xs font-normal text-zinc-500">{{ round((float) $registro->latitud, 5) }}, {{ round((float) $registro->longitud, 5) }}</span>
                                @if ($ubicacionContrato)
                                    <span class="block text-xs font-normal {{ $ubicacionContrato['lejos'] ? 'text-red-600' : 'text-green-700' }}">
                                        A {{ $ubicacionContrato['distancia'] }} en línea recta del punto del contrato
                                    </span>
                                @endif
                            @else
                                —
                            @endif
                        </dd>
                    </div>
                    <div class="col-span-full">
                        <dt class="text-xs font-medium uppercase text-zinc-400">Justificación</dt>
                        <dd class="mt-0.5 text-zinc-900 dark:text-white">{{ $dato($registro->justificacion) }}</dd>
                    </div>
                </dl>
            </div>

            {{-- Fotos --}}
            <div
                class="{{ $tarjeta }}"
                x-data="{
                    fotos: @js($paraElVisor),
                    abierta: null,
                    abrir(i) { this.abierta = i },
                    cerrar() { this.abierta = null },
                    siguiente() { if (this.abierta !== null) this.abierta = (this.abierta + 1) % this.fotos.length },
                    anterior() { if (this.abierta !== null) this.abierta = (this.abierta - 1 + this.fotos.length) % this.fotos.length },
                }"
                x-effect="document.body.classList.toggle('overflow-hidden', abierta !== null)"
                @keydown.escape.window="cerrar()"
                @keydown.arrow-right.window="siguiente()"
                @keydown.arrow-left.window="anterior()"
            >
                <h3 class="mb-3 text-base font-semibold text-zinc-900 dark:text-white">Fotos del técnico ({{ $todas->count() }})</h3>

                @if ($todas->isEmpty())
                    <flux:text class="text-sm">Este registro no tiene fotos copiadas. Ejecuta la sincronización para traerlas.</flux:text>
                @else
                    <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-6">
                        @foreach ($todas as $foto)
                            <figure class="overflow-hidden rounded-lg border border-zinc-200 dark:border-zinc-700">
                                <button type="button" class="relative block w-full cursor-zoom-in" @click="abrir({{ $posicion[$foto->id] }})" aria-label="Ampliar la foto {{ $foto->nombre }}">
                                    <img src="{{ route('operaciones.survey-auditoria.adjuntos.show', $foto) }}" alt="{{ $foto->nombre }}" loading="lazy" class="aspect-4/3 w-full bg-zinc-100 object-cover dark:bg-zinc-800">
                                    <span class="absolute left-1.5 top-1.5 rounded bg-black/60 px-1.5 py-0.5 text-[11px] font-medium text-white">{{ $this->etiquetaFoto($foto->campo ?? 'otros') }}</span>
                                </button>
                                <figcaption class="space-y-1 p-2 text-xs text-zinc-500">
                                    <div class="truncate" title="{{ $foto->nombre }}">{{ $foto->nombre }}</div>
                                    @if ($foto->repetida_aqui)
                                        <span class="inline-flex rounded-full bg-red-100 px-2 py-0.5 font-semibold text-red-800 dark:bg-red-900/30 dark:text-red-300">Repetida en este registro</span>
                                    @endif
                                    @if ($foto->visitas_donde_se_uso->isNotEmpty())
                                        <span class="inline-flex flex-wrap items-center gap-x-1 rounded-full bg-red-100 px-2 py-0.5 font-semibold text-red-800 dark:bg-red-900/30 dark:text-red-300">
                                            Usada en otra visita ·
                                            @foreach ($foto->visitas_donde_se_uso->take(3) as $visita)
                                                <a href="{{ route('operaciones.survey-auditoria.show', $visita) }}" class="underline hover:no-underline">OT {{ $visita->orden_trabajo }} - {{ $visita->object_id }}</a>
                                            @endforeach
                                            @if ($foto->visitas_donde_se_uso->count() > 3)
                                                <span>+{{ $foto->visitas_donde_se_uso->count() - 3 }}</span>
                                            @endif
                                        </span>
                                    @endif
                                </figcaption>
                            </figure>
                        @endforeach
                    </div>
                @endif

                {{-- Visor emergente de fotos --}}
                <div
                    x-show="abierta !== null"
                    x-transition.opacity
                    style="display: none"
                    class="fixed inset-0 z-50 flex items-center justify-center bg-black/85 p-4"
                    role="dialog"
                    aria-modal="true"
                    aria-label="Visor de fotos"
                    @click.self="cerrar()"
                >
                    <button type="button" class="absolute right-4 top-4 rounded-full bg-white/10 px-3 py-1.5 text-sm font-medium text-white hover:bg-white/20" @click="cerrar()" aria-label="Cerrar">✕ Cerrar</button>

                    <template x-if="fotos.length > 1">
                        <button type="button" class="absolute left-4 top-1/2 -translate-y-1/2 rounded-full bg-white/10 px-4 py-3 text-2xl text-white hover:bg-white/20" @click="anterior()" aria-label="Foto anterior">‹</button>
                    </template>

                    <figure class="flex max-h-full max-w-full flex-col items-center gap-3" x-show="abierta !== null">
                        <img :src="abierta !== null ? fotos[abierta].src : ''" :alt="abierta !== null ? fotos[abierta].nombre : ''" class="max-h-[80vh] max-w-full rounded-lg object-contain shadow-2xl">
                        <figcaption class="text-center text-sm text-white/90" x-show="abierta !== null">
                            <span x-text="abierta !== null ? fotos[abierta].tipo : ''" class="font-semibold"></span>
                            ·
                            <span x-text="abierta !== null ? fotos[abierta].nombre : ''"></span>
                            ·
                            <span x-text="abierta !== null ? (abierta + 1) + ' de ' + fotos.length : ''"></span>
                        </figcaption>
                    </figure>

                    <template x-if="fotos.length > 1">
                        <button type="button" class="absolute right-4 top-1/2 -translate-y-1/2 rounded-full bg-white/10 px-4 py-3 text-2xl text-white hover:bg-white/20" @click="siguiente()" aria-label="Foto siguiente">›</button>
                    </template>
                </div>
            </div>

            {{-- Sugerencia de la IA sobre las fotos --}}
            <div class="rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-700 dark:bg-zinc-900">
                <div class="mb-3 flex flex-wrap items-start justify-between gap-2">
                    <div>
                        <h3 class="text-base font-semibold text-zinc-900 dark:text-white">Revisión de fotos</h3>
                        <flux:text class="text-xs">Es solo una sugerencia: no cambia el resultado de la auditoría y la decisión es de una persona.</flux:text>
                    </div>
                    @if ($puedeRevisarConIA && $registro->adjuntos->isNotEmpty())
                        <flux:button size="sm" icon="sparkles" wire:click="revisarConIA" wire:loading.attr="disabled" wire:target="revisarConIA">
                            <span wire:loading.remove wire:target="revisarConIA">{{ $revisionIA ? 'Volver a revisar' : 'Revisar fotos' }}</span>
                            <span wire:loading wire:target="revisarConIA">Revisando…</span>
                        </flux:button>
                    @endif
                </div>

                @if ($revisionIA)
                    <flux:text class="mb-3 text-xs">
                        Revisado el {{ $revisionIA->created_at->timezone(config('survey_auditoria.zona_horaria_excel'))->format('d/m/Y h:i a') }}
                        @if ($revisionIA->usuario) por {{ $revisionIA->usuario->fullName() }} @endif
                    </flux:text>
                    @include('livewire.partials.veredicto-fotos-ia', ['revision' => [
                        'veredicto' => \App\Services\survey123\NombresDeFotosRevision::enVeredicto($registro, (array) $revisionIA->veredicto),
                        'modelo' => $revisionIA->modelo,
                        'fotos' => $revisionIA->fotos,
                        'tokens_entrada' => $revisionIA->tokens_entrada,
                        'tokens_salida' => $revisionIA->tokens_salida,
                        'costo_usd' => $revisionIA->costo_usd,
                    ]])

                    <div class="mt-4 rounded-lg border border-zinc-200 p-4 dark:border-zinc-700" data-test="evaluacion-ia">
                        @if ($revisionIA->evaluacion)
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="text-sm">
                                    <span class="font-semibold {{ $revisionIA->evaluacion === 'de_acuerdo' ? 'text-green-700' : 'text-red-700' }}">
                                        {{ $revisionIA->evaluacion === 'de_acuerdo' ? 'De acuerdo con la revisión' : 'En desacuerdo con la revisión' }}
                                    </span>
                                    <span class="text-zinc-500">
                                        · {{ $revisionIA->evaluador?->fullName() }} · {{ $revisionIA->evaluado_en?->timezone(config('survey_auditoria.zona_horaria_excel'))->format('d/m/Y h:i a') }}
                                    </span>
                                    @if ($revisionIA->comentario_evaluacion)
                                        <div class="mt-1 text-zinc-700 dark:text-zinc-300">{{ $revisionIA->comentario_evaluacion }}</div>
                                    @endif
                                </div>
                                @if ($puedeRevisarConIA)
                                    <flux:button size="xs" variant="ghost" wire:click="reabrirEvaluacionIA">Cambiar mi opinión</flux:button>
                                @endif
                            </div>
                        @elseif ($puedeRevisarConIA)
                            <div class="space-y-2">
                                <div class="text-sm font-medium">¿Qué opinas de esta revisión?</div>
                                <flux:textarea wire:model="comentarioEvaluacion" rows="2" placeholder="Comentario opcional: qué acertó o qué se le pasó a la revisión" />
                                @error('comentarioEvaluacion') <div class="text-xs text-red-600">{{ $message }}</div> @enderror
                                <div class="flex flex-wrap gap-2">
                                    <flux:button size="sm" icon="hand-thumb-up" wire:click="evaluarRevisionIA('de_acuerdo')">De acuerdo</flux:button>
                                    <flux:button size="sm" icon="hand-thumb-down" wire:click="evaluarRevisionIA('en_desacuerdo')">En desacuerdo</flux:button>
                                </div>
                            </div>
                        @else
                            <flux:text class="text-sm">Todavía nadie ha dado su opinión sobre esta revisión.</flux:text>
                        @endif
                    </div>
                @else
                    <flux:text class="text-sm">Todavía no se han revisado las fotos.</flux:text>
                @endif
            </div>

            @if ($decisiones->isNotEmpty())
                <div class="{{ $tarjeta }} space-y-3">
                    <div class="text-xs font-semibold uppercase tracking-wide text-zinc-500">Historial de decisiones</div>
                    @foreach ($decisiones->reverse() as $decision)
                        <div class="rounded-lg border border-zinc-200 p-3 text-sm dark:border-zinc-700" wire:key="decision-{{ $decision->id }}">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <span class="font-medium">{{ $decisiones->count() > 1 ? "Ronda {$decision->ronda} · " : '' }}{{ $decision->conclusion->label() }}</span>
                                <span class="text-xs text-zinc-500">{{ $decision->created_at->format('d/m/Y h:i a') }} · {{ $decision->usuario?->fullName() ?? 'Usuario eliminado' }}</span>
                            </div>
                            @if (! empty($decision->correcciones))
                                <ul class="mt-2 list-disc space-y-0.5 pl-5 text-xs text-zinc-600 dark:text-zinc-300">
                                    @foreach ($decision->correcciones as $correccion)
                                        <li>{{ $correccion['mensaje'] }}</li>
                                    @endforeach
                                </ul>
                            @endif
                            @if ($decision->comentario)
                                <p class="mt-2 whitespace-pre-line text-xs text-zinc-600 dark:text-zinc-300">{{ $decision->comentario }}</p>
                            @endif
                            @if ($decision->estado_correcciones !== null)
                                <div class="mt-2 border-t border-zinc-200 pt-2 text-xs text-zinc-600 dark:border-zinc-700 dark:text-zinc-300">
                                    <p>
                                        @if ($decision->correccion_recibida_en)
                                            Al decidir, el técnico había enviado la corrección el {{ $decision->correccion_recibida_en->format('d/m/Y h:i a') }}.
                                        @else
                                            Al decidir, no había llegado ningún cambio del técnico.
                                        @endif
                                    </p>
                                    <ul class="mt-1 space-y-0.5">
                                        @foreach ($decision->estado_correcciones as $estado)
                                            <li>{{ $estado['resuelta'] ? 'Corregida' : 'Pendiente' }}: {{ $estado['mensaje'] }}</li>
                                        @endforeach
                                    </ul>
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>
                </div>
            @endif

            {{-- Resultado de la visita del auditor --}}
            @php($reporte = $orden?->reportes->sortByDesc('created_at')->first())
            @if ($reporte && ! empty($reporte->comparacion['filas'] ?? []))
                @include('livewire.coordinador.partials.comparacion-suspension', ['comparacion' => $reporte->comparacion, 'resultado' => $reporte->resultado_comparacion])
            @endif
        </div>
    </div>

    @if ($puedeEliminar)
        <flux:modal name="eliminar-registro" class="w-full max-w-md">
            <div class="space-y-4">
                <flux:heading size="lg">¿Eliminar este registro?</flux:heading>
                <flux:text>
                    Se borran el registro de la OT {{ $registro->orden_trabajo }} y todas sus fotos. No se puede deshacer
                    y la sincronización con Survey123 no lo volverá a traer.
                </flux:text>
                @if ($orden)
                    <flux:text class="text-sm text-red-600">Tiene una orden de trabajo vinculada: primero hay que resolver esa orden.</flux:text>
                @endif
                <div class="flex justify-end gap-2">
                    <flux:modal.close><flux:button variant="ghost">Cancelar</flux:button></flux:modal.close>
                    <flux:button variant="danger" icon="trash" wire:click="eliminar" wire:loading.attr="disabled" wire:target="eliminar">Sí, eliminar</flux:button>
                </div>
            </div>
        </flux:modal>
    @endif
</div>