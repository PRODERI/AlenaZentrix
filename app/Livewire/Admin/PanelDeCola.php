<?php

namespace App\Livewire\Admin;

use App\Services\ColaDeTrabajos;
use App\Services\TenantService;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Cola de trabajos')]
/**
 * Lo que está esperando, programado, en proceso o fallido en la cola de trabajos de la empresa, con la opción de reintentar
 * los fallidos. Solo se ven los trabajos de la propia empresa.
 */
class PanelDeCola extends Component
{
    /** Minutos esperando sin que nadie lo tome a partir de los cuales se avisa que el proceso de la cola puede estar detenido. */
    private const MINUTOS_DE_ALERTA = 10;

    /** Filas que se dibujan de la lista de pendientes. */
    private const FILAS_VISIBLES = 100;

    public function mount(): void
    {
        $this->autorizar();
    }

    public function reintentar(string $uuid, ColaDeTrabajos $cola): void
    {
        $empresa = $this->autorizar();

        $cola->reintentar($uuid, $empresa)
            ? Flux::toast(text: 'El trabajo volvió a la cola.', variant: 'success')
            : Flux::toast(text: 'Ese trabajo ya no está en la lista de fallidos.', variant: 'warning');
    }

    public function reintentarTodos(ColaDeTrabajos $cola): void
    {
        $cantidad = $cola->reintentarTodos($this->autorizar());

        Flux::toast(text: $cantidad === 0 ? 'No hay trabajos fallidos.' : "{$cantidad} trabajo(s) volvieron a la cola.", variant: $cantidad === 0 ? 'warning' : 'success');
    }

    public function olvidar(string $uuid, ColaDeTrabajos $cola): void
    {
        $cola->olvidar($uuid, $this->autorizar())
            ? Flux::toast(text: 'El trabajo se quitó de la lista de fallidos.', variant: 'success')
            : Flux::toast(text: 'Ese trabajo ya no está en la lista de fallidos.', variant: 'warning');
    }

    public function render(ColaDeTrabajos $cola): View
    {
        $empresa = $this->autorizar();
        $pendientes = $cola->pendientes($empresa);
        $trabajos = $pendientes['trabajos'];

        $masAntiguo = $trabajos->where('estado', ColaDeTrabajos::ESPERANDO)->sortBy(fn (array $t): int => $t['disponible']->getTimestamp())->first();
        $minutosEsperando = $masAntiguo === null ? 0 : intdiv(now()->getTimestamp() - $masAntiguo['disponible']->getTimestamp(), 60);
        $fallidos = $cola->fallidos($empresa);

        return view('livewire.admin.panel-de-cola', [
            'cuenta' => [
                ColaDeTrabajos::ESPERANDO => $trabajos->where('estado', ColaDeTrabajos::ESPERANDO)->count(),
                ColaDeTrabajos::PROGRAMADO => $trabajos->where('estado', ColaDeTrabajos::PROGRAMADO)->count(),
                ColaDeTrabajos::EN_PROCESO => $trabajos->where('estado', ColaDeTrabajos::EN_PROCESO)->count(),
                'fallidos' => $fallidos->count(),
            ],
            'trabajos' => $trabajos->take(self::FILAS_VISIBLES),
            'totalPendientes' => $trabajos->count(),
            'delSistema' => $pendientes['del_sistema'],
            'hayMasEnLaCola' => $pendientes['leidos'] >= 2000,
            'fallidos' => $fallidos,
            'alertaDeEspera' => $minutosEsperando >= self::MINUTOS_DE_ALERTA ? $minutosEsperando : null,
            'filasVisibles' => self::FILAS_VISIBLES,
        ]);
    }

    private function autorizar(): string
    {
        abort_unless(auth()->user()?->can('admin.configuracion'), 403);

        $empresa = app(TenantService::class)->id() ?? auth()->user()?->company_id;
        abort_if($empresa === null, 403);

        return $empresa;
    }
}
