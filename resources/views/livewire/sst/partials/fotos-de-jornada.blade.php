{{-- Galería de fotos de un registro de la jornada; cada una se abre a tamaño completo en el visor de la página. --}}
@if (count($fotos) > 0)
    <div class="mt-3 grid grid-cols-2 gap-3 {{ $prefijo === 'inicio' ? 'md:grid-cols-4' : '' }}">
        @foreach ($fotos as $indice => $url)
            <button type="button" @click="src = @js($url); abierta = true" wire:key="foto-{{ $prefijo }}-{{ $indice }}"
                class="block overflow-hidden rounded-lg border border-zinc-200 focus:outline-none focus:ring-2 focus:ring-sky-500 dark:border-zinc-700">
                <img src="{{ $url }}" alt="Foto {{ $indice + 1 }} del {{ $prefijo }}" class="h-40 w-full object-cover transition hover:opacity-80" loading="lazy">
            </button>
        @endforeach
    </div>
@else
    <p class="mt-2 text-sm text-zinc-500">Sin fotos.</p>
@endif
