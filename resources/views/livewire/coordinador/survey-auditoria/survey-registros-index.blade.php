<div class="space-y-4">
    @php
        $vistas = [
            'ejecutadas' => ['nombre' => 'Ejecutadas', 'activa' => 'border-green-600 bg-green-600 text-white shadow-sm', 'conteo' => 'bg-white/25 text-white', 'punto' => 'bg-green-500'],
            'no_ejecutadas' => ['nombre' => 'No ejecutadas', 'activa' => 'border-amber-500 bg-amber-500 text-white shadow-sm', 'conteo' => 'bg-white/25 text-white', 'punto' => 'bg-amber-500'],
        ];
        $borde = $vista === 'no_ejecutadas' ? 'border-t-amber-500' : 'border-t-green-600';
    @endphp
    <div>
        <flux:heading size="xl">Auditoría de Suspensiones</flux:heading>
        <flux:text class="mt-1 text-sm">Suspensiones reportadas por los técnicos en campo. Asigna un auditor de campo para validarlas en sitio (plazo máximo de 48 horas).</flux:text>

        <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
            <nav class="inline-flex flex-wrap gap-1 rounded-xl border border-zinc-200 bg-zinc-100 p-1 dark:border-zinc-700 dark:bg-zinc-800" aria-label="Vista de la lista" data-test="selector-de-vista">
                @foreach ($vistas as $clave => $opcion)
                    @php $activa = $vista === $clave; @endphp
                    <a href="{{ route('operaciones.survey-auditoria.index', $clave === 'ejecutadas' ? [] : ['vista' => $clave]) }}" wire:navigate
                        @if ($activa) aria-current="page" @endif
                        class="flex items-center gap-2 rounded-lg border px-4 py-2 text-sm font-semibold transition
                            {{ $activa ? $opcion['activa'] : 'border-transparent text-zinc-600 hover:bg-white hover:text-zinc-900 dark:text-zinc-300 dark:hover:bg-zinc-700 dark:hover:text-white' }}">
                        <span class="size-2 rounded-full {{ $activa ? 'bg-white' : $opcion['punto'] }}" aria-hidden="true"></span>
                        {{ $opcion['nombre'] }}
                        @if ($sinDecision[$clave] > 0)
                            <span class="rounded-full px-2 py-0.5 text-xs font-medium {{ $activa ? $opcion['conteo'] : 'bg-zinc-200 text-zinc-700 dark:bg-zinc-700 dark:text-zinc-200' }}">{{ $sinDecision[$clave] }} sin decisión</span>
                        @endif
                    </a>
                @endforeach
            </nav>

            <div class="flex flex-wrap items-center gap-2" data-test="acciones-de-la-pantalla">
                {{ $this->sincronizarSurveyAction }}
                {{ $this->dashboardAction }}
                @if ($this->contratistasAction->isVisible())
                    {{ $this->contratistasAction }}
                @endif
            </div>
        </div>
    </div>

    {{-- Estado de la sincronización: no bloquea nada y se actualiza solo mientras corre. --}}
    @php
        $estado = $sincronizacion['estado'] ?? null;
        $fin = ! empty($sincronizacion['fin']) ? \Illuminate\Support\Carbon::parse($sincronizacion['fin']) : null;
        $inicio = ! empty($sincronizacion['inicio']) ? \Illuminate\Support\Carbon::parse($sincronizacion['inicio']) : null;
        $minutosDeEspera = (int) ceil($esperaSegundos / 60);
    @endphp
    <div
        @if ($sincronizando) wire:poll.3s="verificarSincronizacion" @endif
        data-test="estado-sincronizacion"
        class="flex flex-wrap items-center gap-x-4 gap-y-1 rounded-lg border px-4 py-3 text-sm
            {{ $sincronizando ? 'border-blue-200 bg-blue-50 text-blue-900 dark:border-blue-900 dark:bg-blue-900/20 dark:text-blue-200' : '' }}
            {{ ! $sincronizando && $estado === 'error' ? 'border-red-200 bg-red-50 text-red-900 dark:border-red-900 dark:bg-red-900/20 dark:text-red-200' : '' }}
            {{ ! $sincronizando && $estado !== 'error' ? 'border-zinc-200 bg-white text-zinc-700 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-300' : '' }}"
    >
        @if ($sincronizando)
            <svg class="size-4 shrink-0 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
            </svg>
            <span class="font-semibold">Sincronizando registros…</span>
            <span>{{ $sincronizacion['etapa'] ?? 'En cola' }}</span>
            <span class="text-xs opacity-80">
                {{ $sincronizacion['nuevos'] ?? 0 }} nuevos · {{ $sincronizacion['actualizados'] ?? 0 }} actualizados · {{ $sincronizacion['fotos'] ?? 0 }} fotos
                @if ($inicio) · iniciada {{ $inicio->diffForHumans() }} @endif
            </span>
            @if (($sincronizacion['estado'] ?? null) === 'en_cola' && $inicio && $inicio->diffInSeconds(now()) > 60)
                <span class="text-xs">Sigue en cola. Si no avanza, avisa a soporte para que revisen el proceso en segundo plano.</span>
            @endif
        @elseif ($estado === 'error')
            <span class="font-semibold">La última sincronización falló</span>
            <span>{{ $sincronizacion['mensaje'] ?? '' }}</span>
            @if ($fin) <span class="text-xs opacity-80">{{ $fin->diffForHumans() }}</span> @endif
        @elseif ($estado === 'terminado')
            <span class="size-2 shrink-0 rounded-full bg-green-500" aria-hidden="true"></span>
            <span class="font-semibold">Última sincronización {{ $fin?->diffForHumans() }}</span>
            <span class="text-xs opacity-80">
                {{ $sincronizacion['nuevos'] ?? 0 }} nuevos · {{ $sincronizacion['actualizados'] ?? 0 }} actualizados · {{ $sincronizacion['fotos'] ?? 0 }} fotos copiadas
                @if (($sincronizacion['errores'] ?? 0) > 0) · {{ $sincronizacion['errores'] }} con error @endif
            </span>
        @else
            <span class="size-2 shrink-0 rounded-full bg-zinc-400" aria-hidden="true"></span>
            <span>Aún no se ha sincronizado desde esta pantalla.</span>
        @endif

        @if (! $sincronizando && $esperaSegundos > 0)
            <span class="ml-auto text-xs opacity-80">Podrás volver a sincronizar en {{ $minutosDeEspera }} min.</span>
        @endif
    </div>

    {{-- Aviso del ZIP de PDF: sigue visible tras recargar hasta que se descarga. --}}
    <div @if ($esperandoZip && ! $zipListo) wire:poll.5s @endif data-test="zip-pdf-aviso">
        @if ($zipListo)
            <div role="status" class="flex flex-wrap items-center gap-3 rounded-lg border border-green-300 bg-green-50 px-4 py-3 text-sm text-green-900 dark:border-green-800 dark:bg-green-950/30 dark:text-green-200">
                <span class="font-semibold">Tu ZIP con {{ $zipListo['cantidad'] }} PDF está listo</span>
                @if ($zipListo['omitidos'] > 0)
                    <span class="text-xs">{{ $zipListo['omitidos'] }} no se pudieron generar (ver LEEME.txt dentro del ZIP).</span>
                @endif
                <button type="button" wire:click="descargarZip('{{ $zipListo['id'] }}')" class="ml-auto rounded-md bg-green-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-green-700">Descargar ZIP</button>
            </div>
        @endif
    </div>

    @if ($avisoDeSincronizacion)
        <div data-test="aviso-sincronizacion" role="alert" class="flex items-start gap-2 rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950/30 dark:text-amber-200">
            <span class="font-semibold">Atención:</span>
            <span>{{ $avisoDeSincronizacion }}</span>
        </div>
    @endif

    <div class="rounded-lg border border-t-4 border-zinc-200 bg-white p-4 dark:border-zinc-700 dark:bg-zinc-900 {{ $borde }}">
        {{ $this->table }}
    </div>

    <x-filament-actions::modals />
</div>
