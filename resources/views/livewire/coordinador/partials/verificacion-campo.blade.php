{{--
    Respuestas del auditor en la visita de verificación (Visita de Calidad — Suspensiones) y sus fotos.
    Variables: $datosServicio (con 'verificacion', 'riesgo_visita', 'anomalias_medidor', 'categoria_campo'),
    $fotos (título => URLs).
--}}
<div class="space-y-6" x-data="{ open: false, src: '', etiqueta: '' }" @keydown.escape.window="open = false" data-test="verificacion-campo">
    @if ($datosServicio['riesgo_visita'] ?? false)
        <div class="rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800 dark:border-red-900/50 dark:bg-red-900/20 dark:text-red-300">
            <span class="font-semibold">Riesgo en la visita:</span> el auditor indicó que no era seguro hablar con el usuario o que se mostró hostil. Programa la próxima visita a este predio con acompañamiento.
        </div>
    @endif

    <div class="rounded-xl border border-zinc-200 bg-white p-6 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
        <div class="mb-3 flex flex-wrap items-center justify-between gap-2 border-b border-zinc-100 pb-3 dark:border-zinc-800">
            <h3 class="text-sm font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400">Verificación en campo</h3>
            @if (filled($datosServicio['categoria_campo'] ?? null))
                <span class="inline-flex items-center gap-1 rounded-full bg-zinc-100 px-2.5 py-0.5 text-xs text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300">
                    Categoría: <span class="font-semibold text-zinc-900 dark:text-white">{{ $datosServicio['categoria_campo'] }}</span>
                </span>
            @endif
        </div>

        <div class="divide-y divide-zinc-100 dark:divide-zinc-800">
            @foreach ($datosServicio['verificacion'] as $grupo => $filas)
                <div class="grid gap-x-6 gap-y-1 py-2.5 first:pt-0 last:pb-0 md:grid-cols-[9rem_1fr]">
                    <p class="pt-0.5 text-xs font-semibold uppercase tracking-wide text-zinc-500">{{ $grupo }}</p>
                    <dl class="grid grid-cols-2 gap-x-6 gap-y-2 text-sm lg:grid-cols-3">
                        @foreach ($filas as $fila)
                            <div>
                                <dt class="text-xs text-zinc-400">{{ $fila['etiqueta'] }}</dt>
                                <dd class="whitespace-pre-line font-medium text-zinc-900 dark:text-white">{{ $fila['valor'] }}</dd>
                            </div>
                        @endforeach
                        @if ($grupo === 'Medidor' && ! empty($datosServicio['anomalias_medidor']))
                            <div>
                                <dt class="text-xs text-zinc-400">Anomalías</dt>
                                <dd>
                                    @foreach ($datosServicio['anomalias_medidor'] as $nombreAnomalia)
                                        <span class="mr-1 inline-flex rounded-full bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-800 dark:bg-amber-900/30 dark:text-amber-300">{{ $nombreAnomalia }}</span>
                                    @endforeach
                                </dd>
                            </div>
                        @endif
                    </dl>
                </div>
            @endforeach
        </div>
    </div>

    @php
        $fotosVisita = collect($fotos)->flatMap(fn (array $urls, string $titulo) => collect(array_values($urls))->map(fn (string $url, int $indice) => [
            'url' => $url,
            'etiqueta' => count($urls) > 1 ? $titulo.' '.($indice + 1).'/'.count($urls) : $titulo,
        ]))->values();
    @endphp

    @if ($fotosVisita->isNotEmpty())
        <div class="rounded-xl border border-zinc-200 bg-white p-6 shadow-sm dark:border-zinc-700 dark:bg-zinc-900" data-test="fotos-visita">
            <h3 class="mb-4 border-b border-zinc-100 pb-3 text-sm font-semibold uppercase tracking-wide text-zinc-500 dark:border-zinc-800 dark:text-zinc-400">Fotos de la visita ({{ $fotosVisita->count() }} {{ $fotosVisita->count() === 1 ? 'foto' : 'fotos' }})</h3>
            <div class="grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-4">
                @foreach ($fotosVisita as $foto)
                    <figure>
                        <button type="button" @click="src = @js($foto['url']); etiqueta = @js($foto['etiqueta']); open = true"
                            class="group relative block w-full overflow-hidden rounded-xl border border-zinc-200 shadow-sm transition hover:shadow-md focus:outline-none focus:ring-2 focus:ring-blue-500 dark:border-zinc-700">
                            <img src="{{ $foto['url'] }}" alt="{{ $foto['etiqueta'] }}" loading="lazy" class="aspect-4/3 w-full object-cover transition duration-300 group-hover:scale-105">
                        </button>
                        <figcaption class="mt-1.5 text-center text-xs font-medium text-zinc-600 dark:text-zinc-400">{{ $foto['etiqueta'] }}</figcaption>
                    </figure>
                @endforeach
            </div>
        </div>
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
            <img :src="src" :alt="etiqueta" class="max-h-[80vh] max-w-full rounded-lg object-contain shadow-2xl">
            <p x-text="etiqueta" class="mt-2 text-center text-sm font-medium text-white"></p>
        </div>
    </div>
</div>
