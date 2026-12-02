{{--
    Respuestas del auditor en la visita de verificación (Visita de Calidad — Suspensiones) y sus fotos.
    Variables: $datosServicio (con 'verificacion', 'riesgo_visita', 'anomalias_medidor', 'categoria_campo'),
    $fotos (título => URLs).
--}}
<div class="space-y-6" x-data="{ open: false, src: '' }" @keydown.escape.window="open = false" data-test="verificacion-campo">
    @if ($datosServicio['riesgo_visita'] ?? false)
        <div class="rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800 dark:border-red-900/50 dark:bg-red-900/20 dark:text-red-300">
            <span class="font-semibold">Riesgo en la visita:</span> el auditor indicó que no era seguro hablar con el usuario o que se mostró hostil. Programa la próxima visita a este predio con acompañamiento.
        </div>
    @endif

    <div class="rounded-xl border border-zinc-200 bg-white p-6 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
        <h3 class="mb-4 border-b border-zinc-100 pb-3 text-sm font-semibold uppercase tracking-wide text-zinc-500 dark:border-zinc-800 dark:text-zinc-400">Verificación en campo</h3>

        <div class="space-y-5">
            @if (filled($datosServicio['categoria_campo'] ?? null))
                <dl class="text-sm">
                    <dt class="text-xs font-medium uppercase text-zinc-400">Categoría</dt>
                    <dd class="mt-0.5 font-medium text-zinc-900 dark:text-white">{{ $datosServicio['categoria_campo'] }}</dd>
                </dl>
            @endif

            @foreach ($datosServicio['verificacion'] as $grupo => $filas)
                <div>
                    <p class="mb-2 text-xs font-semibold uppercase tracking-wide text-zinc-500">{{ $grupo }}</p>
                    <dl class="grid grid-cols-1 gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
                        @foreach ($filas as $fila)
                            <div>
                                <dt class="text-xs font-medium uppercase text-zinc-400">{{ $fila['etiqueta'] }}</dt>
                                <dd class="mt-0.5 whitespace-pre-line font-medium text-zinc-900 dark:text-white">{{ $fila['valor'] }}</dd>
                            </div>
                        @endforeach
                        @if ($grupo === 'Medidor' && ! empty($datosServicio['anomalias_medidor']))
                            <div>
                                <dt class="text-xs font-medium uppercase text-zinc-400">Anomalías</dt>
                                <dd class="mt-0.5">
                                    @foreach ($datosServicio['anomalias_medidor'] as $nombreAnomalia)
                                        <span class="mb-1 mr-1 inline-flex rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-semibold text-amber-800 dark:bg-amber-900/30 dark:text-amber-300">{{ $nombreAnomalia }}</span>
                                    @endforeach
                                </dd>
                            </div>
                        @endif
                    </dl>
                </div>
            @endforeach
        </div>
    </div>

    @foreach ($fotos as $titulo => $urls)
        @if (! empty($urls))
            <div class="rounded-xl border border-zinc-200 bg-white p-6 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
                <h3 class="mb-4 border-b border-zinc-100 pb-3 text-sm font-semibold uppercase tracking-wide text-zinc-500 dark:border-zinc-800 dark:text-zinc-400">{{ $titulo }} ({{ count($urls) }} {{ count($urls) === 1 ? 'foto' : 'fotos' }})</h3>
                <div class="grid grid-cols-2 gap-3 sm:grid-cols-3">
                    @foreach ($urls as $url)
                        <button type="button" @click="src = '{{ $url }}'; open = true"
                            class="group relative block overflow-hidden rounded-xl border border-zinc-200 shadow-sm transition hover:shadow-md focus:outline-none focus:ring-2 focus:ring-blue-500 dark:border-zinc-700">
                            <img src="{{ $url }}" alt="{{ $titulo }}" class="h-40 w-full object-cover transition duration-300 group-hover:scale-105">
                        </button>
                    @endforeach
                </div>
            </div>
        @endif
    @endforeach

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
