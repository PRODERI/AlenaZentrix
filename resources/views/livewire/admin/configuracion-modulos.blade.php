<div class="space-y-6">
    <div>
        <flux:heading size="lg">Módulos del menú</flux:heading>
        <flux:text class="mt-1 text-sm">
            Elige qué módulos de Operaciones se muestran. Un módulo desactivado desaparece del menú y tampoco se puede abrir
            escribiendo su dirección. No se borra nada: al volver a activarlo todo sigue como estaba.
        </flux:text>
    </div>

    <form wire:submit="guardar" class="space-y-4">
        <div class="divide-y divide-zinc-100 rounded-lg border border-zinc-200 dark:divide-zinc-800 dark:border-zinc-700">
            @foreach ($modulos as $codigo => $modulo)
                <div class="flex items-center justify-between gap-4 p-4" wire:key="modulo-{{ $codigo }}">
                    <div class="min-w-0">
                        <div class="text-sm font-medium">{{ $modulo['nombre'] }}</div>
                        <div class="text-xs text-zinc-500">{{ $modulo['detalle'] }}</div>
                    </div>
                    <flux:switch wire:model="visibles.{{ $codigo }}" label="Mostrar" align="left" />
                </div>
            @endforeach
        </div>

        <flux:text class="text-xs">Órdenes de Trabajo siempre se muestra: es la base del sistema.</flux:text>

        <flux:button type="submit" variant="primary" icon="check">Guardar</flux:button>
    </form>
</div>
