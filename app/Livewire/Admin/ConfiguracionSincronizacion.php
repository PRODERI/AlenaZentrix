<?php

namespace App\Livewire\Admin;

use App\Models\AjusteSincronizacion;
use App\Services\TenantService;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * Pestaña de Configuración «Sincronización»: activa o pausa la sincronización automática de Survey123.
 */
class ConfiguracionSincronizacion extends Component
{
    public bool $automatica = true;

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('admin.configuracion'), 403);

        $this->automatica = AjusteSincronizacion::automaticaActiva($this->empresaId());
    }

    public function guardar(): void
    {
        abort_unless(auth()->user()?->can('admin.configuracion'), 403);

        $empresa = $this->empresaId();

        if ($empresa === null) {
            Flux::toast(text: 'Tu usuario no tiene una empresa asignada.', variant: 'danger');

            return;
        }

        AjusteSincronizacion::query()->updateOrCreate(['company_id' => $empresa], ['automatica' => $this->automatica]);

        Flux::toast(
            text: $this->automatica ? 'Sincronización automática activada.' : 'Sincronización automática en pausa.',
            variant: 'success',
        );
    }

    public function render(): View
    {
        return view('livewire.admin.configuracion-sincronizacion');
    }

    private function empresaId(): ?string
    {
        return app(TenantService::class)->id() ?? auth()->user()?->company_id;
    }
}
