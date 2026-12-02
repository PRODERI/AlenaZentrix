<div class="space-y-4">
    <div>
        <flux:heading size="xl">Mis Órdenes</flux:heading>
        <flux:text class="mt-1 text-sm">Órdenes asignadas a ti que requieren atención.</flux:text>
    </div>

    <div class="mis-ordenes rounded-lg border-zinc-200 bg-white sm:border sm:p-4 dark:border-zinc-700 dark:bg-zinc-900 max-sm:bg-transparent max-sm:dark:bg-transparent">
        {{ $this->table }}
    </div>

    <x-filament-actions::modals />
</div>
