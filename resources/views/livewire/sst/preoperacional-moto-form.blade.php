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
        @elseif ($inicioAbierto)
            <flux:button size="sm" icon="flag" :href="route('sst.preoperacional.cierre')" wire:navigate data-test="ir-a-cierre">Cierre de jornada</flux:button>
        @endif
    </div>

    @if (session('aviso_preoperacional'))
        <flux:callout variant="warning" icon="exclamation-triangle" :heading="session('aviso_preoperacional')" />
    @endif

    @if ($this->esCierre() && ! $inicioAbierto)
        <flux:callout variant="danger" icon="no-symbol" data-test="sin-inicio-abierto"
            heading="No tienes un preoperacional de inicio abierto."
            text="Para enviar el cierre primero debes enviar el preoperacional de inicio de la jornada." />
    @else
        @if ($this->esCierre())
            <flux:callout icon="information-circle"
                :heading="'Cierre de la jornada iniciada el '.$inicioAbierto->fecha->format('d/m/Y').' con la moto '.$inicioAbierto->placa.'.'" />
        @elseif ($yaInicioHoy)
            <flux:callout variant="success" icon="check-circle" heading="Ya enviaste el preoperacional de inicio de hoy." />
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
