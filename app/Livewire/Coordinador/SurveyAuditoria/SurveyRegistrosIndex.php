<?php

namespace App\Livewire\Coordinador\SurveyAuditoria;

use App\Enums\ConclusionAuditoria;
use App\Enums\EstadoSurveyRegistro;
use App\Exports\SurveyAuditoria\SurveyAuditoriaExport;
use App\Jobs\GenerarZipPdfAuditoriasJob;
use App\Jobs\SincronizarSurvey123Job;
use App\Models\personals;
use App\Models\SurveyRegistro;
use App\Notifications\ZipPdfAuditoriasListoNotification;
use App\Services\coordinador\AsignarAuditoriaSurveyService;
use App\Services\survey123\EliminadorDeRegistros;
use App\Services\survey123\EstadoSincronizacion;
use App\Services\survey123\SaludDeSincronizacion;
use App\Services\TenantService;
use DomainException;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Support\Enums\Alignment;
use Filament\Tables;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Maatwebsite\Excel\Excel as TipoExcel;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

#[Layout('layouts.app')]
#[Title('Auditoría de Suspensiones')]
/**
 * Registros de suspensiones reportados en Survey123, con la opción de asignarlos
 * a un auditor de campo (orden de Visita de Calidad — Suspensiones).
 */
class SurveyRegistrosIndex extends Component implements HasActions, HasForms, HasTable
{
    use InteractsWithActions;
    use InteractsWithForms;
    use InteractsWithTable;

    public const EJECUTADAS = 'ejecutadas';

    public const NO_EJECUTADAS = 'no_ejecutadas';

    /** Qué suspensiones muestra la lista: las ejecutadas (vista principal) o las no ejecutadas. */
    #[Url]
    public string $vista = self::EJECUTADAS;

    /** Se pidió un ZIP de PDF en esta sesión: la pantalla consulta cada 5 s hasta que esté listo. */
    public bool $esperandoZip = false;

    public function mount(): void
    {
        if (! in_array($this->vista, [self::EJECUTADAS, self::NO_EJECUTADAS], true)) {
            $this->vista = self::EJECUTADAS;
        }
    }

    public function esNoEjecutadas(): bool
    {
        return $this->vista === self::NO_EJECUTADAS;
    }

