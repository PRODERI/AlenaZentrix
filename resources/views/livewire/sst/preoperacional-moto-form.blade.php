<div class="mx-auto max-w-3xl space-y-6">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <flux:heading size="xl">
                {{ $this->esCierre() ? 'Preoperacional motocicleta — Kilometraje al finalizar la operación' : 'Preoperacional motocicleta — Inicio' }}
            </flux:heading>
            <flux:text class="mt-1 text-sm">SG-SST</flux:text>
        </div>

        @if ($this->esCierre())
            <flux:button size="sm" icon="arrow-left" :href="route('sst.preoperacional.inicio')" wire:navigate>Inicio de jornada</flux:button>
        @endif
    </div>

    @if (session('aviso_preoperacional'))
        <flux:callout variant="warning" icon="exclamation-triangle" :heading="session('aviso_preoperacional')" />
    @endif

    @if ($this->esCierre() && ! $inicioAbierto)
        <flux:callout variant="danger" icon="no-symbol" data-test="sin-inicio-abierto"
            heading="No tienes un preoperacional de inicio abierto."
            text="Para enviar el cierre primero debes enviar el preoperacional de inicio de la jornada." />
    @elseif (! $this->esCierre() && $inicioAbierto)
        <flux:callout variant="warning" icon="flag" data-test="jornada-abierta"
            :heading="'Tienes abierta la jornada del '.$inicioAbierto->fecha->format('d/m/Y').' con la moto '.$inicioAbierto->placa.'.'"
            text="Envía su cierre con el kilometraje final antes de iniciar una nueva jornada.">
            <x-slot name="actions">
                <flux:button size="sm" variant="primary" icon="flag" :href="route('sst.preoperacional.cierre')" wire:navigate>Enviar el cierre</flux:button>
            </x-slot>
        </flux:callout>
    @else
        @if ($this->esCierre())
            <flux:callout icon="information-circle"
                :heading="'Cierre de la jornada iniciada el '.$inicioAbierto->fecha->format('d/m/Y').' con la moto '.$inicioAbierto->placa.'.'" />
        @elseif ($yaInicioHoy)
            <flux:callout variant="success" icon="check-circle" heading="Ya enviaste y cerraste la jornada de hoy. Si vas a usar otra moto, envía un nuevo inicio." />
        @endif

        <form wire:submit="submit" class="space-y-6">
            {{ $this->form }}

            <div class="flex justify-end">
                <flux:button type="submit" variant="primary" icon="paper-airplane" wire:loading.attr="disabled">
                    {{ $this->esCierre() ? 'Enviar cierre' : 'Enviar preoperacional' }}
                </flux:button>
            </div>
        </form>
    @endif

    <x-filament-actions::modals />
</div>
