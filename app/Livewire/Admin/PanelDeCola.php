<?php

namespace App\Livewire\Admin;

use App\Jobs\GenerarZipPdfAuditoriasJob;
use App\Notifications\ZipPdfAuditoriasListoNotification;
use App\Services\ColaDeTrabajos;
use App\Services\TenantService;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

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

    /** Fallidos por página. */
    private const FALLIDOS_POR_PAGINA = 10;

    /** Acciones que piden confirmación en el modal. */
    private const ACCIONES = [
        'olvidar' => [
            'titulo' => 'Quitar de la lista de fallidos',
            'texto' => 'Este trabajo se quita de la lista y no se vuelve a ejecutar.',
            'boton' => 'Sí, olvidar',
            'peligro' => true,
        ],
        'olvidar-seleccion' => [
            'titulo' => 'Olvidar los trabajos seleccionados',
            'texto' => 'Los trabajos seleccionados se quitan de la lista de fallidos y no se vuelven a ejecutar.',
            'boton' => 'Sí, olvidar seleccionados',
            'peligro' => true,
        ],
        'olvidar-todos' => [
            'titulo' => 'Olvidar todos los fallidos',
            'texto' => 'Se quitan todos los trabajos fallidos de tu empresa, en todas las páginas, y no se vuelven a ejecutar.',
            'boton' => 'Sí, olvidar todos',
            'peligro' => true,
        ],
        'reintentar-todos' => [
            'titulo' => 'Reintentar todos los fallidos',
            'texto' => 'Todos los trabajos fallidos de tu empresa vuelven a ponerse en cola.',
            'boton' => 'Sí, reintentar todos',
            'peligro' => false,
        ],
    ];

    use WithPagination;

    /** @var array<int, string> uuid de los fallidos marcados */
    public array $seleccion = [];

    public ?string $accionPendiente = null;

    public ?string $uuidPendiente = null;

    public function mount(): void
    {
        $this->autorizar();
    }

    public function pedirConfirmacion(string $accion, ?string $uuid = null): void
    {
        $this->autorizar();

        if (! isset(self::ACCIONES[$accion])) {
            return;
        }

        if ($accion === 'olvidar-seleccion' && $this->seleccion === []) {
            return;
        }

        $this->accionPendiente = $accion;
        $this->uuidPendiente = $uuid;

        Flux::modal('confirmar-cola')->show();
    }

    public function confirmar(ColaDeTrabajos $cola): void
    {
        $accion = $this->accionPendiente;
        $uuid = $this->uuidPendiente;

        $this->accionPendiente = null;
        $this->uuidPendiente = null;
        Flux::modal('confirmar-cola')->close();

        match ($accion) {
            'olvidar' => $uuid === null ?: $this->olvidar($uuid, $cola),
            'olvidar-seleccion' => $this->olvidarSeleccion($cola),
            'olvidar-todos' => $this->olvidarTodos($cola),
            'reintentar-todos' => $this->reintentarTodos($cola),
            default => null,
        };
    }

    /** Marca o desmarca todos los fallidos de la página que se está viendo. */
    public function alternarPagina(ColaDeTrabajos $cola): void
    {
        $pagina = max(1, min($this->getPage(), (int) ceil($cola->fallidos($this->autorizar())->count() / self::FALLIDOS_POR_PAGINA)));
        $uuids = $cola->fallidos($this->autorizar())->forPage($pagina, self::FALLIDOS_POR_PAGINA)->pluck('uuid')->all();

        $this->seleccion = array_diff($uuids, $this->seleccion) === []
            ? array_values(array_diff($this->seleccion, $uuids))
            : array_values(array_unique([...$this->seleccion, ...$uuids]));
    }

    public function olvidarSeleccion(ColaDeTrabajos $cola): void
    {
        $this->avisarOlvidados($cola->olvidarVarios($this->seleccion, $this->autorizar()));
        $this->seleccion = [];
    }

    public function olvidarTodos(ColaDeTrabajos $cola): void
    {
        $this->avisarOlvidados($cola->olvidarVarios(null, $this->autorizar()));
        $this->seleccion = [];
        $this->resetPage();
    }

    private function avisarOlvidados(int $cantidad): void
    {
        $cantidad === 0
            ? Flux::toast(text: 'No había trabajos fallidos que quitar.', variant: 'warning')
            : Flux::toast(text: "{$cantidad} trabajo(s) se quitaron de la lista de fallidos.", variant: 'success');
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
        $pagina = max(1, min($this->getPage(), (int) ceil($fallidos->count() / self::FALLIDOS_POR_PAGINA)));
        $fallidosPaginados = new LengthAwarePaginator(
            $fallidos->forPage($pagina, self::FALLIDOS_POR_PAGINA)->values(),
            $fallidos->count(),
            self::FALLIDOS_POR_PAGINA,
            $pagina,
            ['path' => Paginator::resolveCurrentPath()],
        );

        return view('livewire.admin.panel-de-cola', [
            'cuenta' => [
                ColaDeTrabajos::ESPERANDO => $trabajos->where('estado', ColaDeTrabajos::ESPERANDO)->count(),
                ColaDeTrabajos::PROGRAMADO => $trabajos->where('estado', ColaDeTrabajos::PROGRAMADO)->count(),
                ColaDeTrabajos::EN_PROCESO => $trabajos->where('estado', ColaDeTrabajos::EN_PROCESO)->count(),
                'fallidos' => $fallidos->count(),
            ],
            'accion' => self::ACCIONES[$this->accionPendiente] ?? null,
            'fallidosPaginados' => $fallidosPaginados,
            'trabajos' => $trabajos->take(self::FILAS_VISIBLES),
            'totalPendientes' => $trabajos->count(),
            'delSistema' => $pendientes['del_sistema'],
            'hayMasEnLaCola' => $pendientes['leidos'] >= 2000,
            'fallidos' => $fallidos,
            'alertaDeEspera' => $minutosEsperando >= self::MINUTOS_DE_ALERTA ? $minutosEsperando : null,
            'filasVisibles' => self::FILAS_VISIBLES,
            'zipsListos' => $this->zipsListos(),
        ]);
    }

    /** Marca como leído el aviso de ese ZIP y abre su descarga, que borra el archivo al enviarlo. */
    public function descargarZip(string $notificacionId): mixed
    {
        $this->autorizar();

        $zip = $this->zipsListos()->firstWhere('id', $notificacionId);

        if ($zip === null) {
            Flux::toast(text: 'Ese ZIP ya se descargó o se borró.', variant: 'warning');

            return null;
        }

        auth()->user()->unreadNotifications()->whereKey($notificacionId)->first()?->markAsRead();

        return $this->redirect(URL::temporarySignedRoute('operaciones.survey-auditoria.zip-descarga', now()->addMinutes(5), ['path' => $zip['ruta']]));
    }

    /**
     * ZIP de PDF de auditoría que generó el usuario y que aún esperan su descarga, del más nuevo al más viejo. Sale de los avisos
     * sin leer cuyo archivo sigue en el disco: al descargarlo se borra y deja de aparecer.
     *
     * @return Collection<int, array{id: string, ruta: string, cantidad: int, omitidos: int, tamano: string, creado: Carbon}>
     */
    private function zipsListos(): Collection
    {
        $disco = Storage::disk('local');
        $carpeta = GenerarZipPdfAuditoriasJob::CARPETA.'/'.auth()->id().'/';

        return auth()->user()->unreadNotifications()
            ->where('type', ZipPdfAuditoriasListoNotification::class)
            ->latest()
            ->get()
            ->map(function (DatabaseNotification $aviso) use ($disco, $carpeta): ?array {
                parse_str((string) parse_url((string) ($aviso->data['url'] ?? ''), PHP_URL_QUERY), $consulta);
                $ruta = is_string($consulta['path'] ?? null) ? $consulta['path'] : '';

                if (! str_starts_with($ruta, $carpeta) || str_contains($ruta, '..') || ! $disco->exists($ruta)) {
                    return null;
                }

                return [
                    'id' => $aviso->id,
                    'ruta' => $ruta,
                    'cantidad' => (int) ($aviso->data['cantidad'] ?? 0),
                    'omitidos' => (int) ($aviso->data['omitidos'] ?? 0),
                    'tamano' => number_format($disco->size($ruta) / 1048576, 1, ',', '.').' MB',
                    'creado' => $aviso->created_at,
                ];
            })
            ->filter()
            ->values();
    }

    private function autorizar(): string
    {
        abort_unless(auth()->user()?->can('admin.configuracion'), 403);

        $empresa = app(TenantService::class)->id() ?? auth()->user()?->company_id;
        abort_if($empresa === null, 403);

        return $empresa;
    }
}
