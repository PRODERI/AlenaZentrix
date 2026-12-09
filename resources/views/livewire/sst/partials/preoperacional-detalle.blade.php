<div class="space-y-5 text-sm">
    <dl class="grid grid-cols-1 gap-x-6 gap-y-2 sm:grid-cols-2">
        @foreach ([
            'Registro' => $preoperacional->esInicio() ? 'Inicio' : 'Cierre',
            'Fecha' => $preoperacional->fecha->format('d/m/Y').' '.$preoperacional->horaCorta(),
            'Conductor' => $preoperacional->nombre_completo,
            'Cédula' => $preoperacional->cedula,
            'Cargo / Empresa' => $preoperacional->cargo_empresa,
            'Placa' => $preoperacional->placa,
            'Kilometraje' => number_format($preoperacional->kilometraje, 0, ',', '.').' km',
            'Jornada' => $estadoJornada,
            'Enviado' => $preoperacional->created_at->format('d/m/Y H:i'),
        ] as $etiqueta => $valor)
            <div>
                <dt class="text-xs text-zinc-500">{{ $etiqueta }}</dt>
                <dd class="font-medium">{{ $valor }}</dd>
            </div>
        @endforeach
        <div>
            <dt class="text-xs text-zinc-500">Ubicación</dt>
            <dd class="font-medium">
                @if ($preoperacional->tieneUbicacion())
                    <a href="{{ $preoperacional->urlDelMapa() }}" target="_blank" rel="noopener" class="text-sky-600 underline">Ver en el mapa</a>
                @else
                    <span class="text-amber-600">Sin ubicación</span>
                @endif
            </dd>
        </div>
    </dl>

    @if ($preoperacional->esInicio())
        <div class="space-y-3">
            @foreach (\App\Models\PreoperacionalMoto::REVISION as $grupo => $definicion)
                <div wire:key="grupo-{{ $grupo }}">
                    <div class="mb-1 font-semibold">{{ $definicion['nombre'] }}</div>
                    <ul class="divide-y divide-zinc-100 rounded-md border border-zinc-200 dark:divide-zinc-800 dark:border-zinc-700">
                        @foreach ($definicion['puntos'] as $punto => $nombre)
                            @php($cumple = ($preoperacional->revision[$grupo][$punto] ?? false) === true)
                            <li class="flex items-center justify-between px-3 py-1.5 {{ $cumple ? '' : 'bg-red-50 font-semibold text-red-700 dark:bg-red-950/40 dark:text-red-300' }}" wire:key="punto-{{ $grupo }}-{{ $punto }}">
                                <span>{{ $nombre }}</span>
                                <span>{{ $cumple ? '✔ Cumple' : '✘ No cumple' }}</span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endforeach
        </div>

        <div>
            <div class="mb-1 font-semibold">Observaciones / novedades</div>
            <p class="whitespace-pre-line text-zinc-700 dark:text-zinc-300">{{ filled($preoperacional->observaciones) ? $preoperacional->observaciones : 'Sin observaciones.' }}</p>
        </div>
    @endif

    <div>
        <div class="mb-1 font-semibold">Fotos</div>
        @if (count($fotos) > 0)
            <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
                @foreach ($fotos as $indice => $url)
                    <a href="{{ $url }}" target="_blank" rel="noopener" wire:key="foto-{{ $indice }}">
                        <img src="{{ $url }}" alt="Foto {{ $indice + 1 }}" class="h-28 w-full rounded-md border border-zinc-200 object-cover dark:border-zinc-700" loading="lazy">
                    </a>
                @endforeach
            </div>
        @else
            <p class="text-zinc-500">Sin fotos.</p>
        @endif
    </div>

    <div>
        <div class="mb-1 font-semibold">Firma</div>
        <img src="{{ $preoperacional->firma }}" alt="Firma del conductor" class="max-h-40 rounded-md border border-zinc-200 bg-white p-2 dark:border-zinc-700">
        <p class="mt-1 text-xs text-zinc-500">{{ \App\Models\PreoperacionalMoto::DECLARACION }}</p>
    </div>
</div>
