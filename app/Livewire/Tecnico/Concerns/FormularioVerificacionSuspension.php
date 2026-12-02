<?php

namespace App\Livewire\Tecnico\Concerns;

use App\Models\SurveyRegistro;
use App\Models\TipoAnomalia;
use App\Services\survey123\VerificacionCampoSuspension as Verificacion;
use Filament\Forms;
use Filament\Forms\Components\Repeater;
use Filament\Schemas\Components\Section;

/**
 * Formulario de la Visita de Calidad — Suspensiones, compartido por el registro y la corrección del reporte.
 * El auditor verifica en sitio lo que reportó el técnico, sin ver la lectura, la serie ni el método reportados.
 *
 * Requiere que el componente tenga la propiedad pública $orden (OrdenJob).
 */
trait FormularioVerificacionSuspension
{
    /** @return array<int, Section> */
    private function suspensionesSchema(string $subtipo): array
    {
        $directorio = 'reportes/'.$this->orden->numero_orden;
        $tecnicoEjecuto = $this->orden->surveyRegistro?->suspension_ejecutada;
        $numero = 0;
        $titulo = function (string $texto) use (&$numero): string {
            $numero++;

            return "{$numero}. {$texto}";
        };

        $verificado = fn ($get): bool => Verificacion::booleano($get('predio_verificado')) === true;
        $noVerificado = fn ($get): bool => Verificacion::booleano($get('predio_verificado')) === false;
        $suspendido = fn ($get): bool => $verificado($get) && Verificacion::booleano($get('suspension_ejecutada')) === true;
        $noSuspendido = fn ($get): bool => $verificado($get) && Verificacion::booleano($get('suspension_ejecutada')) === false;
        $conSonda = fn ($get): bool => $suspendido($get) && Verificacion::esSonda($get('metodo_suspension'));
        $conAccesoAlMedidor = fn ($get): bool => $verificado($get) && Verificacion::booleano($get('acceso_medidor')) === true;
        $alguienAtendio = fn ($get): bool => $verificado($get) && filled($get('quien_atiende')) && $get('quien_atiende') !== 'nadie';
        $hablo = fn ($get): bool => $alguienAtendio($get) && Verificacion::booleano($get('hablo_con_usuario')) === true;
        $noHablo = fn ($get): bool => $alguienAtendio($get) && Verificacion::booleano($get('hablo_con_usuario')) === false;

        $fotoFachadaOpcional = fn ($get): bool => $noVerificado($get) && $get('motivo_no_verificado') === 'riesgo_sitio';

        $foto = fn (string $campo, string $etiqueta, int $minimo) => Forms\Components\FileUpload::make($campo)
            ->label($etiqueta)
            ->disk('s3')
            ->directory($directorio)
            ->fetchFileInformation(false)
            ->multiple()
            ->image()
            ->imagePreviewHeight('100')
            ->minFiles($minimo)
            ->maxFiles(10)
            ->maxSize(5120)
            ->reorderable()
            ->panelLayout('grid')
            ->extraInputAttributes(['capture' => 'environment'])
            ->columnSpanFull();

        $siNo = fn (string $campo, string $etiqueta) => Forms\Components\ToggleButtons::make($campo)
            ->label($etiqueta)
            ->boolean('Sí', 'No')
            ->inline()
            ->live()
            ->columnSpanFull();

        return [
            Section::make($titulo('Información General'))
                ->icon('heroicon-o-document-text')
                ->columns(2)
                ->schema([
                    Forms\Components\Placeholder::make('subtipo_display')
                        ->label('Subtipo')
                        ->content($subtipo),
                    Forms\Components\Placeholder::make('ot_display')
                        ->label('Número de orden')
                        ->content($this->orden->numero_orden),
                    Forms\Components\Placeholder::make('ot_original_display')
                        ->label('OT original (técnico de la visita)')
                        ->content($this->orden->surveyRegistro?->orden_trabajo ?? '—')
                        ->visible(fn (): bool => $this->orden->survey_registro_id !== null),
                    Forms\Components\Placeholder::make('contrato_display')
                        ->label('Contrato')
                        ->content($this->orden->contrato ?? '—'),
                    Forms\Components\Placeholder::make('tecnico_display')
                        ->label('Nombre del Técnico')
                        ->content($this->orden->tecnico ?? '—'),
                    Forms\Components\Placeholder::make('cliente_display')
                        ->label('Nombre del Usuario')
                        ->content($this->orden->cliente ?? '—')
                        ->visible(fn (): bool => $this->mostrarDatoDeLaOrden($this->orden->cliente)),
                    Forms\Components\Placeholder::make('barrio_display')
                        ->label('Barrio / Municipio')
                        ->content($this->orden->barrio ?? '—')
                        ->visible(fn (): bool => $this->mostrarDatoDeLaOrden($this->orden->barrio)),
                    Forms\Components\Placeholder::make('direccion_display')
                        ->label('Dirección')
                        ->content($this->orden->direccion ?? '—')
                        ->visible(fn (): bool => $this->mostrarDatoDeLaOrden($this->orden->direccion))
                        ->columnSpanFull(),
                    Forms\Components\Placeholder::make('comentario_usuario_display')
                        ->label('Observaciones / indicaciones del coordinador')
                        ->content($this->orden->comentario_usuario ?? '—')
                        ->visible(fn (): bool => filled($this->orden->comentario_usuario))
                        ->columnSpanFull(),
                    Forms\Components\Placeholder::make('comentario_tecnico_display')
                        ->label('Comentario Técnico')
                        ->content($this->orden->comentario_tecnico ?? '—')
                        ->visible(fn (): bool => $this->mostrarDatoDeLaOrden($this->orden->comentario_tecnico))
                        ->columnSpanFull(),
                    Forms\Components\Placeholder::make('reporte_tecnico_display')
                        ->label('Lo que reportó el técnico')
                        ->content(fn (): string => $this->reporteDelTecnicoNoEjecutado())
                        ->visible(fn (): bool => $tecnicoEjecuto === false)
                        ->columnSpanFull(),
                    Forms\Components\Select::make('categoria_campo')
                        ->label('Categoría')
                        ->options([
                            'comercial' => 'Comercial',
                            'residencial' => 'Residencial',
                            'industrial' => 'Industrial',
                        ])
                        ->required()
                        ->placeholder('Seleccionar')
                        ->columnSpanFull(),
                ]),

            Section::make($titulo('Actividades asignadas'))
                ->icon('heroicon-o-check-badge')
                ->visible(fn (): bool => ! empty($this->orden->actividades))
                ->schema([
                    Repeater::make('actividades')
                        ->label('Actividades a realizar')
                        ->schema([
                            Forms\Components\TextInput::make('descripcion_orden')
                                ->label('Actividad asignada')
                                ->disabled()
                                ->dehydrated(true)
                                ->columnSpanFull()
                                ->placeholder('—'),
                            Forms\Components\Textarea::make('actividades')
                                ->autosize()
                                ->label('Lo que hiciste o encontraste')
                                ->columnSpanFull()
                                ->required(),
                        ])
                        ->columns(1)
                        ->collapsible()
                        ->addable(false)
                        ->deletable(false)
                        ->reorderable(false),
                ]),

            Section::make($titulo('Verificación del predio'))
                ->icon('heroicon-o-home')
                ->schema([
                    $siNo('predio_verificado', '¿Pudiste verificar el predio?')
                        ->helperText('Responde No si no llegaste, estaba cerrado o no pudiste revisar.')
                        ->required(),
                    Forms\Components\Select::make('motivo_no_verificado')
                        ->label('¿Por qué no se pudo verificar?')
                        ->options(Verificacion::MOTIVOS_NO_VERIFICADO)
                        ->placeholder('Seleccionar')
                        ->required()
                        ->visible($noVerificado)
                        ->columnSpanFull(),
                    Forms\Components\Textarea::make('detalle_no_verificado')
                        ->label('Explica qué pasó')
                        ->rows(3)
                        ->required()
                        ->visible($noVerificado)
                        ->columnSpanFull(),
                ]),

            Section::make($titulo('Estado del servicio'))
                ->icon('heroicon-o-no-symbol')
                ->columns(2)
                ->visible($verificado)
                ->schema([
                    $siNo('suspension_ejecutada', '¿El servicio está suspendido al momento de la visita?')
                        ->colors([true => 'success', false => 'danger'])
                        ->icons([true => 'heroicon-o-check-circle', false => 'heroicon-o-x-circle'])
                        ->required(),
                    Forms\Components\Select::make('metodo_suspension')
                        ->label('Método de suspensión que encontraste')
                        ->options(Verificacion::METODOS)
                        ->placeholder('Seleccionar')
                        ->live()
                        ->required()
                        ->visible($suspendido)
                        ->columnSpanFull(),
                    Forms\Components\TextInput::make('serie_sonda')
                        ->label('Serie de la sonda')
                        ->numeric()
                        ->dehydrateStateUsing(fn (mixed $state): ?string => filled($state) ? (string) $state : null)
                        ->required()
                        ->visible($conSonda),
                    Forms\Components\TextInput::make('serie_caps')
                        ->label('Serie del CAPS')
                        ->numeric()
                        ->dehydrateStateUsing(fn (mixed $state): ?string => filled($state) ? (string) $state : null)
                        ->required()
                        ->visible($conSonda),
                    Forms\Components\Select::make('hallazgo_no_suspendido')
                        ->label('¿Qué encontraste?')
                        ->options(Verificacion::HALLAZGOS_NO_SUSPENDIDO)
                        ->placeholder('Seleccionar')
                        ->required()
                        ->visible(fn ($get): bool => $noSuspendido($get) && $tecnicoEjecuto !== false)
                        ->columnSpanFull(),
                    Forms\Components\Textarea::make('detalle_hallazgo')
                        ->label('Describe lo que encontraste')
                        ->rows(3)
                        ->required()
                        ->visible(fn ($get): bool => $noSuspendido($get) && $tecnicoEjecuto !== false)
                        ->columnSpanFull(),
                    $siNo('era_posible_ejecutar', '¿Era posible ejecutar la suspensión?')
                        ->helperText('Compara con lo que reportó el técnico: ¿la causa que dio es real?')
                        ->required()
                        ->visible(fn ($get): bool => $verificado($get) && $tecnicoEjecuto === false),
                    Forms\Components\Textarea::make('detalle_posible_ejecutar')
                        ->label('Explica lo que encontraste')
                        ->rows(3)
                        ->required()
                        ->visible(fn ($get): bool => $verificado($get) && $tecnicoEjecuto === false)
                        ->columnSpanFull(),
                    $siNo('hay_fuga_gas', '¿Detectaste fuga de gas?')
                        ->helperText('Revisa con el detector alrededor del punto de suspensión y del medidor.')
                        ->colors([true => 'danger', false => 'success'])
                        ->required(),
                    Forms\Components\TextInput::make('medicion_fuga')
                        ->label('Medición de la fuga (ppm o % LEL)')
                        ->maxLength(100)
                        ->visible(fn ($get): bool => $verificado($get) && Verificacion::booleano($get('hay_fuga_gas')) === true)
                        ->columnSpanFull(),
                ]),

            Section::make($titulo('Medidor'))
                ->icon('heroicon-o-cpu-chip')
                ->visible($verificado)
                ->schema([
                    $siNo('acceso_medidor', '¿Tuviste acceso al medidor?')
                        ->required(),
                    Forms\Components\TextInput::make('serie_medidor')
                        ->label('Serie del medidor encontrado')
                        ->numeric()
                        ->dehydrateStateUsing(fn (mixed $state): ?string => filled($state) ? (string) $state : null)
                        ->required(fn (): bool => filled($this->orden->serie_medidor_referencia))
                        ->visible($conAccesoAlMedidor)
                        ->columnSpanFull(),
                    Forms\Components\TextInput::make('lectura_medidor')
                        ->label('Lectura del medidor')
                        ->helperText('Registra la lectura exacta que observas en el medidor')
                        ->numeric()
                        ->dehydrateStateUsing(fn (mixed $state): ?string => filled($state) ? (string) $state : null)
                        ->required()
                        ->visible($conAccesoAlMedidor)
                        ->columnSpanFull(),
                    Forms\Components\Select::make('estado_sellos')
                        ->label('Estado de los sellos')
                        ->options(Verificacion::ESTADOS_SELLOS)
                        ->placeholder('Seleccionar')
                        ->required()
                        ->visible($conAccesoAlMedidor)
                        ->columnSpanFull(),
                    Forms\Components\Textarea::make('condicion_sellos')
                        ->label('Detalle de los sellos')
                        ->rows(2)
                        ->visible($conAccesoAlMedidor)
                        ->columnSpanFull(),
                    Forms\Components\Select::make('anomalias_medidor')
                        ->label('Anomalías identificadas')
                        ->helperText('Selecciona las anomalías del catálogo. Déjalo vacío si no hay')
                        ->options(fn () => TipoAnomalia::query()
                            ->where('activo', true)
                            ->orderBy('nombre')
                            ->pluck('nombre', 'id'))
                        ->multiple()
                        ->searchable()
                        ->visible($conAccesoAlMedidor)
                        ->columnSpanFull(),
                    Forms\Components\Textarea::make('elementos_rotos')
                        ->label('Elementos o componentes rotos')
                        ->rows(2)
                        ->visible($conAccesoAlMedidor)
                        ->columnSpanFull(),
                ]),

            Section::make($titulo('Contacto con el usuario'))
                ->icon('heroicon-o-user')
                ->description('Si el usuario es conflictivo, no insistas: la verificación no depende de hablar con él.')
                ->visible($verificado)
                ->schema([
                    Forms\Components\Select::make('quien_atiende')
                        ->label('¿Quién atendió?')
                        ->options(Verificacion::QUIEN_ATIENDE)
                        ->placeholder('Seleccionar')
                        ->live()
                        ->required()
                        ->columnSpanFull(),
                    $siNo('hablo_con_usuario', '¿Fue posible hablar con el usuario?')
                        ->required()
                        ->visible($alguienAtendio),
                    Forms\Components\Select::make('confirma_visita_tecnico')
                        ->label('¿Confirma que el técnico vino?')
                        ->options(Verificacion::SI_NO_NO_SABE)
                        ->placeholder('Seleccionar')
                        ->visible($hablo),
                    Forms\Components\Select::make('dejaron_aviso')
                        ->label('¿Le dejaron aviso de suspensión?')
                        ->options(Verificacion::SI_NO_NO_SABE)
                        ->placeholder('Seleccionar')
                        ->visible($hablo),
                    Forms\Components\Select::make('motivo_sin_entrevista')
                        ->label('¿Por qué no fue posible?')
                        ->options(Verificacion::MOTIVOS_SIN_ENTREVISTA)
                        ->placeholder('Seleccionar')
                        ->required()
                        ->visible($noHablo)
                        ->columnSpanFull(),
                ]),

            Section::make($titulo('Observaciones del auditor'))
                ->icon('heroicon-o-pencil-square')
                ->schema([
                    Forms\Components\Textarea::make('observaciones')
                        ->label('Observaciones')
                        ->placeholder('Lo que consideres importante de la visita...')
                        ->rows(4)
                        ->columnSpanFull(),
                ]),

            Section::make($titulo('Soporte Fotográfico'))
                ->icon('heroicon-o-camera')
                ->schema([
                    $foto('fotos_fachada', 'Fotos de la fachada', 1)
                        ->label(fn ($get): string => $this->etiquetaFotoFachada($noVerificado($get) ? $get('motivo_no_verificado') : null))
                        ->helperText(fn ($get): ?string => $fotoFachadaOpcional($get) ? 'Tómala solo si es seguro hacerlo.' : null)
                        ->minFiles(fn ($get): int => $fotoFachadaOpcional($get) ? 0 : 1)
                        ->required(fn ($get): bool => ! $fotoFachadaOpcional($get)),
                    $foto('fotos_lectura', 'Foto de la lectura del medidor', 1)
                        ->helperText('Primer plano en el que se lean bien los números.')
                        ->required()
                        ->visible($conAccesoAlMedidor),
                    $foto('fotos_dispositivo', 'Fotos de la sonda y del CAPS', 1)
                        ->helperText('Que se lea la serie de cada uno.')
                        ->required()
                        ->visible($conSonda),
                    $foto('fotos_suspension', 'Fotos de la suspensión encontrada', 1)
                        ->required()
                        ->visible($suspendido),
                    $foto('fotos_medidor', 'Fotos de los sellos y del estado del medidor', 0)
                        ->visible($conAccesoAlMedidor),
                    $foto('fotos_no_ejecucion', 'Evidencia fotográfica de lo encontrado', 1)
                        ->required()
                        ->visible($noSuspendido),
                ]),
        ];
    }

