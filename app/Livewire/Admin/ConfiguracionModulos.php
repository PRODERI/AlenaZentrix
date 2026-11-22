<?php

namespace App\Livewire\Admin;

use App\Models\AjusteModulos;
use App\Services\TenantService;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * Pestaña de Configuración «Módulos del menú»: qué módulos de Operaciones se muestran a la empresa.
 */
class ConfiguracionModulos extends Component
{
    /** @var array<string, bool> módulo => visible */
    public array $visibles = [];

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('admin.configuracion'), 403);

        $ocultos = AjusteModulos::ocultosDe($this->empresaId());

        $this->visibles = collect(AjusteModulos::MODULOS)
            ->mapWithKeys(fn (array $modulo, string $codigo): array => [$codigo => ! in_array($codigo, $ocultos, true)])
            ->all();
    }

    public function guardar(): void
    {
        abort_unless(auth()->user()?->can('admin.configuracion'), 403);

        $empresa = $this->empresaId();

        if ($empresa === null) {
            Flux::toast(text: 'Tu usuario no tiene una empresa asignada.', variant: 'danger');

            return;
        }

        $ocultos = collect(array_keys(AjusteModulos::MODULOS))
            ->reject(fn (string $codigo): bool => (bool) ($this->visibles[$codigo] ?? true))
            ->values()->all();

        AjusteModulos::query()->updateOrCreate(['company_id' => $empresa], ['ocultos' => $ocultos]);

        Flux::toast(text: 'Listo. El menú se actualiza al recargar la página.', variant: 'success');
    }

    public function render(): View
    {
        return view('livewire.admin.configuracion-modulos', ['modulos' => AjusteModulos::MODULOS]);
    }

    private function empresaId(): ?string
    {
        return app(TenantService::class)->id() ?? auth()->user()?->company_id;
    }
}
