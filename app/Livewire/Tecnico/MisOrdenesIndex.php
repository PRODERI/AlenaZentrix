<?php

namespace App\Livewire\Tecnico;

use App\Enums\EstadoAuditoria;
use App\Enums\EstadoOrden;
use App\Enums\PrioridadOrden;
use App\Enums\TipoServicio;
use App\Mail\OrdenIniciada;
use App\Models\OrdenJob;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Support\Enums\FontWeight;
use Filament\Tables;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Mis Órdenes')]
/**
 * Listado de órdenes activas para el técnico: incluye sus propias órdenes asignadas
 * y todas las órdenes de Vigilancia abiertas (sin técnico fijo).
 */
class MisOrdenesIndex extends Component implements HasActions, HasForms, HasTable
{
    use InteractsWithActions;
    use InteractsWithForms;
    use InteractsWithTable;

    /**
     * @var array<string, bool>
     */
    protected array $columnPresenceCache = [];

    public const PENDIENTES = 'pendientes';

    public const COMPLETADAS = 'completadas';

    /** Qué órdenes muestra la lista: las que aún requieren atención o las ya completadas. */
    #[Url]
    public string $pestana = self::PENDIENTES;

    public function mount(): void
    {
        $this->normalizarPestana();
    }

    /** Al cambiar de pestaña la lista vuelve a la primera página. */
    public function updatedPestana(): void
    {
        $this->normalizarPestana();
        $this->columnPresenceCache = [];
        $this->resetPage();
    }

    /**
     * Estados que se listan en cada pestaña.
     *
     * @return array<string, list<string>>
     */
    public static function estadosPorPestana(): array
    {
        return [
            self::PENDIENTES => [
                EstadoOrden::Pendiente->value,
                EstadoOrden::Asignada->value,
                EstadoOrden::EnProgreso->value,
                EstadoOrden::EnRevision->value,
                EstadoOrden::Rechazada->value,
            ],
            self::COMPLETADAS => [
                EstadoOrden::Completada->value,
            ],
        ];
    }

    /**
     * Cantidad de órdenes de cada pestaña, para mostrarla junto al nombre.
     *
     * @return array<string, int>
     */
    #[Computed]
    public function conteoPorPestana(): array
    {
        return array_map(
            fn (array $estados): int => $this->ordenesVisibles()->whereIn('estado', $estados)->count(),
            self::estadosPorPestana(),
        );
    }

    private function normalizarPestana(): void
    {
        if (! array_key_exists($this->pestana, self::estadosPorPestana())) {
            $this->pestana = self::PENDIENTES;
        }
    }

    /** @return list<string> */
    private function estadosDeLaPestana(): array
    {
        return self::estadosPorPestana()[$this->pestana] ?? self::estadosPorPestana()[self::PENDIENTES];
    }

