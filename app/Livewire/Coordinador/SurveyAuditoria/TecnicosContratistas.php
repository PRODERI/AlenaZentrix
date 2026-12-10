<?php

namespace App\Livewire\Coordinador\SurveyAuditoria;

use App\Models\Contratista;
use App\Models\TecnicoSurvey;
use App\Services\survey123\CatalogoDeTecnicos;
use App\Services\TenantService;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
#[Title('Técnicos y contratistas')]
/**
 * Catálogo de técnicos que reportan en Survey123: a cada uno se le asigna una vez su contratista. Si ya tiene una,
 * no se vuelve a pedir; solo se cambia a propósito, y cada asignación queda registrada con quién la hizo.
 */
class TecnicosContratistas extends Component
{
    use WithPagination;

    public const FILAS_POR_PAGINA = 10;

    /** '' = todos, 'sin' = sin contratista, o el id de una contratista. */
    #[Url(as: 'ver')]
    public string $filtro = 'sin';

    #[Url(as: 'buscar')]
    public string $buscar = '';

    public string $nuevaContratista = '';

    /** @var array<string, string> contratista elegida por técnico, para asignar */
    public array $eleccion = [];

    /** Técnico cuya contratista se está cambiando. */
    public ?string $cambiando = null;

    public string $contratistaNueva = '';

    public bool $corregirAnteriores = false;

    public ?string $renombrando = null;

    public string $nombreNuevo = '';

    public function mount(): void
    {
        $this->autorizar();

        if ($this->filtro === 'sin' && ! $this->tecnicos()->whereNull('contratista_id')->exists()) {
            $this->filtro = '';
        }
    }

    public function updated(string $propiedad): void
    {
        if (in_array($propiedad, ['filtro', 'buscar'], true)) {
            $this->resetPage();
        }
    }

    public function crearContratista(): void
    {
        $this->autorizar();

        $this->nuevaContratista = trim($this->nuevaContratista);
        $this->validate([
            'nuevaContratista' => ['required', 'string', 'max:255', Rule::unique('contratistas', 'nombre')->where('company_id', $this->empresaId())],
        ], [], ['nuevaContratista' => 'nombre de la contratista']);

        Contratista::query()->create(['company_id' => $this->empresaId(), 'nombre' => $this->nuevaContratista]);

        $this->reset('nuevaContratista');
        Flux::toast(text: 'Contratista creada.', variant: 'success');
    }

    public function renombrar(string $id): void
    {
        $this->renombrando = $id;
        $this->nombreNuevo = (string) $this->contratistas()->whereKey($id)->value('nombre');
        $this->resetValidation();
    }

    public function guardarNombre(): void
    {
        $this->autorizar();

        $contratista = $this->contratistas()->find($this->renombrando);
        abort_if($contratista === null, 404);
        $this->nombreNuevo = trim($this->nombreNuevo);
        $this->validate([
            'nombreNuevo' => ['required', 'string', 'max:255', Rule::unique('contratistas', 'nombre')->where('company_id', $this->empresaId())->ignore($contratista->id)],
        ], [], ['nombreNuevo' => 'nombre de la contratista']);

        $contratista->update(['nombre' => $this->nombreNuevo]);

        $this->reset('renombrando', 'nombreNuevo');
        Flux::toast(text: 'Nombre actualizado.', variant: 'success');
    }

    /** Primera asignación: el técnico no tenía contratista. */
    public function asignar(string $tecnicoId): void
    {
        $this->autorizar();

        $tecnico = $this->tecnicos()->find($tecnicoId);
        abort_if($tecnico === null, 404);
        $this->resetErrorBag("eleccion.{$tecnicoId}");

        if ($tecnico->contratista_id !== null) {
            Flux::toast(text: 'Este técnico ya tiene contratista. Usa «Cambiar» si hay que corregirla.', variant: 'warning');

            return;
        }

        $contratista = $this->contratistas()->find($this->eleccion[$tecnicoId] ?? '');

        if ($contratista === null) {
            $this->addError("eleccion.{$tecnicoId}", 'Elige una contratista.');

            return;
        }

        app(CatalogoDeTecnicos::class)->asignarContratista($tecnico, $contratista, auth()->user());

        unset($this->eleccion[$tecnicoId]);
        Flux::toast(text: "{$tecnico->nombre} quedó en {$contratista->nombre}.", variant: 'success');
    }

    public function cambiar(string $tecnicoId): void
    {
        $this->cambiando = $tecnicoId;
        $this->contratistaNueva = '';
        $this->corregirAnteriores = false;
        $this->resetValidation();
    }

    public function cancelarCambio(): void
    {
        $this->reset('cambiando', 'contratistaNueva', 'corregirAnteriores');
    }

    public function guardarCambio(): void
    {
        $this->autorizar();

        $tecnico = $this->tecnicos()->find($this->cambiando);
        abort_if($tecnico === null, 404);
        $this->resetErrorBag('contratistaNueva');
        $contratista = $this->contratistas()->find($this->contratistaNueva);

        if ($contratista === null || $contratista->id === $tecnico->contratista_id) {
            $this->addError('contratistaNueva', 'Elige una contratista distinta a la actual.');

            return;
        }

        $cambio = app(CatalogoDeTecnicos::class)->asignarContratista($tecnico, $contratista, auth()->user(), $this->corregirAnteriores);

        $this->cancelarCambio();
        Flux::toast(text: "{$tecnico->nombre} ahora está en {$contratista->nombre}. Registros actualizados: {$cambio->registros_actualizados}.", variant: 'success');
    }

    public function render(): View
    {
        $tecnicos = $this->tecnicos()
            ->with(['contratista', 'cambios' => fn ($q) => $q->with('usuario.personal')->limit(1)])
            ->withCount('registros')
            ->withMax('registros', 'fecha_registro')
            ->when($this->filtro === 'sin', fn (Builder $q) => $q->whereNull('contratista_id'))
            ->when(! in_array($this->filtro, ['', 'sin'], true), fn (Builder $q) => $q->where('contratista_id', $this->filtro))
            ->when(filled($this->buscar), fn (Builder $q) => $q->where('nombre', 'like', '%'.addcslashes(trim($this->buscar), '%_\\').'%'))
            ->orderBy('nombre')
            ->paginate(self::FILAS_POR_PAGINA);

        return view('livewire.coordinador.survey-auditoria.tecnicos-contratistas', [
            'tecnicosPagina' => $tecnicos,
            'listaDeContratistas' => $this->contratistas()->withCount('tecnicos')->orderBy('nombre')->get(),
            'sinContratista' => $this->tecnicos()->whereNull('contratista_id')->count(),
        ]);
    }

    /** @return Builder<TecnicoSurvey> */
    private function tecnicos(): Builder
    {
        return TecnicoSurvey::query()->withoutGlobalScopes()->where('tecnicos_survey.company_id', $this->empresaId());
    }

    /** @return Builder<Contratista> */
    private function contratistas(): Builder
    {
        return Contratista::query()->withoutGlobalScopes()->where('contratistas.company_id', $this->empresaId());
    }

    private function autorizar(): void
    {
        abort_unless(auth()->user()?->can('contratistas.asignar'), 403);
        abort_if($this->empresaId() === null, 403);
    }

    private function empresaId(): ?string
    {
        return app(TenantService::class)->id() ?? auth()->user()?->company_id;
    }
}
