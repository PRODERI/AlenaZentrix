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

        {{-- Ubicación del celular: si no la da (permiso negado o sin GPS) se envía igual, sin coordenadas. --}}
        <div wire:ignore data-test="ubicacion"
            x-data="{
                estado: 'buscando',
                tomar() {
                    if (! navigator.geolocation) {
                        this.estado = 'sin';
                        return;
                    }

                    this.estado = 'buscando';
                    navigator.geolocation.getCurrentPosition(
                        (posicion) => {
                            $wire.latitud = Number(posicion.coords.latitude.toFixed(7));
                            $wire.longitud = Number(posicion.coords.longitude.toFixed(7));
                            this.estado = 'tomada';
                        },
                        () => {
                            $wire.latitud = null;
                            $wire.longitud = null;
                            this.estado = 'sin';
                        },
                        { enableHighAccuracy: true, timeout: 15000, maximumAge: 60000 },
                    );
                },
            }"
            x-init="tomar()"
            class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-zinc-200 px-3 py-2 text-sm dark:border-zinc-700">
            <span x-show="estado === 'buscando'" class="text-zinc-500">Tomando la ubicación del celular…</span>
            <span x-show="estado === 'tomada'" x-cloak class="text-emerald-600">✔ Ubicación tomada</span>
            <span x-show="estado === 'sin'" x-cloak class="text-amber-600">Sin ubicación: puedes enviar igual, o activa el GPS y reintenta.</span>
            <flux:button size="xs" icon="map-pin" x-show="estado === 'sin'" x-cloak x-on:click="tomar()">Reintentar ubicación</flux:button>
        </div>

        <form wire:submit="submit" class="space-y-6">
            {{ $this->form }}
        </form>
    @endif

    <x-filament-actions::modals />
</div>
