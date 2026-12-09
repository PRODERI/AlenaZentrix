<div class="space-y-6">
    <div>
        <flux:heading size="xl">SST — Preoperacionales de motocicleta</flux:heading>
        <flux:text class="mt-1 text-sm">Una fila por jornada (el inicio con su cierre). Haz clic en una para ver el detalle. Los indicadores son de hoy.</flux:text>
    </div>

    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        @foreach ([
            ['clave' => 'iniciaron', 'titulo' => 'Iniciaron hoy', 'color' => 'text-emerald-600'],
            ['clave' => 'sin_preoperacional', 'titulo' => 'Sin preoperacional hoy', 'color' => 'text-amber-600'],
            ['clave' => 'con_novedades', 'titulo' => 'Con No cumple hoy', 'color' => 'text-red-600'],
            ['clave' => 'abiertas', 'titulo' => 'Jornadas abiertas', 'color' => 'text-sky-600'],
        ] as $indicador)
            <div class="rounded-lg border border-zinc-200 p-4 dark:border-zinc-700" wire:key="indicador-{{ $indicador['clave'] }}" data-test="indicador-{{ $indicador['clave'] }}">
                <div class="text-xs text-zinc-500">{{ $indicador['titulo'] }}</div>
                <div class="mt-1 text-2xl font-semibold {{ $indicador['color'] }}">{{ $resumen[$indicador['clave']] }}</div>
            </div>
        @endforeach
    </div>

    {{ $this->table }}

    <x-filament-actions::modals />
</div>
