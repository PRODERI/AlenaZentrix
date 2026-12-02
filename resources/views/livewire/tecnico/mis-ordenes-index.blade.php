<div class="space-y-4">
    @php
        $pestanas = [
            \App\Livewire\Tecnico\MisOrdenesIndex::PENDIENTES => ['nombre' => 'Pendientes', 'activa' => 'border-amber-500 bg-amber-500 text-white shadow-sm', 'punto' => 'bg-amber-500'],
            \App\Livewire\Tecnico\MisOrdenesIndex::COMPLETADAS => ['nombre' => 'Completadas', 'activa' => 'border-green-600 bg-green-600 text-white shadow-sm', 'punto' => 'bg-green-500'],
        ];
        $conteo = $this->conteoPorPestana;
    @endphp

    <div>
        <flux:heading size="xl">Mis Órdenes</flux:heading>
        <flux:text class="mt-1 text-sm">Órdenes asignadas a ti que requieren atención.</flux:text>

        <nav class="mt-4 grid grid-cols-2 gap-1 rounded-xl border border-zinc-200 bg-zinc-100 p-1 sm:inline-grid dark:border-zinc-700 dark:bg-zinc-800" aria-label="Pestañas de órdenes" data-test="pestanas-mis-ordenes">
            @foreach ($pestanas as $clave => $opcion)
                @php $activa = $pestana === $clave; @endphp
                <button type="button" wire:click="$set('pestana', '{{ $clave }}')"
                    @if ($activa) aria-current="page" @endif
                    data-test="pestana-{{ $clave }}"
                    class="flex items-center justify-center gap-2 rounded-lg border px-3 py-2.5 text-sm font-semibold transition sm:px-4 sm:py-2
                        {{ $activa ? $opcion['activa'] : 'border-transparent text-zinc-600 hover:bg-white hover:text-zinc-900 dark:text-zinc-300 dark:hover:bg-zinc-700 dark:hover:text-white' }}">
                    <span class="size-2 shrink-0 rounded-full {{ $activa ? 'bg-white' : $opcion['punto'] }}" aria-hidden="true"></span>
                    {{ $opcion['nombre'] }}
                    <span class="rounded-full px-2 py-0.5 text-xs font-medium {{ $activa ? 'bg-white/25 text-white' : 'bg-zinc-200 text-zinc-700 dark:bg-zinc-700 dark:text-zinc-200' }}">{{ $conteo[$clave] }}</span>
                </button>
            @endforeach
        </nav>
    </div>

    <div class="mis-ordenes rounded-lg border-zinc-200 bg-white sm:border sm:p-4 dark:border-zinc-700 dark:bg-zinc-900 max-sm:bg-transparent max-sm:dark:bg-transparent">
        {{ $this->table }}
    </div>

    <x-filament-actions::modals />
</div>
