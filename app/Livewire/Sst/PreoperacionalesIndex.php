<?php

namespace App\Livewire\Sst;

use App\Exports\PreoperacionalesMotoExport;
use App\Http\Controllers\Sst\PreoperacionalFotoController;
use App\Models\PreoperacionalMoto;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Tables;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Maatwebsite\Excel\Excel as TipoExcel;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Panel de SST: indicadores del día, historial de preoperacionales de motocicleta con filtros, detalle y Excel.
 */
#[Layout('layouts.app')]
#[Title('SST — Preoperacionales')]
class PreoperacionalesIndex extends Component implements HasActions, HasForms, HasTable
{
    use InteractsWithActions;
    use InteractsWithForms;
    use InteractsWithTable;

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('sst.ver'), 403);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(PreoperacionalMoto::query()->with('cierre'))
            ->columns([
                Tables\Columns\TextColumn::make('fecha')->label('Fecha')->date('d/m/Y')->sortable(),
                Tables\Columns\TextColumn::make('tipo')->label('Registro')->badge()
                    ->formatStateUsing(fn (string $state): string => $state === PreoperacionalMoto::INICIO ? 'Inicio' : 'Cierre')
                    ->color(fn (string $state): string => $state === PreoperacionalMoto::INICIO ? 'info' : 'gray'),
                Tables\Columns\TextColumn::make('nombre_completo')->label('Conductor')->sortable(),
                Tables\Columns\TextColumn::make('cedula')->label('Cédula')
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('placa')->label('Placa')->sortable(),
                Tables\Columns\TextColumn::make('kilometraje')->label('Kilometraje')
                    ->numeric(thousandsSeparator: '.')->suffix(' km')->sortable(),
                Tables\Columns\TextColumn::make('estado_jornada')->label('Jornada')->badge()
                    ->state(fn (PreoperacionalMoto $record): string => self::estadoDeJornada($record))
                    ->color(fn (string $state): string => $state === 'Abierta' ? 'warning' : 'success'),
                Tables\Columns\TextColumn::make('con_novedades')->label('Novedades')->badge()
                    ->state(fn (PreoperacionalMoto $record): string => $record->con_novedades
                        ? 'No cumple ('.count($record->puntosNoCumple()).')'
                        : ($record->esInicio() ? 'Sin novedades' : '—'))
                    ->color(fn (PreoperacionalMoto $record): string => $record->con_novedades ? 'danger' : 'gray'),
                Tables\Columns\TextColumn::make('ubicacion')->label('Ubicación')
                    ->state(fn (PreoperacionalMoto $record): string => $record->tieneUbicacion() ? 'Ver en el mapa' : 'Sin ubicación')
                    ->url(fn (PreoperacionalMoto $record): ?string => $record->urlDelMapa(), shouldOpenInNewTab: true)
                    ->color(fn (PreoperacionalMoto $record): string => $record->tieneUbicacion() ? 'info' : 'warning'),
                Tables\Columns\TextColumn::make('created_at')->label('Enviado')->dateTime('d/m/Y H:i')->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                Tables\Filters\SelectFilter::make('tipo')->label('Registro')
                    ->options([PreoperacionalMoto::INICIO => 'Inicio', PreoperacionalMoto::CIERRE => 'Cierre']),
                Tables\Filters\SelectFilter::make('user_id')->label('Técnico')
                    ->options(fn (): array => PreoperacionalMoto::query()
                        ->selectRaw('user_id, max(nombre_completo) as nombre')
                        ->groupBy('user_id')->orderBy('nombre')
                        ->pluck('nombre', 'user_id')->all())
                    ->searchable(),
                Tables\Filters\Filter::make('placa')
                    ->schema([Forms\Components\TextInput::make('placa')->label('Placa')])
                    ->query(fn (Builder $query, array $data): Builder => $query->when(
                        filled($data['placa'] ?? null),
                        fn (Builder $q): Builder => $q->where('placa', 'like', '%'.mb_strtoupper(trim($data['placa'])).'%'),
                    ))
                    ->indicateUsing(fn (array $data): ?string => filled($data['placa'] ?? null) ? 'Placa: '.mb_strtoupper($data['placa']) : null),
                Tables\Filters\TernaryFilter::make('con_novedades')->label('Con novedades')
                    ->trueLabel('Con No cumple')->falseLabel('Sin novedades'),
                Tables\Filters\Filter::make('abiertas')->label('Solo jornadas abiertas')->toggle()
                    ->query(fn (Builder $query): Builder => $query->abiertos()),
                Tables\Filters\Filter::make('fecha')
                    ->schema([
                        Forms\Components\DatePicker::make('desde')->label('Desde'),
                        Forms\Components\DatePicker::make('hasta')->label('Hasta'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['desde'] ?? null, fn (Builder $q, string $desde): Builder => $q->whereDate('fecha', '>=', $desde))
                        ->when($data['hasta'] ?? null, fn (Builder $q, string $hasta): Builder => $q->whereDate('fecha', '<=', $hasta)))
                    ->indicateUsing(function (array $data): array {
                        $indicadores = [];

                        if ($data['desde'] ?? null) {
                            $indicadores[] = 'Desde '.date('d/m/Y', strtotime($data['desde']));
                        }

                        if ($data['hasta'] ?? null) {
                            $indicadores[] = 'Hasta '.date('d/m/Y', strtotime($data['hasta']));
                        }

                        return $indicadores;
                    }),
            ])
            ->headerActions([
                Action::make('exportar_excel')
                    ->label('Exportar Excel')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->action(function (): BinaryFileResponse {
                        abort_unless(auth()->user()?->can('sst.ver'), 403);

                        return Excel::download(
                            new PreoperacionalesMotoExport($this->getFilteredTableQuery()),
                            'preoperacionales-moto-'.now()->format('Ymd-His').'.xlsx',
                            TipoExcel::XLSX,
                        );
                    }),
            ])
            ->recordActions([
                Action::make('ver')
                    ->label('Ver')
                    ->icon('heroicon-o-eye')
                    ->modalHeading(fn (PreoperacionalMoto $record): string => 'Preoperacional de '.($record->esInicio() ? 'inicio' : 'cierre').' — '.$record->placa)
                    ->modalWidth('3xl')
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Cerrar')
                    ->authorize(fn (): bool => auth()->user()?->can('sst.ver') ?? false)
                    ->modalContent(fn (PreoperacionalMoto $record): View => view('livewire.sst.partials.preoperacional-detalle', [
                        'preoperacional' => $record,
                        'estadoJornada' => self::estadoDeJornada($record),
                        'fotos' => collect($record->fotos ?? [])->keys()
                            ->map(fn (int $indice): string => PreoperacionalFotoController::urlTemporal($record, $indice))->all(),
                    ])),
            ]);
    }

    /** «Abierta» o «Cerrada · N km». */
    public static function estadoDeJornada(PreoperacionalMoto $preoperacional): string
    {
        $cierre = $preoperacional->esInicio() ? $preoperacional->cierre : $preoperacional;

        return $cierre === null
            ? 'Abierta'
            : 'Cerrada · '.number_format((int) $cierre->km_recorridos, 0, ',', '.').' km';
    }

    /**
     * Indicadores del día (hoy en Colombia) para la empresa en sesión.
     *
     * @return array{iniciaron: int, sin_preoperacional: int, con_novedades: int, abiertas: int}
     */
    public function resumen(): array
    {
        $hoy = PreoperacionalMoto::hoy()->toDateString();

        $iniciaron = PreoperacionalMoto::query()->inicios()->whereDate('fecha', $hoy)->distinct()->pluck('user_id');

        $sinPreoperacional = User::query()
            ->permission('sst.preoperacional')
            ->withoutPermission('ordenes.ver')
            ->where('is_superadmin', false)
            ->where('estado', true)
            ->whereNotIn('id', $iniciaron)
            ->count();

        return [
            'iniciaron' => $iniciaron->count(),
            'sin_preoperacional' => $sinPreoperacional,
            'con_novedades' => PreoperacionalMoto::query()->inicios()->whereDate('fecha', $hoy)->where('con_novedades', true)->count(),
            'abiertas' => PreoperacionalMoto::query()->abiertos()->count(),
        ];
    }

    public function render(): View
    {
        return view('livewire.sst.preoperacionales-index', ['resumen' => $this->resumen()]);
    }
}