    /**
     * Órdenes que el usuario puede ver: las asignadas a él y las vigilancias abiertas
     * (sin técnico fijo), o todas si tiene permiso para ver órdenes.
     *
     * @return Builder<OrdenJob>
     */
    private function ordenesVisibles(): Builder
    {
        $query = OrdenJob::query()->with(['reportes.auditoria']);

        if (! auth()->user()->can('ordenes.ver')) {
            $query->where(function (Builder $q): void {
                $q->where('personals_id', auth()->user()->personals_id)
                    ->orWhere('tipo_servicio', TipoServicio::Vigilancia->value);
            });
        }

        return $query;
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => $this->ordenesVisibles()->whereIn('estado', $this->estadosDeLaPestana()))
            ->columns([
                Tables\Columns\ViewColumn::make('tarjeta_movil')
                    ->label('')
                    ->view('livewire.tecnico.partials.orden-tarjeta-movil'),
                ...array_map(fn (Tables\Columns\Column $columna): Tables\Columns\Column => $columna->extraCellAttributes(['class' => 'columna-escritorio']), [
                    Tables\Columns\TextColumn::make('numero_orden')
                        ->label('N° Orden')
                        ->badge()
                        ->color('primary')
                        ->searchable()
                        ->sortable(),
                    Tables\Columns\TextColumn::make('tipo_servicio')
                        ->label('Servicio')
                        ->badge()
                        ->formatStateUsing(fn ($state) => $state instanceof TipoServicio ? $state->label() : $state)
                        ->color(fn ($state) => $state instanceof TipoServicio ? $state->color() : 'gray'),
                    Tables\Columns\TextColumn::make('contrato')
                        ->label('Contrato')
                        ->searchable()
                        ->visible(fn (): bool => $this->tableColumnHasData('contrato'))
                        ->placeholder('—'),
                    Tables\Columns\TextColumn::make('cliente')
                        ->label('Cliente / Referencia')
                        ->searchable()
                        ->visible(fn (): bool => $this->tableColumnHasData('cliente'))
                        ->placeholder('—'),
                    Tables\Columns\TextColumn::make('direccion')
                        ->label('Dirección')
                        ->searchable()
                        ->visible(fn (): bool => $this->tableColumnHasData('direccion'))
                        ->placeholder('—'),
                    Tables\Columns\TextColumn::make('estado')
                        ->label('Estado')
                        ->badge()
                        ->formatStateUsing(fn ($state) => $state instanceof EstadoOrden ? $state->label() : $state)
                        ->color(fn ($state) => $state instanceof EstadoOrden ? $state->color() : 'gray'),
                    Tables\Columns\TextColumn::make('prioridad')
                        ->label('Prioridad')
                        ->badge()
                        ->formatStateUsing(fn ($state) => $state instanceof PrioridadOrden ? $state->label() : $state)
                        ->color(fn ($state) => $state instanceof PrioridadOrden ? $state->color() : 'gray'),
                    Tables\Columns\TextColumn::make('fecha_limite')
                        ->label('Fecha Límite')
                        ->date('d/m/Y')
                        ->sortable()
                        ->color(fn (OrdenJob $record): ?string => match ($record->vencimiento()) {
                            'vencida' => 'danger',
                            'proxima' => 'warning',
                            default => null,
                        })
                        ->weight(fn (OrdenJob $record): ?FontWeight => $record->vencimiento() !== null ? FontWeight::SemiBold : null)
                        ->placeholder('—'),
                ]),
            ])
            ->recordClasses('orden-fila')
            ->headerActions([])
            ->actions(array_map(fn (Action $accion): Action => $this->botonTactil($accion), [
                Action::make('ver')
                    ->label('Ver')
                    ->icon('heroicon-o-eye')
                    ->color('gray')
                    ->visible(fn (OrdenJob $record): bool => $record->estado !== EstadoOrden::EnProgreso)
                    ->url(fn (OrdenJob $record): string => route('tecnico.ordenes.show', $record)),

                Action::make('iniciar')
                    ->label('Iniciar')
                    ->icon('heroicon-o-play')
                    ->color('warning')
                    ->requiresConfirmation()
                    ->modalHeading('Iniciar orden')
                    ->modalDescription(fn (OrdenJob $record): string => "¿Confirmas que vas a iniciar la atención de la orden {$record->numero_orden}?")
                    ->modalSubmitActionLabel('Sí, iniciar')
                    ->visible(fn (OrdenJob $record): bool => $record->estado === EstadoOrden::Asignada &&
                        $record->tipo_servicio !== TipoServicio::Vigilancia
                    )
                    ->action(function (OrdenJob $record): void {
                        $record->update(['estado' => EstadoOrden::EnProgreso]);
                        $this->notificarCreador($record);
                    }),

                Action::make('reportar')
                    ->label('Agregar Reporte')
                    ->icon('heroicon-o-clipboard-document-check')
                    ->color('primary')
                    ->visible(fn (OrdenJob $record): bool => $record->estado === EstadoOrden::EnProgreso &&
                        (
                            $record->tipo_servicio === TipoServicio::Vigilancia ||
                            $record->reportes()->doesntExist()
                        )
                    )
                    ->url(fn (OrdenJob $record): string => route('tecnico.ordenes.reportar', $record)),

                Action::make('cerrar_vigilancia')
                    ->label('Cerrar Vigilancia')
                    ->icon('heroicon-o-lock-closed')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading('Cerrar orden de vigilancia')
                    ->modalDescription(fn (OrdenJob $record): string => "¿Confirmas que deseas cerrar la vigilancia de la orden {$record->numero_orden}? No podrás agregar más reportes.")
                    ->modalSubmitActionLabel('Sí, cerrar vigilancia')
                    ->visible(fn (OrdenJob $record): bool => $record->tipo_servicio === TipoServicio::Vigilancia &&
                        $record->estado === EstadoOrden::EnProgreso
                    )
                    ->action(fn (OrdenJob $record) => $record->update(['estado' => EstadoOrden::EnRevision])),

                Action::make('editar_reporte')
                    ->label('Editar Reporte')
                    ->icon('heroicon-o-pencil-square')
                    ->color('danger')
                    ->visible(function (OrdenJob $record): bool {
                        // Vigilancia: la orden sigue activa y solo se corrigen los turnos marcados;
                        // sin turnos marcados no hay nada que editar (evita abrir una pantalla vacía).
                        if ($record->tipo_servicio === TipoServicio::Vigilancia) {
                            return $record->reportes->contains(fn ($r) => $r->requiere_correccion);
                        }

                        return $record->estado === EstadoOrden::Rechazada;
                    })
                    ->url(fn (OrdenJob $record): string => route('tecnico.ordenes.reporte.editar', $record)),

                Action::make('registrar_auditoria')
                    ->label('Registrar Auditoría')
                    ->icon('heroicon-o-shield-check')
                    ->color('warning')
                    ->visible(function (OrdenJob $record): bool {
                        if ($record->estado !== EstadoOrden::Completada || ! $record->requiereAuditoria()) {
                            return false;
                        }

                        return $record->reportes->contains(
                            fn ($r) => $r->auditoria?->estado === EstadoAuditoria::PendienteAuditoria
                        );
                    })
                    ->url(function (OrdenJob $record): string {
                        $auditoria = $record->reportes
                            ->first(fn ($r) => $r->auditoria?->estado === EstadoAuditoria::PendienteAuditoria)
                            ?->auditoria;

                        return route('tecnico.mis-ordenes.auditar', $auditoria).'?from=mis-ordenes';
                    }),
            ]))
            ->stackedOnMobile()
            ->emptyStateHeading(fn (): string => $this->pestana === self::COMPLETADAS ? 'Sin órdenes completadas' : 'Sin órdenes pendientes')
            ->emptyStateDescription(fn (): string => $this->pestana === self::COMPLETADAS ? 'Aún no tienes órdenes completadas.' : 'No tienes órdenes por atender en este momento.')
            ->emptyStateIcon('heroicon-o-clipboard-document-list')
            ->defaultSort(function ($query) {
                return $query
                    // 1. Las órdenes con estado 'en_revision' irán primero
                    ->orderByRaw("CASE WHEN estado = 'en_revision' THEN 1 ELSE 0 END DESC")
                    // 2. El resto de las órdenes se ordenarán por fecha de creación descendente
                    ->orderBy('created_at', 'desc');
            });
    }

    /** Botón con relleno; en el celular ocupa todo el ancho y es más alto para tocarlo fácil con el dedo. */
    private function botonTactil(Action $accion): Action
    {
        return $accion
            ->button()
            ->extraAttributes(['class' => 'max-sm:w-full max-sm:justify-center max-sm:py-3 max-sm:text-base']);
    }

    /** Notifica al coordinador que el técnico inició la atención de la orden. */
    protected function notificarCreador(OrdenJob $orden): void
    {
        $email = $orden->creadoPor?->email;
        $tecnico = $orden->personal;

        if (! $email || ! $tecnico) {
            return;
        }

        try {
            Mail::to($email)->send(new OrdenIniciada($orden, $tecnico));
        } catch (\Exception $e) {
            Log::error('No se pudo enviar notificación de orden iniciada.', [
                'orden' => $orden->numero_orden,
                'email' => $email,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /** verifica si la columna tiene datos disponibles */
    protected function tableColumnHasData(string $column): bool
    {
        if (array_key_exists($column, $this->columnPresenceCache)) {
            return $this->columnPresenceCache[$column];
        }

        $query = $this->getTable()->getQuery();

        if (! $query) {
            return $this->columnPresenceCache[$column] = false;
        }

        return $this->columnPresenceCache[$column] = (clone $query)
            ->whereNotNull($column)
            ->where($column, '!=', '')
            ->exists();
    }

    public function render(): View
    {
        return view('livewire.tecnico.mis-ordenes-index');
    }
}
