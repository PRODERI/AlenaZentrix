<div class="space-y-6">
    <div>
        <flux:heading size="lg">Sincronización</flux:heading>
        <flux:text class="mt-1 text-sm">
            Desactiva la sincronización automática cuando Survey123 esté en mantenimiento, para que el sistema no siga
            intentando traer registros. La sincronización manual sigue disponible y, al volver a activarla, todo continúa como estaba.
        </flux:text>
    </div>

    <form wire:submit="guardar" class="space-y-4">
        <div class="flex items-center justify-between gap-4 rounded-lg border border-zinc-200 p-4 dark:border-zinc-700">
            <div class="min-w-0">
                <div class="text-sm font-medium">Sincronización automática</div>
                <div class="text-xs text-zinc-500">Trae los registros nuevos de Survey123 cada cierto tiempo.</div>
            </div>
            <flux:switch wire:model="automatica" label="Activa" align="left" />
        </div>

        <flux:button type="submit" variant="primary" icon="check">Guardar</flux:button>
    </form>
</div>