    /** Título de la foto del lugar según el motivo por el que no se verificó el predio. */
    private function etiquetaFotoFachada(?string $motivoNoVerificado): string
    {
        return match ($motivoNoVerificado) {
            'no_ubico_direccion' => 'Foto de la calle o del punto donde debería estar el predio',
            'predio_cerrado' => 'Foto de la fachada cerrada',
            'usuario_impide' => 'Foto de la fachada',
            'riesgo_sitio' => 'Foto del sitio (opcional)',
            default => 'Fotos de la fachada',
        };
    }

    /** Motivo y justificación con que el técnico reportó que no ejecutó la suspensión. */
    private function reporteDelTecnicoNoEjecutado(): string
    {
        $registro = $this->orden->surveyRegistro;
        $motivo = SurveyRegistro::MOTIVOS[$registro?->motivo_no_ejecucion] ?? $registro?->motivo_no_ejecucion;

        return collect([
            'No ejecutó la suspensión.',
            filled($motivo) ? "Motivo: {$motivo}." : null,
            filled($registro?->justificacion) ? "Justificación: {$registro->justificacion}" : null,
        ])->filter()->implode(' ');
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function limpiarCamposSuspensionNoAplicables(array $data): array
    {
        return Verificacion::limpiar($data, $this->orden->surveyRegistro?->suspension_ejecutada);
    }
}