    /**
     * Las suspensiones de la vista. Las ejecutadas incluyen las que no dicen si se ejecutaron, para que no se pierdan.
     *
     * @param  Builder<SurveyRegistro>  $query
     * @return Builder<SurveyRegistro>
     */
    public static function deLaVista(Builder $query, string $vista): Builder
    {
        return $vista === self::NO_EJECUTADAS
            ? $query->where('suspension_ejecutada', false)
            : $query->where(fn (Builder $q) => $q->where('suspension_ejecutada', true)->orWhereNull('suspension_ejecutada'));
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(self::deLaVista(SurveyRegistro::query()->with(['ordenes', 'ultimaOrdenCampo', 'ultimaRevisionIA', 'ultimaDecision'])->conReconexion()->conMunicipio(), $this->vista))
            ->columns([
                Tables\Columns\TextColumn::make('orden_trabajo')
                    ->label('OT')
                    ->searchable()
                    ->sortable()
                    ->badge()
                    ->color('primary')
                    ->url(fn (SurveyRegistro $record): string => route('operaciones.survey-auditoria.show', $record)),
                Tables\Columns\TextColumn::make('contrato')
                    ->label('Contrato')
                    ->searchable(),
                Tables\Columns\TextColumn::make('municipio')
                    ->label('Municipio')
                    ->placeholder('—')
                    ->toggleable(),
                Tables\Columns\TextColumn::make('tecnico')
                    ->label('Técnico')
                    ->formatStateUsing(fn (?string $state): ?string => $state === null
                        ? null
                        : mb_convert_case(trim(str_replace('_', ' ', $state)), MB_CASE_TITLE))
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('fecha_registro')
                    ->label('Fecha de registro')
                    ->dateTime('d/m/Y h:i a')
                    ->sortable(),
                Tables\Columns\TextColumn::make('categoria')
                    ->label('Categoría')
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->formatStateUsing(fn (?string $state): string => $state ? ucfirst($state) : '—'),
                Tables\Columns\TextColumn::make('motivo_no_ejecucion')
                    ->label('Motivo de no ejecución')
                    ->visible(fn (): bool => $this->esNoEjecutadas())
                    ->formatStateUsing(fn (?string $state): string => SurveyRegistro::MOTIVOS[$state] ?? ($state ?: '—'))
                    ->placeholder('—'),
                Tables\Columns\TextColumn::make('metodo_suspension')
                    ->label('Método')
                    ->visible(fn (): bool => ! $this->esNoEjecutadas())
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->formatStateUsing(fn (?string $state): string => self::METODOS[$state] ?? '—'),
                Tables\Columns\TextColumn::make('serie_medidor')
                    ->label('Serie medidor')
                    ->visible(fn (): bool => ! $this->esNoEjecutadas())
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->placeholder('—'),
                Tables\Columns\TextColumn::make('lectura_medidor')
                    ->label('Lectura')
                    ->visible(fn (): bool => ! $this->esNoEjecutadas())
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->placeholder('—'),
                Tables\Columns\TextColumn::make('estado')
                    ->label('Estado')
                    ->badge()
                    ->formatStateUsing(fn (EstadoSurveyRegistro $state): string => $state->label())
                    ->color(fn (EstadoSurveyRegistro $state): string => $state->color()),
                Tables\Columns\TextColumn::make('revision_ia')
                    ->label('Revisión')
                    ->badge()
                    ->state(fn (SurveyRegistro $record): string => match (true) {
                        $record->ultimaRevisionIA === null => 'Sin revisar',
                        $record->ultimaRevisionIA->con_observaciones => 'Con observaciones',
                        default => 'Sin observaciones',
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'Con observaciones' => 'warning',
                        'Sin observaciones' => 'success',
                        default => 'gray',
                    }),
                Tables\Columns\TextColumn::make('decision')
                    ->label('Decisión')
                    ->badge()
                    ->state(fn (SurveyRegistro $record): string => match (true) {
                        $this->correccionRecibida($record) => 'Corrección recibida',
                        $record->ultimaDecision === null => 'Sin decisión',
                        default => $record->ultimaDecision->conclusion->label(),
                    })
                    ->color(fn (SurveyRegistro $record): string => match (true) {
                        $this->correccionRecibida($record) => 'info',
                        default => $record->ultimaDecision?->conclusion->color() ?? 'gray',
                    }),
                Tables\Columns\TextColumn::make('resultado_campo')
                    ->label('Resultado de campo')
                    ->badge()
                    ->state(fn (SurveyRegistro $record): string => $record->resultadoDeCampo())
                    ->formatStateUsing(fn (string $state): string => $state === SurveyRegistro::CAMPO_SIN_VISITA ? '—' : SurveyRegistro::RESULTADOS_CAMPO[$state])
                    ->tooltip(fn (SurveyRegistro $record): ?string => $record->resultadoDeCampo() === SurveyRegistro::CAMPO_SIN_VISITA ? 'Sin asignar a campo' : null)
                    ->color(fn (string $state): string => match ($state) {
                        SurveyRegistro::CAMPO_POSITIVO => 'success',
                        SurveyRegistro::CAMPO_NEGATIVO => 'danger',
                        SurveyRegistro::CAMPO_PENDIENTE, SurveyRegistro::CAMPO_NO_CONCLUYENTE => 'warning',
                        default => 'gray',
                    }),
                Tables\Columns\TextColumn::make('reconexion')
                    ->label('Reconexión')
                    ->badge()
                    ->state(fn (SurveyRegistro $record): string => $record->textoDeReconexion())
                    ->color(fn (SurveyRegistro $record): string => match ($record->estadoDeReconexion()) {
                        SurveyRegistro::RECONECTADO => 'danger',
                        SurveyRegistro::INTENTO_RECONEXION => 'warning',
                        default => 'gray',
                    })
                    ->description(fn (SurveyRegistro $record): ?string => $record->estadoDeReconexion() === SurveyRegistro::RECONECTADO
                        && $record->resultadoDeCampo() === SurveyRegistro::CAMPO_PENDIENTE
                            ? 'Tiene una visita pendiente'
                            : null),
                Tables\Columns\TextColumn::make('total_errores')
                    ->label('Errores ✖')
                    ->badge()
                    ->color(fn (int $state): string => $state > 0 ? 'danger' : 'gray')
                    ->sortable(),
                Tables\Columns\TextColumn::make('total_alertas')
                    ->label('Alertas ⚠')
                    ->badge()
                    ->color(fn (int $state): string => $state > 0 ? 'warning' : 'gray')
                    ->sortable(),
            ])
            ->filters([
                Tables\Filters\TernaryFilter::make('con_errores')
                    ->label('Con errores')
                    ->queries(
                        true: fn ($query) => $query->where('total_errores', '>', 0),
                        false: fn ($query) => $query->where('total_errores', 0),
                    ),
                Tables\Filters\SelectFilter::make('revision_ia')
                    ->label('Revisión de fotos')
                    ->options([
                        'sin_revisar' => 'Sin revisar',
                        'con_observaciones' => 'Con observaciones',
                        'sin_observaciones' => 'Sin observaciones',
                    ])
                    ->query(fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                        'sin_revisar' => $query->whereDoesntHave('revisionesIA'),
                        'con_observaciones' => $query->whereHas('ultimaRevisionIA', fn (Builder $q) => $q->where('con_observaciones', true)),
                        'sin_observaciones' => $query->whereHas('ultimaRevisionIA', fn (Builder $q) => $q->where('con_observaciones', false)),
                        default => $query,
                    }),
                Tables\Filters\SelectFilter::make('decision')
                    ->label('Decisión')
                    ->options(['sin_decision' => 'Sin decisión', 'correccion_recibida' => 'Corrección recibida (por verificar)', 'esperando_correccion' => 'Esperando la corrección'] + ConclusionAuditoria::opciones())
                    ->query(fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                        null, '' => $query,
                        'sin_decision' => $query->whereDoesntHave('decisiones'),
                        'correccion_recibida' => $query->whereNotNull('correccion_recibida_en')
                            ->whereHas('ultimaDecision', fn (Builder $q) => $q->where('conclusion', ConclusionAuditoria::AprobadaConCorrecciones->value)),
                        'esperando_correccion' => $query->whereNull('correccion_recibida_en')
                            ->whereHas('ultimaDecision', fn (Builder $q) => $q->where('conclusion', ConclusionAuditoria::AprobadaConCorrecciones->value)),
                        default => $query->whereHas('ultimaDecision', fn (Builder $q) => $q->where('conclusion', $data['value'])),
                    }),
                Tables\Filters\SelectFilter::make('resultado_campo')
                    ->label('Resultado de campo')
                    ->options(SurveyRegistro::RESULTADOS_CAMPO)
                    ->query(fn (Builder $query, array $data): Builder => filled($data['value'] ?? null)
                        ? SurveyRegistro::filtrarPorResultadoDeCampo($query, (string) $data['value'])
                        : $query),
                Tables\Filters\SelectFilter::make('municipio')
                    ->label('Municipio')
                    ->searchable()
                    ->options(fn (): array => $this->municipiosDeLosRegistros())
                    ->query(fn (Builder $query, array $data): Builder => filled($data['value'] ?? null)
                        ? SurveyRegistro::filtrarPorMunicipio($query, (string) $data['value'])
                        : $query),
                Tables\Filters\SelectFilter::make('reconexion')
                    ->label('Reconexión')
                    ->options(SurveyRegistro::ESTADOS_RECONEXION)
                    ->query(fn (Builder $query, array $data): Builder => filled($data['value'] ?? null)
                        ? SurveyRegistro::filtrarPorReconexion($query, (string) $data['value'])
                        : $query),
                Tables\Filters\Filter::make('fecha_registro')
                    ->label('Fecha de registro')
                    ->form([
                        Forms\Components\DatePicker::make('desde')
                            ->label('Desde'),
                        Forms\Components\DatePicker::make('hasta')
                            ->label('Hasta')
                            ->afterOrEqual('desde'),
                    ])
                    ->columns(2)
                    // El día completo, de 00:00:00 a 23:59:59 en hora de Colombia (la zona de la aplicación).
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['desde'] ?? null, fn (Builder $q, string $dia) => $q->where('fecha_registro', '>=', Carbon::parse($dia)->startOfDay()))
                        ->when($data['hasta'] ?? null, fn (Builder $q, string $dia) => $q->where('fecha_registro', '<=', Carbon::parse($dia)->endOfDay())))
                    ->indicateUsing(function (array $data): array {
                        $indicadores = [];

                        if ($data['desde'] ?? null) {
                            $indicadores['desde'] = 'Desde '.Carbon::parse($data['desde'])->format('d/m/Y');
                        }

                        if ($data['hasta'] ?? null) {
                            $indicadores['hasta'] = 'Hasta '.Carbon::parse($data['hasta'])->format('d/m/Y');
                        }

                        return $indicadores;
                    }),
                Tables\Filters\SelectFilter::make('estado')
                    ->label('Estado')
                    ->options(
                        collect(EstadoSurveyRegistro::cases())
                            ->mapWithKeys(fn (EstadoSurveyRegistro $case) => [$case->value => $case->label()])
                    ),
            ])
            ->headerActions([
                Action::make('exportar_excel')
                    ->label('Exportar Excel')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->color('gray')
                    ->visible(fn (): bool => $this->puedeExportar())
                    ->action(fn (): BinaryFileResponse => $this->exportar($this->getFilteredTableQuery(), $this->descripcionDeFiltros())),
                Action::make('descargar_pdfs_filtrados')
                    ->label('Descargar PDFs de lo filtrado (ZIP)')
                    ->icon('heroicon-o-archive-box-arrow-down')
                    ->color('gray')
                    ->visible(fn (): bool => $this->puedeExportar())
                    ->action(function (): void {
                        abort_unless($this->puedeExportar(), 403);

                        $ids = $this->getFilteredTableQuery()
                            ->withoutGlobalScopes()
                            ->where('survey_registros.company_id', auth()->user()->company_id)
                            ->pluck('survey_registros.id')
                            ->all();

                        $this->pedirZipDePdf($ids);
                    }),
            ])
            ->recordActionsAlignment(Alignment::Start->value)
            ->actions([
                Action::make('descargar_pdf')
                    ->label('Descargar PDF')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->color('gray')
                    ->button()
                    ->visible(fn (): bool => $this->puedeExportar())
                    ->url(fn (SurveyRegistro $record): string => route('operaciones.survey-auditoria.pdf', $record))
                    ->openUrlInNewTab(),
                ActionGroup::make([
                    Action::make('asignar')
                        ->label('Asignar')
                        ->icon('heroicon-o-user-plus')
                        ->color('gray')
                        ->modalHeading(fn (SurveyRegistro $record): string => "Asignar auditoría de campo: OT {$record->orden_trabajo}")
                        ->modalSubmitActionLabel('Asignar')
                        ->modalDescription(fn (SurveyRegistro $record): ?string => $this->avisoDeReconexion(collect([$record])))
                        ->visible(fn (SurveyRegistro $record): bool => $this->puedeAsignar()
                            && $record->estado === EstadoSurveyRegistro::Pendiente)
                        ->form($this->formularioAsignacion())
                        ->action(function (SurveyRegistro $record, array $data): void {
                            $this->asignarRegistros(collect([$record]), $data);
                        }),
                    Action::make('ver_detalle')
                        ->label('Ver detalle')
                        ->icon('heroicon-o-photo')
                        ->color('gray')
                        ->url(fn (SurveyRegistro $record): string => route('operaciones.survey-auditoria.show', $record)),
                    Action::make('hallazgos')
                        ->label('Hallazgos')
                        ->icon('heroicon-o-exclamation-triangle')
                        ->color('gray')
                        ->modalHeading(fn (SurveyRegistro $record): string => "Hallazgos de la auditoría: OT {$record->orden_trabajo}")
                        ->modalContent(fn (SurveyRegistro $record) => view('livewire.coordinador.survey-auditoria.hallazgos', ['registro' => $record]))
                        ->modalSubmitAction(false)
                        ->modalCancelActionLabel('Cerrar'),
                ])
                    ->label('Detalle')
                    ->icon('heroicon-m-chevron-down')
                    ->iconPosition('after')
                    ->color('gray')
                    ->button(),
                Action::make('eliminar')
                    ->label('Eliminar')
                    ->icon('heroicon-o-trash')
                    ->color('danger')
                    ->button()
                    ->requiresConfirmation()
                    ->modalHeading(fn (SurveyRegistro $record): string => "Eliminar el registro de la OT {$record->orden_trabajo}")
                    ->modalDescription('Se borran el registro y todas sus fotos, y no se puede deshacer. La sincronización con Survey123 no lo volverá a traer.')
                    ->modalSubmitActionLabel('Sí, eliminar')
                    ->visible(fn (): bool => auth()->user()?->can('survey.eliminar') ?? false)
                    ->action(function (SurveyRegistro $record): void {
                        abort_unless(auth()->user()?->can('survey.eliminar'), 403);

                        $resumen = app(EliminadorDeRegistros::class)->eliminar(collect([$record]), auth()->id());

                        $aviso = Notification::make();

                        if ($resumen['con_orden'] > 0) {
                            $aviso->title('No se eliminó')->body('Tiene una orden de trabajo vinculada. Resuelve primero esa orden.')->danger();
                        } else {
                            $aviso->title('Registro eliminado')->success();
                        }

                        $aviso->send();
                    }),
            ])
            ->bulkActions([
                BulkActionGroup::make([
                    BulkAction::make('exportar_seleccionados')
                        ->label('Exportar seleccionados')
                        ->icon('heroicon-o-arrow-down-tray')
                        ->visible(fn (): bool => $this->puedeExportar())
                        ->action(fn (Collection $records): BinaryFileResponse => $this->exportar(
                            SurveyRegistro::query()->whereIn('survey_registros.id', $records->modelKeys()),
                            ['Solo '.$records->count().' registro(s) seleccionados en la lista'],
                        )),
                    BulkAction::make('descargar_pdfs_seleccionados')
                        ->label('Descargar PDFs (ZIP)')
                        ->icon('heroicon-o-archive-box-arrow-down')
                        ->visible(fn (): bool => $this->puedeExportar())
                        ->action(fn (Collection $records) => $this->pedirZipDePdf($records->modelKeys()))
                        ->deselectRecordsAfterCompletion(),
                    BulkAction::make('asignar_seleccionados')
                        ->label('Asignar seleccionados')
                        ->icon('heroicon-o-user-plus')
                        ->modalHeading('Asignar auditoría de campo a los registros seleccionados')
                        ->modalSubmitActionLabel('Asignar')
                        ->modalDescription(fn (BulkAction $action): ?string => $this->avisoDeReconexion($action->getSelectedRecords()))
                        ->visible(fn (): bool => $this->puedeAsignar())
                        ->form($this->formularioAsignacion())
                        ->action(function (Collection $records, array $data): void {
                            $this->asignarRegistros($records, $data);
                        })
                        ->deselectRecordsAfterCompletion(),
                    BulkAction::make('eliminar_seleccionados')
                        ->label('Eliminar seleccionados')
                        ->icon('heroicon-o-trash')
                        ->color('danger')
                        ->requiresConfirmation()
                        ->modalHeading('Eliminar los registros seleccionados')
                        ->modalDescription('Se borran los registros con todas sus fotos y no se pueden recuperar. Los que tengan una orden de trabajo vinculada no se eliminan.')
                        ->modalSubmitActionLabel('Sí, eliminar')
                        ->visible(fn (): bool => auth()->user()?->can('survey.eliminar') ?? false)
                        ->action(function (Collection $records): void {
                            abort_unless(auth()->user()?->can('survey.eliminar'), 403);

                            $resumen = app(EliminadorDeRegistros::class)->eliminar($records, auth()->id());

                            $aviso = Notification::make()->title($resumen['eliminados'].' registro(s) eliminado(s)');

                            if ($resumen['con_orden'] > 0) {
                                $aviso->body($resumen['con_orden'].' no se eliminaron porque tienen una orden de trabajo vinculada.')->warning();
                            } else {
                                $aviso->success();
                            }

                            $aviso->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                ]),
            ])
            ->emptyStateHeading(fn (): string => $this->esNoEjecutadas() ? 'Sin suspensiones no ejecutadas' : 'Sin suspensiones ejecutadas')
            ->emptyStateDescription('Aún no hay registros para auditar en esta vista.')
            ->emptyStateIcon('heroicon-o-clipboard-document-check')
            ->defaultSort('fecha_registro', 'desc');
    }

    /** @var array<string, string> */
    private const METODOS = [
        'sonda_ips' => 'Sonda (Dispositivo IPS)',
        'sonda_cts' => 'Sonda (Dispositivo CTS)',
        'taponamiento_acometida' => 'Taponamiento de acometida',
        'taponamiento_multifamiliar' => 'Taponamiento Multifamiliar',
    ];

    /** Se pidieron correcciones y el técnico ya envió cambios desde Survey123: falta verificarlos. */
    private function correccionRecibida(SurveyRegistro $registro): bool
    {
        return $registro->correccion_recibida_en !== null
            && $registro->ultimaDecision?->conclusion === ConclusionAuditoria::AprobadaConCorrecciones;
    }

    /** Va junto a las pestañas Ejecutadas / No ejecutadas, no en la barra de la tabla. */
    public function sincronizarSurveyAction(): Action
    {
        return Action::make('sincronizarSurvey')
            ->label(fn (): string => $this->sincronizacionEnCurso() ? 'Sincronizando…' : 'Sincronizar registros')
            ->icon('heroicon-o-arrow-path')
            ->color('primary')
            ->visible(fn (): bool => $this->puedeAsignar())
            ->disabled(fn (): bool => $this->sincronizacionEnCurso() || $this->segundosDeEsperaParaSincronizar() > 0)
            ->action(fn () => $this->iniciarSincronizacion());
    }

    public function dashboardAction(): Action
    {
        return Action::make('dashboard')
            ->label('Dashboard')
            ->icon('heroicon-o-chart-bar')
            ->color('gray')
            ->visible(fn (): bool => $this->puedeExportar())
            ->url(fn (): string => route('operaciones.survey-auditoria.dashboard'));
    }

    public function contratistasAction(): Action
    {
        return Action::make('contratistas')
            ->label('Técnicos y contratistas')
            ->icon('heroicon-o-user-group')
            ->color('gray')
            ->visible(fn (): bool => auth()->user()?->can('contratistas.asignar') ?? false)
            ->url(fn (): string => route('operaciones.survey-auditoria.tecnicos'));
    }

    private function puedeAsignar(): bool
    {
        return auth()->user()?->can('ordenes.crear') ?? false;
    }

    private function puedeExportar(): bool
    {
        return auth()->user()?->can('ordenes.ver') ?? false;
    }

    /**
     * Descarga el libro con los registros de la consulta, siempre acotados a la empresa del usuario.
     *
     * @param  Builder<SurveyRegistro>  $registros
     * @param  array<int, string>  $filtros  frases que describen lo que se filtró, para la portada del informe
     */
    private function exportar($registros, array $filtros = []): BinaryFileResponse
    {
        abort_unless($this->puedeExportar(), 403);

        $companyId = auth()->user()->company_id;
        abort_if($companyId === null, 403);

        $registros = $registros->withoutGlobalScopes()->where('survey_registros.company_id', $companyId);

        SurveyAuditoriaExport::ampliarRecursos();

        return Excel::download(
            new SurveyAuditoriaExport($registros, [
                'empresa' => auth()->user()->company?->nombre,
                'generado_por' => auth()->user()->fullName(),
                'filtros' => $filtros,
            ]),
            SurveyAuditoriaExport::nombreDeArchivo(),
            TipoExcel::XLSX,
            ['Content-Type' => SurveyAuditoriaExport::TIPO_MIME],
        );
    }

    /**
     * Pide en segundo plano el ZIP con los PDF de los registros indicados (solo de la empresa del usuario).
     *
     * @param  array<int, string>  $ids
     */
    private function pedirZipDePdf(array $ids): void
    {
        abort_unless($this->puedeExportar(), 403);

        $companyId = auth()->user()->company_id;
        abort_if($companyId === null, 403);

        $ids = SurveyRegistro::query()->withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->whereIn('id', $ids)
            ->pluck('id')
            ->all();

        $maximo = (int) config('survey_auditoria.pdf_zip_maximo', 200);

        if ($ids === []) {
            Notification::make()->title('No hay registros para descargar')->warning()->send();

            return;
        }

        if (count($ids) > $maximo) {
            Notification::make()
                ->title('Son demasiados registros')
                ->body("Puedes descargar hasta {$maximo} PDF a la vez y elegiste ".count($ids).'. Filtra la lista o selecciona menos registros.')
                ->danger()
                ->send();

            return;
        }

        GenerarZipPdfAuditoriasJob::dispatch($ids, auth()->id());
        $this->esperandoZip = true;

        Notification::make()
            ->title('Estamos generando los PDF')
            ->body('Te avisaremos cuando el ZIP esté listo.')
            ->success()
            ->send();
    }

    /** Datos de la última notificación de ZIP sin leer, para mostrar el aviso aunque se recargue la página. */
    private function zipPendiente(): ?DatabaseNotification
    {
        return auth()->user()
            ?->unreadNotifications()
            ->where('type', ZipPdfAuditoriasListoNotification::class)
            ->latest()
            ->first();
    }

    /** Marca el aviso como leído y abre la descarga firmada. */
    public function descargarZip(string $notificacionId): mixed
    {
        $notificacion = auth()->user()?->unreadNotifications()->whereKey($notificacionId)->first();

        if ($notificacion === null || ! filled($notificacion->data['url'] ?? null)) {
            return null;
        }

        $notificacion->markAsRead();
        $this->esperandoZip = false;

        return $this->redirect($notificacion->data['url']);
    }

    /**
     * Los filtros y la búsqueda que tiene la lista en este momento, en frases cortas para la portada del informe.
     *
     * @return array<int, string>
     */
    private function descripcionDeFiltros(): array
    {
        $lineas = [$this->esNoEjecutadas() ? 'Solo suspensiones no ejecutadas' : 'Solo suspensiones ejecutadas'];

        if (filled($estado = $this->tableFilters['estado']['value'] ?? null)) {
            $lineas[] = 'Estado: '.(EstadoSurveyRegistro::tryFrom((string) $estado)?->label() ?? $estado);
        }

        $conErrores = $this->tableFilters['con_errores']['value'] ?? null;

        if (filled($conErrores)) {
            $lineas[] = filter_var($conErrores, FILTER_VALIDATE_BOOLEAN) ? 'Solo registros con errores' : 'Solo registros sin errores';
        }

        if (filled($ia = $this->tableFilters['revision_ia']['value'] ?? null)) {
            $lineas[] = 'Revisión de fotos: '.['sin_revisar' => 'sin revisar', 'con_observaciones' => 'con observaciones', 'sin_observaciones' => 'sin observaciones'][$ia] ?? $ia;
        }

        if (filled($campo = $this->tableFilters['resultado_campo']['value'] ?? null)) {
            $lineas[] = 'Resultado de campo: '.mb_strtolower(SurveyRegistro::RESULTADOS_CAMPO[$campo] ?? $campo);
        }

        if (filled($municipio = $this->tableFilters['municipio']['value'] ?? null)) {
            $lineas[] = "Municipio: {$municipio}";
        }

        if (filled($reconexion = $this->tableFilters['reconexion']['value'] ?? null)) {
            $lineas[] = 'Reconexión: '.mb_strtolower(SurveyRegistro::ESTADOS_RECONEXION[$reconexion] ?? $reconexion);
        }

        $desde = $this->tableFilters['fecha_registro']['desde'] ?? null;
        $hasta = $this->tableFilters['fecha_registro']['hasta'] ?? null;

        if (filled($desde) || filled($hasta)) {
            $lineas[] = 'Fecha de registro: '.match (true) {
                filled($desde) && filled($hasta) => 'del '.Carbon::parse($desde)->format('d/m/Y').' al '.Carbon::parse($hasta)->format('d/m/Y'),
                filled($desde) => 'desde el '.Carbon::parse($desde)->format('d/m/Y'),
                default => 'hasta el '.Carbon::parse($hasta)->format('d/m/Y'),
            };
        }

        if (filled($this->tableSearch)) {
            $lineas[] = "Búsqueda: {$this->tableSearch}";
        }

        return $lineas;
    }

    /**
     * Solo los municipios que tienen registros, para no listar todos los de la tabla de contratos.
     *
     * @return array<string, string>
     */
    private function municipiosDeLosRegistros(): array
    {
        return SurveyRegistro::query()
            ->join('contrato_municipio', 'contrato_municipio.contrato', '=', 'survey_registros.contrato')
            ->whereNotNull('contrato_municipio.municipio')
            ->distinct()
            ->orderBy('contrato_municipio.municipio')
            ->pluck('contrato_municipio.municipio', 'contrato_municipio.municipio')
            ->all() + [SurveyRegistro::SIN_MUNICIPIO => SurveyRegistro::SIN_MUNICIPIO];
    }

    /**
     * Advertencia (no bloquea) cuando entre lo que se va a asignar hay contratos ya reconectados.
     *
     * @param  \Illuminate\Support\Collection<int, SurveyRegistro>  $registros
     */
    private function avisoDeReconexion($registros): ?string
    {
        $reconectados = $registros->filter(fn (SurveyRegistro $registro): bool => $registro->estadoDeReconexion() === SurveyRegistro::RECONECTADO);

        if ($reconectados->isEmpty()) {
            return null;
        }

        $detalle = $reconectados
            ->map(fn (SurveyRegistro $registro): string => "OT {$registro->orden_trabajo} (contrato {$registro->contrato}, {$registro->reconectado_en->format('d/m/Y h:i a')})")
            ->implode('; ');

        return "Atención: ya se reconectó después de la suspensión: {$detalle}. La visita podría dar un falso positivo.";
    }

    /** @return array<int, mixed> */
    private function formularioAsignacion(): array
    {
        return [
            Forms\Components\Select::make('personals_id')
                ->label('Auditor de campo')
                ->options(fn (): array => personals::query()
                    ->select(['id', 'nombres', 'apellidos'])
                    ->orderBy('nombres')
                    ->orderBy('apellidos')
                    ->get()
                    ->mapWithKeys(fn ($p) => [$p->id => "{$p->nombres} {$p->apellidos}"])
                    ->all())
                ->searchable()
                ->required(),
            Forms\Components\DateTimePicker::make('fecha_limite')
                ->label('Fecha límite de la visita')
                ->helperText('Por defecto, 48 horas desde la asignación.')
                ->default(fn () => now()->addHours(AsignarAuditoriaSurveyService::PLAZO_HORAS))
                ->required(),
            Forms\Components\Repeater::make('actividades')
                ->label('Actividades a realizar')
                ->schema([
                    Forms\Components\Textarea::make('descripcion')
                        ->label('Actividad')
                        ->autosize()
                        ->placeholder('Describe la actividad que debe hacer el auditor en la visita...')
                        ->maxLength(1000)
                        ->required(),
                ])
                ->defaultItems(0)
                ->collapsible()
                ->addActionLabel('Agregar actividad'),
            Forms\Components\Textarea::make('observaciones')
                ->label('Observaciones / indicaciones')
                ->helperText('El auditor las verá en la orden, además de los datos del Survey.')
                ->rows(3)
                ->maxLength(2000),
        ];
    }

    /**
     * @param  \Illuminate\Support\Collection<int, SurveyRegistro>  $registros
     * @param  array<string, mixed>  $data
     */
    private function asignarRegistros($registros, array $data): void
    {
        abort_unless($this->puedeAsignar(), 403);

        $servicio = app(AsignarAuditoriaSurveyService::class);
        $asignados = 0;
        $omitidos = [];

        foreach ($registros as $registro) {
            try {
                $servicio->asignar(
                    $registro,
                    $data['personals_id'],
                    Carbon::parse($data['fecha_limite']),
                    $data['actividades'] ?? [],
                    $data['observaciones'] ?? null,
                );
                $asignados++;
            } catch (DomainException $e) {
                $omitidos[] = "OT {$registro->orden_trabajo}: {$e->getMessage()}";
            }
        }

        if ($asignados > 0) {
            Notification::make()
                ->title($asignados === 1 ? 'Auditoría asignada' : "{$asignados} auditorías asignadas")
                ->success()
                ->send();
        }

        if ($omitidos !== []) {
            Notification::make()
                ->title('Algunos registros no se asignaron')
                ->body(implode("\n", $omitidos))
                ->warning()
                ->send();
        }
    }

    /** Inicio de la última sincronización de la que ya se avisó, para no repetir la notificación. */
    public ?string $sincronizacionAvisada = null;

    private function empresaId(): ?string
    {
        return app(TenantService::class)->id() ?? auth()->user()?->company_id;
    }

    private function sincronizacionEnCurso(): bool
    {
        $empresa = $this->empresaId();

        return $empresa !== null && app(EstadoSincronizacion::class)->enCurso($empresa);
    }

    private function segundosDeEsperaParaSincronizar(): int
    {
        $empresa = $this->empresaId();

        return $empresa === null ? 0 : app(EstadoSincronizacion::class)->segundosDeEspera($empresa);
    }

    private function iniciarSincronizacion(): void
    {
        abort_unless($this->puedeAsignar(), 403);

        $empresa = $this->empresaId();
        abort_if($empresa === null, 403);

        $motivo = app(EstadoSincronizacion::class)->iniciar($empresa, auth()->user()?->name);

        if ($motivo !== null) {
            Notification::make()->title('No se inició la sincronización')->body($motivo)->warning()->send();

            return;
        }

        SincronizarSurvey123Job::dispatch($empresa);

        Notification::make()
            ->title('Sincronización iniciada')
            ->body('Puedes seguir trabajando: te avisaremos cuando termine.')
            ->info()
            ->send();
    }

    /** Se ejecuta cada pocos segundos mientras hay una sincronización en curso. */
    public function verificarSincronizacion(): void
    {
        $empresa = $this->empresaId();
        $estado = $empresa === null ? null : app(EstadoSincronizacion::class)->estado($empresa);

        if ($estado === null
            || ! in_array($estado['estado'], [EstadoSincronizacion::TERMINADO, EstadoSincronizacion::ERROR], true)
            || $estado['inicio'] === $this->sincronizacionAvisada) {
            return;
        }

        $this->sincronizacionAvisada = $estado['inicio'];

        if ($estado['estado'] === EstadoSincronizacion::ERROR) {
            Notification::make()->title('La sincronización falló')->body($estado['mensaje'])->danger()->persistent()->send();

            return;
        }

        Notification::make()
            ->title('Sincronización terminada')
            ->body("{$estado['nuevos']} nuevos, {$estado['actualizados']} actualizados, {$estado['fotos']} fotos copiadas.")
            ->success()
            ->send();
    }

    public function render(): View
    {
        $empresa = $this->empresaId();
        $estado = $empresa === null ? null : app(EstadoSincronizacion::class)->estado($empresa);

        $zip = $this->zipPendiente();

        return view('livewire.coordinador.survey-auditoria.survey-registros-index', [
            'zipListo' => $zip === null ? null : [
                'id' => $zip->id,
                'cantidad' => (int) ($zip->data['cantidad'] ?? 0),
                'omitidos' => (int) ($zip->data['omitidos'] ?? 0),
            ],
            'sinDecision' => collect([self::EJECUTADAS, self::NO_EJECUTADAS])
                ->mapWithKeys(fn (string $vista): array => [$vista => self::deLaVista(SurveyRegistro::query(), $vista)->whereDoesntHave('decisiones')->count()])
                ->all(),
            'sincronizacion' => $estado,
            'sincronizando' => $this->sincronizacionEnCurso(),
            'esperaSegundos' => $this->segundosDeEsperaParaSincronizar(),
            'avisoDeSincronizacion' => $this->puedeAsignar() ? app(SaludDeSincronizacion::class)->aviso($empresa) : null,
        ]);
    }
}
