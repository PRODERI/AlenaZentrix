<?php

namespace App\Livewire\Tecnico;

use App\Enums\EstadoOrden;
use App\Enums\TipoServicio;
use App\Filament\Forms\Components\SignaturePad;
use App\Livewire\Tecnico\Concerns\FormularioVerificacionSuspension;
use App\Mail\IncidenciaDetectada;
use App\Mail\ReporteEnRevision;
use App\Models\comercio;
use App\Models\Convencion;
use App\Models\CorreoAlerta;
use App\Models\MarcaMedidor;
use App\Models\MarcaRegulador;
use App\Models\OrdenJob;
use App\Models\reportes;
use App\Models\ResultadoReporte;
use App\Models\TipoAnomalia;
use App\Models\TipoComercio;
use App\Models\TipoImposibilidad;
use App\Models\TipologiaOrden;
use App\Models\TipoNotificacionAlerta;
use App\Models\TipoRegulador;
use App\Models\ubicacion;
use App\Services\coordinador\DataGisServices;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use League\Flysystem\UnableToCheckExistence;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Formulario de creación del reporte de campo por parte del técnico.
 * El esquema del formulario varía según el tipo de servicio de la orden.
 */
#[Layout('layouts.app')]
#[Title('Crear Reporte')]
class ReporteCreate extends Component implements HasActions, HasForms
{
    use FormularioVerificacionSuspension;
    use InteractsWithActions;
    use InteractsWithForms;

    public OrdenJob $orden;

    /** @var string|null Latitud capturada en el dispositivo del técnico; nullable si el navegador deniega la geolocalización. */
    public ?string $latitud = null;

    /** @var string|null Longitud capturada en el dispositivo del técnico; nullable si el navegador deniega la geolocalización. */
    public ?string $longitud = null;

    public ?string $mapaGisUrl = null;

    /** @var array<string, mixed> */
    public array $data = [];

    public function mount(OrdenJob $orden): void
    {
        abort_unless(
            auth()->user()->can('ordenes.ver') ||
            $orden->personals_id === auth()->user()->personals_id,
            403
        );

        $this->orden = $orden;

        $actividadesPredefinidas = collect($orden->actividades ?? [])
            ->map(fn ($a) => [
                'descripcion_orden' => $a['descripcion'] ?? '',
                'actividades' => '',
            ])
            ->toArray();

        $this->form->fill(
            $actividadesPredefinidas ? ['actividades' => $actividadesPredefinidas] : []
        );
    }

    public function form(Schema $form): Schema
    {
        $schema = match ($this->orden->tipo_servicio) {
            TipoServicio::Fraudes,
            TipoServicio::RevisionMedidores => $this->fraudesSchema(),
            TipoServicio::Investigacion => $this->investigacionSchema(),
            TipoServicio::GestionLegal => $this->gestionLegalSchema(),
            TipoServicio::Vigilancia => $this->vigilanciaSchema(),
            TipoServicio::Gestion_Riesgo => $this->gestionRiesgoSchema(),
            TipoServicio::AuditoriaCampo => $this->auditoriaCampoSchema(),
        };

        return $form->schema($schema)->statePath('data');
    }

    /** @return array<int, Section> */
    private function fraudesSchema(): array
    {
        return [
            Section::make('1. Datos de la Orden')
                ->icon('heroicon-o-document-text')
                ->columns(2)
                ->schema([
                    Forms\Components\TextInput::make('nombre_comercio')
                        ->label('Nombre del Comercio')
                        ->required()
                        ->maxLength(255),
                    Forms\Components\Select::make('tipo_comercio_id')
                        ->label('Tipo de Comercio Encontrado')
                        ->options(
                            TipoComercio::query()
                                ->where('activo', true)
                                ->orderBy('nombre')
                                ->pluck('nombre', 'id')
                        )
                        ->searchable()
                        ->required(),
                ]),

            Section::make('2. Información del Medidor')
                ->icon('heroicon-o-eye')
                ->columns(2)
                ->schema([
                    Forms\Components\TextInput::make('numero_medidor')
                        ->label('Número de Medidor Encontrado')
                        ->helperText('Ingresa el número del medidor que encontraste en el sitio')
                        ->maxLength(255),
                    Forms\Components\ToggleButtons::make('coincide_medidor')
                        ->label('¿Coincide con el medidor asignado?')
                        ->siNo()
                        ->default(0),
                    Forms\Components\TextInput::make('lectura')
                        ->label('Lectura del Medidor')
                        ->maxLength(255),
                    Forms\Components\Select::make('marca_regulador_id')
                        ->label('Descripción del Medidor')
                        ->options(
                            MarcaRegulador::query()
                                ->where('activo', true)
                                ->orderBy('nombre')
                                ->pluck('nombre', 'id')
                        )
                        ->searchable()
                        ->placeholder('Seleccionar'),
                ]),

            Section::make('3. Configuración Técnica')
                ->icon('heroicon-o-wrench-screwdriver')
                ->columns(2)
                ->schema([
                    Forms\Components\Select::make('tipo_regulador_id')
                        ->label('Tipo de Presión')
                        ->options(
                            TipoRegulador::query()
                                ->where('activo', true)
                                ->orderBy('nombre')
                                ->pluck('nombre', 'id')
                        )
                        ->searchable()
                        ->placeholder('Seleccionar'),
                    Forms\Components\Select::make('marca_medidor_id')
                        ->label('Marca del Medidor')
                        ->options(
                            MarcaMedidor::query()
                                ->where('activo', true)
                                ->orderBy('nombre')
                                ->pluck('nombre', 'id')
                        )
                        ->searchable()
                        ->placeholder('Seleccionar'),
                    Forms\Components\Select::make('tipo_notificacion_alerta_id')
                        ->label('Notificación de Alertas')
                        ->options(
                            TipoNotificacionAlerta::query()
                                ->where('activo', true)
                                ->orderBy('nombre')
                                ->pluck('nombre', 'id')
                        )
                        ->searchable()
                        ->placeholder('Sin Alertas')
                        ->columnSpanFull(),
                ]),

            Section::make('4. Detección de Anomalías')
                ->icon('heroicon-o-magnifying-glass')
                ->columns(2)
                ->schema([
                    Forms\Components\Select::make('anomalia')
                        ->label('Anomalías Detectadas')
                        ->options(
                            TipoAnomalia::query()
                                ->where('activo', true)
                                ->orderBy('nombre')
                                ->pluck('nombre', 'id')
                        )
                        ->multiple()
                        ->searchable()
                        ->placeholder('Seleccione las anomalías'),
                    Forms\Components\Select::make('tipo_imposibilidad_id')
                        ->label('¿Hubo Imposibilidad?')
                        ->options(
                            TipoImposibilidad::query()
                                ->where('activo', true)
                                ->orderBy('nombre')
                                ->pluck('nombre', 'id')
                        )
                        ->searchable()
                        ->placeholder('Ninguna'),
                ]),

            Section::make('5. Incidencias Detectadas')
                ->icon('heroicon-o-exclamation-triangle')
                ->schema([
                    Forms\Components\ToggleButtons::make('hay_fuga_gas')
                        ->label('Hay Fuga de Gas')
                        ->siNo()
                        ->helperText('Detecta fugas o escapes de gas')
                        ->live()
                        ->default(0),
                    Forms\Components\FileUpload::make('foto_detector_fuga')
                        ->label('Foto del detector de fuga')
                        ->helperText('Toma o sube una foto del detector cuando se detecte fuga de gas')
                        ->disk('s3')
                        ->directory('reportes/'.$this->orden->numero_orden)
                        ->fetchFileInformation(false)
                        ->image()
                        ->imagePreviewHeight('100')
                        ->maxFiles(1)
                        ->maxSize(5120)
                        ->panelLayout('grid')
                        ->extraInputAttributes(['capture' => 'environment'])
                        ->visible(fn ($get) => (bool) $get('hay_fuga_gas'))
                        ->required(fn ($get) => (bool) $get('hay_fuga_gas'))
                        ->dehydrated(fn ($get) => (bool) $get('hay_fuga_gas'))
                        ->columnSpanFull(),
                    Forms\Components\ToggleButtons::make('excede_capacidad')
                        ->label('Excede Capacidad')
                        ->siNo()
                        ->helperText('La instalación supera capacidad permitida')
                        ->default(0),
                ]),

            Section::make('6. Observaciones')
                ->icon('heroicon-o-pencil-square')
                ->schema([
                    Forms\Components\Textarea::make('observaciones')
                        ->label('Comentarios Adicionales')
                        ->placeholder('Agrega aquí cualquier observación importante sobre la inspección...')
                        ->rows(4)
                        ->columnSpanFull(),
                ]),

            Section::make('7. Fotos Evidencias')
                ->icon('heroicon-o-camera')
                ->schema([
                    Forms\Components\FileUpload::make('imagenes')
                        ->label('Imágenes')
                        ->disk('s3')
                        ->directory('reportes/'.$this->orden->numero_orden)
                        ->fetchFileInformation(false)
                        ->multiple()
                        ->image()
                        ->imagePreviewHeight('100')
                        ->maxFiles(10)
                        ->maxSize(5120)
                        ->reorderable()
                        ->panelLayout('grid')
                        ->extraInputAttributes(['capture' => 'environment'])
                        ->columnSpanFull(),
                    Forms\Components\TextInput::make('video')
                        ->label('URL del Video')
                        ->url()
                        ->maxLength(500),
                ]),
        ];
    }

    /** @return array<int, Section> */
    private function investigacionSchema(): array
    {
        return [
            Section::make('1. Datos del Reporte')
                ->icon('heroicon-o-document-magnifying-glass')
                ->columns(2)
                ->schema([
                    Forms\Components\Select::make('convencion_id')
                        ->label('Convención')
                        ->options(
                            Convencion::query()
                                ->where('activo', true)
                                ->orderBy('nombre')
                                ->pluck('nombre', 'id')
                        )
                        ->searchable()
                        ->required()
                        ->placeholder('Seleccionar'),
                    Forms\Components\ToggleButtons::make('acompanamiento_tecnico')
                        ->label('¿Hubo acompañamiento técnico?')
                        ->siNo()
                        ->default(0)
                        ->live(),
                ]),

            Section::make('1b. Datos del Acompañante Técnico')
                ->icon('heroicon-o-user-group')
                ->columns(2)
                ->visible(fn ($get) => (bool) $get('acompanamiento_tecnico'))
                ->schema([
                    Forms\Components\TextInput::make('acompanante_nombre')
                        ->label('Nombre completo')
                        ->required()
                        ->maxLength(255),
                    Forms\Components\TextInput::make('acompanante_identificacion')
                        ->label('Identificación')
                        ->required()
                        ->maxLength(50),
                    Forms\Components\TextInput::make('acompanante_cargo')
                        ->label('Cargo / Empresa')
                        ->required()
                        ->maxLength(255),
                    Forms\Components\TextInput::make('acompanante_cuadrilla')
                        ->label('Código de Cuadrilla')
                        ->nullable()
                        ->maxLength(100),
                ]),

            Section::make('2. Persona o Comercio Investigado')
                ->icon('heroicon-o-user-circle')
                ->schema([
                    Forms\Components\Select::make('tipo_investigado')
                        ->label('Tipo de Investigado')
                        ->options(['persona' => 'Persona', 'comercio' => 'Comercio / Establecimiento'])
                        ->required()
                        ->live()
                        ->placeholder('Seleccionar'),
                    Forms\Components\TextInput::make('nombre_investigado')
                        ->label('Nombre completo')
                        ->maxLength(255)
                        ->visible(fn ($get) => $get('tipo_investigado') === 'persona'),
                    Forms\Components\TextInput::make('identificacion')
                        ->label('Identificación (CC / Pasaporte)')
                        ->maxLength(50)
                        ->visible(fn ($get) => $get('tipo_investigado') === 'persona'),
                    Forms\Components\Textarea::make('descripcion_fisica')
                        ->label('Descripción Física')
                        ->rows(3)
                        ->visible(fn ($get) => $get('tipo_investigado') === 'persona'),
                    Forms\Components\TextInput::make('nombre_comercio_inv')
                        ->label('Nombre del Comercio / Establecimiento')
                        ->maxLength(255)
                        ->visible(fn ($get) => $get('tipo_investigado') === 'comercio'),
                    Forms\Components\Select::make('tipo_comercio_inv_id')
                        ->label('Tipo de Comercio')
                        ->options(
                            TipoComercio::query()
                                ->where('activo', true)
                                ->orderBy('nombre')
                                ->pluck('nombre', 'id')
                        )
                        ->searchable()
                        ->placeholder('Seleccionar')
                        ->visible(fn ($get) => $get('tipo_investigado') === 'comercio'),
                ]),
            Section::make('3. Actividad Realizada')
                ->icon('heroicon-o-check-badge')
                ->schema([
                    Repeater::make('actividades')
                        ->label('Actividades Realizadas')
                        ->schema([
                            Forms\Components\Textarea::make('descripcion_orden')
                                ->label('Actividad asignada')
                                ->disabled()
                                ->dehydrated(true)
                                ->columnSpanFull()
                                ->placeholder('—'),
                            Forms\Components\Textarea::make('actividades')
                                ->autosize()
                                ->label('Respuesta del investigador')
                                ->columnSpanFull()
                                ->placeholder('Describe las actividades realizadas durante la investigación...')
                                ->required(),
                        ])
                        ->columns(1)
                        ->collapsible()
                        ->addable(false),
                ]),
            Section::make('4. Resultado')
                ->icon('heroicon-o-check-badge')
                ->schema([
                    Forms\Components\Select::make('resultado_reporte_id')
                        ->label('Resultado de la Investigación')
                        ->options(
                            ResultadoReporte::query()
                                ->where('activo', true)
                                ->orderBy('nombre')
                                ->pluck('nombre', 'id')
                        )
                        ->searchable()
                        ->placeholder('Seleccionar'),
                ]),

            Section::make('5. Observaciones')
                ->icon('heroicon-o-pencil-square')
                ->schema([
                    Forms\Components\Textarea::make('observaciones')
                        ->label('Novedades / Observaciones')
                        ->placeholder('Describe los hallazgos y novedades de la investigación...')
                        ->rows(4)
                        ->columnSpanFull(),
                ]),

            Section::make('6. Evidencias')
                ->icon('heroicon-o-camera')
                ->schema([
                    Forms\Components\FileUpload::make('imagenes')
                        ->label('Imágenes')
                        ->disk('s3')
                        ->directory('reportes/'.$this->orden->numero_orden)
                        ->fetchFileInformation(false)
                        ->multiple()
                        ->acceptedFileTypes([
                            'image/*',
                            'application/pdf',
                            'application/msword',
                            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                            'application/vnd.ms-excel',
                            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                            'application/vnd.ms-powerpoint',
                            'application/vnd.openxmlformats-officedocument.presentationml.presentation',
                        ])
                        ->maxFiles(10)
                        ->maxSize(5120)
                        ->reorderable()
                        ->panelLayout('grid')
                        ->extraInputAttributes(['capture' => 'environment'])
                        ->columnSpanFull(),
                    Forms\Components\TextInput::make('video')
                        ->label('URL del Video')
                        ->url()
                        ->maxLength(500),
                ]),
        ];
    }

    /** @return array<int, Section> */
    private function gestionLegalSchema(): array
    {
        return [
            Section::make('1. Datos de la Actividad')
                ->icon('heroicon-o-clipboard-document-list')
                ->columns(2)
                ->schema([
                    Forms\Components\Placeholder::make('tipo_gestion_legal_display')
                        ->label('Tipo de Gestión Legal')
                        ->content(function (): string {
                            $label = TipologiaOrden::find($this->orden->tipo_gestion_legal ?? null)?->nombre;

                            return $label ?? ($this->orden->tipo_gestion_legal ?? '—');
                        }),
                    Forms\Components\DatePicker::make('fecha_ejecucion')
                        ->label('Fecha de Ejecución')
                        ->required()
                        ->displayFormat('d/m/Y'),
                    Forms\Components\TextInput::make('departamento')
                        ->label('Departamento')
                        ->maxLength(255),
                    Forms\Components\TextInput::make('municipio')
                        ->label('Municipio')
                        ->maxLength(255),
                    Forms\Components\TextInput::make('radio_objetivo')
                        ->label('Radio del Objetivo')
                        ->maxLength(255)
                        ->columnSpanFull(),
                ]),
            Section::make('2. Actividad Realizada')
                ->icon('heroicon-o-check-badge')
                ->schema([
                    Repeater::make('actividades')
                        ->label('Actividades Por Realizar')
                        ->schema([
                            Forms\Components\TextInput::make('descripcion_orden')
                                ->label('Actividad asignada')
                                ->disabled()
                                ->dehydrated(true)
                                ->columnSpanFull()
                                ->placeholder('—'),
                            Forms\Components\Textarea::make('actividades')
                                ->autosize()
                                ->label('Respuesta del Investigador')
                                ->columnSpanFull()
                                ->placeholder('Describe las actividades realizadas...')
                                ->required(),
                        ])
                        ->columns(1)
                        ->collapsible()
                        ->addable(false),
                ]),
            Section::make('3. Observaciones')
                ->icon('heroicon-o-pencil-square')
                ->schema([
                    Forms\Components\Textarea::make('observaciones')
                        ->label('Novedades / Observaciones')
                        ->placeholder('Describe el desarrollo de la actividad...')
                        ->rows(4)
                        ->columnSpanFull(),
                ]),
            Section::make('4. Evidencias')
                ->icon('heroicon-o-camera')
                ->schema([
                    Forms\Components\FileUpload::make('imagenes')
                        ->label('Imágenes / Archivos')
                        ->disk('s3')
                        ->directory('reportes/'.$this->orden->numero_orden)
                        ->fetchFileInformation(false)
                        ->multiple()
                        ->acceptedFileTypes([
                            'image/*',
                            'application/pdf',
                            'application/msword',
                            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                            'application/vnd.ms-excel',
                            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                            'application/vnd.ms-powerpoint',
                            'application/vnd.openxmlformats-officedocument.presentationml.presentation',
                        ])
                        ->maxFiles(10)
                        ->maxSize(5120)
                        ->reorderable()
                        ->panelLayout('grid')
                        ->extraInputAttributes(['capture' => 'environment'])
                        ->columnSpanFull(),
                    Forms\Components\TextInput::make('video')
                        ->label('URL del Video')
                        ->url()
                        ->maxLength(500),
                ]),
        ];
    }

    /** @return array<int, Section> */
    private function gestionRiesgoSchema(): array
    {
        return [
            Section::make('1. Actividad Realizada')
                ->icon('heroicon-o-check-badge')
                ->schema([
                    Repeater::make('actividades')
                        ->label('Actividades Realizadas')
                        ->schema([
                            Forms\Components\TextInput::make('descripcion_orden')
                                ->label('Actividad asignada')
                                ->disabled()
                                ->dehydrated(true)
                                ->columnSpanFull()
                                ->placeholder('—'),
                            Forms\Components\Textarea::make('actividades')
                                ->autosize()
                                ->label('Respuesta del técnico')
                                ->columnSpanFull()
                                ->placeholder('Describe las actividades realizadas...')
                                ->required(),
                        ])
                        ->columns(1)
                        ->collapsible()
                        ->addable(false),
                ]),

            Section::make('2. Observaciones')
                ->icon('heroicon-o-pencil-square')
                ->schema([
                    Forms\Components\Textarea::make('observaciones')
                        ->label('Novedades / Observaciones')
                        ->placeholder('Describe los hallazgos y novedades de la gestión de riesgo...')
                        ->rows(4)
                        ->columnSpanFull(),
                ]),

            Section::make('3. Evidencias')
                ->icon('heroicon-o-paper-clip')
                ->schema([
                    Forms\Components\FileUpload::make('imagenes')
                        ->label('Archivos / Evidencias')
                        ->helperText('Acepta imágenes, PDF, Word, Excel y PowerPoint (máx. 10 MB por archivo)')
                        ->disk('s3')
                        ->directory('reportes/'.$this->orden->numero_orden)
                        ->fetchFileInformation(false)
                        ->multiple()
                        ->acceptedFileTypes([
                            'image/*',
                            'application/pdf',
                            'application/msword',
                            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                            'application/vnd.ms-excel',
                            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                            'application/vnd.ms-powerpoint',
                            'application/vnd.openxmlformats-officedocument.presentationml.presentation',
                        ])
                        ->maxFiles(10)
                        ->maxSize(10240)
                        ->reorderable()
                        ->panelLayout('grid')
                        ->columnSpanFull(),
                    Forms\Components\TextInput::make('video')
                        ->label('URL del Video')
                        ->url()
                        ->maxLength(500),
                ]),
        ];
    }

    /** @return array<int, Section> */
    private function vigilanciaSchema(): array
    {
        return [
            Section::make('1. Turno')
                ->icon('heroicon-o-clock')
                ->columns(3)
                ->schema([
                    Forms\Components\DatePicker::make('fecha_turno')
                        ->label('Fecha del Turno')
                        ->required()
                        ->displayFormat('d/m/Y'),
                    Forms\Components\TimePicker::make('hora_inicio')
                        ->label('Hora de Inicio')
                        ->required(),
                    Forms\Components\TimePicker::make('hora_fin')
                        ->label('Hora de Fin')
                        ->required(),
                ]),

            Section::make('2. Novedades')
                ->icon('heroicon-o-bell-alert')
                ->schema([
                    Forms\Components\ToggleButtons::make('hay_novedad')
                        ->label('¿Hay novedades?')
                        ->siNo()
                        ->helperText('Indica si hubo novedades durante el turno')
                        ->default(0)
                        ->live(),
                    Forms\Components\Textarea::make('descripcion_novedad')
                        ->label('Descripción de las Novedades')
                        ->placeholder('Detalla las novedades observadas durante el turno...')
                        ->rows(4)
                        ->required(fn ($get) => (bool) $get('hay_novedad'))
                        ->visible(fn ($get) => (bool) $get('hay_novedad'))
                        ->columnSpanFull(),
                    Forms\Components\ToggleButtons::make('hay_reincidencia')
                        ->label('¿Hay reincidencia detectada?')
                        ->siNo()
                        ->default(0)
                        ->visible(fn ($get) => (bool) $get('hay_novedad')),
                ]),

            Section::make('3. Resultado')
                ->icon('heroicon-o-check-badge')
                ->schema([
                    Forms\Components\Select::make('resultado_reporte_id')
                        ->label('Resultado del Turno')
                        ->options(
                            ResultadoReporte::query()
                                ->where('activo', true)
                                ->orderBy('nombre')
                                ->pluck('nombre', 'id')
                        )
                        ->searchable()
                        ->placeholder('Seleccionar'),
                ]),

            Section::make('4. Observaciones')
                ->icon('heroicon-o-pencil-square')
                ->schema([
                    Forms\Components\Textarea::make('observaciones')
                        ->label('Observaciones Generales')
                        ->placeholder('Observaciones generales del turno...')
                        ->rows(4)
                        ->columnSpanFull(),
                ]),

            Section::make('5. Evidencias')
                ->icon('heroicon-o-camera')
                ->schema([
                    Forms\Components\FileUpload::make('imagenes')
                        ->label('Imágenes')
                        ->disk('s3')
                        ->directory('reportes/'.$this->orden->numero_orden)
                        ->fetchFileInformation(false)
                        ->multiple()
                        ->acceptedFileTypes([
                            'image/*',
                            'application/pdf',
                            'application/msword',
                            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                            'application/vnd.ms-excel',
                            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                            'application/vnd.ms-powerpoint',
                            'application/vnd.openxmlformats-officedocument.presentationml.presentation',
                        ])
                        ->maxFiles(10)
                        ->maxSize(5120)
                        ->reorderable()
                        ->panelLayout('grid')
                        ->extraInputAttributes(['capture' => 'environment'])
                        ->columnSpanFull(),
                    Forms\Components\TextInput::make('video')
                        ->label('URL del Video')
                        ->url()
                        ->maxLength(500),
                ]),
        ];
    }

    /** @return array<int, Section> */
    private function auditoriaCampoSchema(): array
    {
        $subtipo = match ($this->orden->tipo_auditoria_campo) {
            'visita_calidad_emergencia' => 'Visita de Calidad — Emergencia',
            'visita_calidad_trabajos_varios' => 'Visita de Calidad — Trabajos Varios',
            'visita_calidad_medidores_digitales' => 'Visita de Calidad — Medidores Digitales',
            'visita_calidad_suspensiones' => 'Visita de Calidad — Suspensiones',
            default => 'Auditoría de Campo',
        };

        $esMedidoresDigitales = $this->orden->tipo_auditoria_campo === 'visita_calidad_medidores_digitales';

        if ($this->orden->tipo_auditoria_campo === 'visita_calidad_suspensiones') {
            return $this->suspensionesSchema($subtipo);
        }

        return [
            Section::make('Información General')
                ->icon('heroicon-o-document-text')
                ->columns(2)
                ->schema([
                    Forms\Components\Placeholder::make('subtipo_display')
                        ->label('Subtipo')
                        ->content($subtipo),
                    Forms\Components\Placeholder::make('ot_display')
                        ->label('OT')
                        ->content($this->orden->numero_orden),
                    Forms\Components\Placeholder::make('contrato_display')
                        ->label('Contrato')
                        ->content($this->orden->contrato ?? '—'),
                    Forms\Components\Placeholder::make('cliente_display')
                        ->label('Nombre del Usuario')
                        ->content($this->orden->cliente ?? '—'),
                    Forms\Components\Placeholder::make('tecnico_display')
                        ->label('Nombre del Técnico')
                        ->content($this->orden->tecnico ?? '—'),
                    Forms\Components\Placeholder::make('direccion_display')
                        ->label('Dirección')
                        ->content($this->orden->direccion ?? '—'),
                    Forms\Components\Placeholder::make('barrio_display')
                        ->label('Barrio')
                        ->content($this->orden->barrio ?? '—'),
                    Forms\Components\Placeholder::make('comentario_tecnico_display')
                        ->label('Comentario Técnico')
                        ->content($this->orden->comentario_tecnico ?? '—'),
                    Forms\Components\Placeholder::make('comentario_usuario_display')
                        ->label('Comentario del Usuario')
                        ->content($this->orden->comentario_usuario ?? '—'),

                ]),

            Section::make('Datos de Quién Atiende la Visita')
                ->icon('heroicon-o-user-circle')
                ->columns(2)
                ->schema([
                    Forms\Components\TextInput::make('nombre_atiende')
                        ->label('Nombre')
                        ->required()
                        ->maxLength(255),
                    Forms\Components\Select::make('vinculo_usuario')
                        ->label('Vínculo con el usuario')
                        ->options([
                            'titular' => 'Titular',
                            'familiar' => 'Familiar',
                            'vecino' => 'Vecino',
                            'otro' => 'Otro',
                        ])
                        ->placeholder('Seleccionar'),
                    Forms\Components\TextInput::make('celular_atiende')
                        ->label('Celular')
                        ->tel()
                        ->maxLength(20),
                    Forms\Components\DateTimePicker::make('fecha_hora_atencion')
                        ->label('Fecha y Hora de Atención')
                        ->required()
                        ->displayFormat('d/m/Y H:i'),
                ]),

            ...($esMedidoresDigitales ? [] : [
                Section::make('Validación de la Atención y Ejecución')
                    ->icon('heroicon-o-check-circle')
                    ->columns(2)
                    ->schema([
                        Forms\Components\ToggleButtons::make('recibio_visita')
                            ->label('¿Recibió la visita del técnico?')
                            ->siNo()
                            ->default(0),
                        Forms\Components\ToggleButtons::make('se_realizo_revision')
                            ->label('¿Se realizó revisión técnica o trabajos?')
                            ->siNo()
                            ->default(0),
                        Forms\Components\DatePicker::make('fecha_ejecucion')
                            ->label('Fecha de ejecución')
                            ->displayFormat('d/m/Y'),
                        Forms\Components\TextInput::make('tiempo_ejecucion')
                            ->label('Tiempo aproximado de ejecución')
                            ->placeholder('Ej: 2 horas')
                            ->maxLength(100),
                        Forms\Components\Textarea::make('descripcion_trabajo')
                            ->label('Descripción del trabajo / reparación realizada')
                            ->rows(3)
                            ->columnSpanFull(),
                    ]),

                Section::make('Hallazgos Técnicos y Validación Física')
                    ->icon('heroicon-o-magnifying-glass')
                    ->columns(2)
                    ->schema([
                        Forms\Components\ToggleButtons::make('se_detecto_fuga')
                            ->label('¿Se detectó fuga o falla?')
                            ->siNo()
                            ->default(0)
                            ->live()
                            ->columnSpanFull(),
                        Forms\Components\TextInput::make('ppm')
                            ->label('Medición PPM')
                            ->maxLength(50)
                            ->visible(fn ($get) => (bool) $get('se_detecto_fuga')),
                        Forms\Components\TextInput::make('vol_porcentaje')
                            ->label('VOL %')
                            ->maxLength(50)
                            ->visible(fn ($get) => (bool) $get('se_detecto_fuga')),
                        Forms\Components\ToggleButtons::make('problema_persiste')
                            ->label('¿Actualmente el problema persiste?')
                            ->siNo()
                            ->default(0),
                        Forms\Components\ToggleButtons::make('evidencia_reparacion')
                            ->label('¿Se evidencia la reparación en el punto?')
                            ->siNo()
                            ->default(0),
                        Forms\Components\ToggleButtons::make('servicio_correcto')
                            ->label('¿El servicio funciona correctamente?')
                            ->siNo()
                            ->default(0)
                            ->columnSpanFull(),
                    ]),

                Section::make('Materiales y Cobros')
                    ->icon('heroicon-o-currency-dollar')
                    ->columns(2)
                    ->schema([
                        Forms\Components\ToggleButtons::make('se_usaron_materiales')
                            ->label('¿Se utilizaron materiales?')
                            ->siNo()
                            ->default(0)
                            ->live()
                            ->columnSpanFull(),
                        Forms\Components\Select::make('quien_suministro_materiales')
                            ->label('¿Quién suministró los materiales?')
                            ->options([
                                'tecnico' => 'Técnico',
                                'usuario' => 'Usuario',
                                'empresa' => 'Empresa',
                            ])
                            ->placeholder('Seleccionar')
                            ->visible(fn ($get) => (bool) $get('se_usaron_materiales'))
                            ->columnSpanFull(),
                        Forms\Components\ToggleButtons::make('usuario_asumio_costo')
                            ->label('¿El usuario asumió algún costo?')
                            ->siNo()
                            ->default(0)
                            ->live()
                            ->columnSpanFull(),
                        Forms\Components\TextInput::make('valor_pagado')
                            ->label('Valor pagado')
                            ->maxLength(100)
                            ->visible(fn ($get) => (bool) $get('usuario_asumio_costo')),
                        Forms\Components\Select::make('medio_pago')
                            ->label('Medio de pago')
                            ->options([
                                'efectivo' => 'Efectivo',
                                'transferencia' => 'Transferencia',
                            ])
                            ->placeholder('Seleccionar')
                            ->visible(fn ($get) => (bool) $get('usuario_asumio_costo')),
                        Forms\Components\ToggleButtons::make('entrego_factura')
                            ->label('¿Se entregó factura, IVT o soporte de cobro?')
                            ->siNo()
                            ->default(0)
                            ->columnSpanFull(),
                    ]),

                Section::make('Trazabilidad y Contradicción')
                    ->icon('heroicon-o-document-check')
                    ->columns(2)
                    ->schema([
                        Forms\Components\TextInput::make('tecnico_dejo_documento')
                            ->label('¿El técnico dejó algún documento (IVT, certificado)?')
                            ->maxLength(255)
                            ->columnSpanFull(),
                        Forms\Components\ToggleButtons::make('informaron_no_estaba')
                            ->label('¿Le informaron erróneamente que no estaba en la vivienda?')
                            ->siNo()
                            ->default(0),
                    ]),
            ]),

            ...($esMedidoresDigitales ? [
                Section::make('Validación y Hallazgos — Medidores Digitales')
                    ->icon('heroicon-o-cpu-chip')
                    ->columns(2)
                    ->schema([
                        Forms\Components\TextInput::make('tecnico_atendio_medidor')
                            ->label('Técnico que atendió')
                            ->required()
                            ->maxLength(255),
                        Forms\Components\TextInput::make('numero_medidor_instalado')
                            ->label('Número de medidor instalado')
                            ->required()
                            ->maxLength(100),
                        Forms\Components\Select::make('resultado_medidor')
                            ->label('Resultado de la auditoría')
                            ->options([
                                'conforme' => 'Conforme',
                                'no_conforme' => 'No conforme',
                                'seguimiento_urgente' => 'Requiere seguimiento urgente',
                            ])
                            ->required()
                            ->placeholder('Seleccionar')
                            ->columnSpanFull(),
                        Forms\Components\ToggleButtons::make('solicito_dinero_medidor')
                            ->label('¿Solicitó, insinuó o recibió dinero?')
                            ->siNo()
                            ->default(0),
                        Forms\Components\ToggleButtons::make('gestion_conforme_medidor')
                            ->label('¿Gestión conforme a procedimientos?')
                            ->siNo()
                            ->default(0),
                        Forms\Components\ToggleButtons::make('requiere_seguimiento_medidor')
                            ->label('¿Requiere seguimiento?')
                            ->siNo()
                            ->default(0),
                        Forms\Components\ToggleButtons::make('informo_gratuidad_medidor')
                            ->label('¿Informó gratuidad medidor/instalación?')
                            ->siNo()
                            ->default(0),
                        Forms\Components\Textarea::make('hallazgos_medidor')
                            ->label('Hallazgos / observaciones')
                            ->rows(3)
                            ->columnSpanFull(),
                    ]),
            ] : []),

            Section::make('Autorización y Firmas')
                ->icon('heroicon-o-pencil')
                ->columns(2)
                ->schema([
                    Forms\Components\ToggleButtons::make('autoriza')
                        ->label('¿El usuario autoriza la recolección de esta información?')
                        ->siNo()
                        ->rules(['accepted'])
                        ->validationMessages(['accepted' => 'Debes contar con la autorización del usuario para enviar el reporte.'])
                        ->default(0)
                        ->columnSpanFull(),
                    Forms\Components\TextInput::make('cedula_usuario')
                        ->label('Cédula del Usuario')
                        ->required()
                        ->maxLength(20),
                    Forms\Components\TextInput::make('cedula_auditor')
                        ->label('Cédula del Auditor')
                        ->required()
                        ->maxLength(20),
                    SignaturePad::make('firma_usuario')
                        ->label('Firma del Usuario')
                        ->columnSpanFull(),
                    SignaturePad::make('firma_auditor')
                        ->label('Firma del Auditor')
                        ->columnSpanFull(),
                ]),

            Section::make('Observaciones')
                ->icon('heroicon-o-pencil-square')
                ->schema([
                    Forms\Components\Textarea::make('observaciones')
                        ->label('Observaciones')
                        ->placeholder('Observaciones adicionales...')
                        ->rows(4)
                        ->columnSpanFull(),
                ]),

            Section::make('Soporte Fotográfico y Evidencias')
                ->icon('heroicon-o-camera')
                ->schema([
                    Forms\Components\FileUpload::make('imagenes')
                        ->label('Fotos')
                        ->disk('s3')
                        ->directory('reportes/'.$this->orden->numero_orden)
                        ->fetchFileInformation(false)
                        ->multiple()
                        ->image()
                        ->imagePreviewHeight('100')
                        ->maxFiles(10)
                        ->maxSize(5120)
                        ->reorderable()
                        ->panelLayout('grid')
                        ->extraInputAttributes(['capture' => 'environment'])
                        ->columnSpanFull(),
                    Forms\Components\TagsInput::make('urls_evidencia')
                        ->label('URLs de evidencia / documentos')
                        ->placeholder('Pega una URL y presiona Enter')
                        ->hint('Agrega links a documentos, Google Drive, etc.')
                        ->columnSpanFull(),
                ]),
        ];
    }

    /**
     * Las órdenes que vienen de Survey123 no traen usuario, barrio, dirección ni comentarios:
     * en ese caso se ocultan en vez de mostrar un guion.
     */
    private function mostrarDatoDeLaOrden(?string $valor): bool
    {
        return $this->orden->survey_registro_id === null || filled($valor);
    }

    /**
     * Despacha al método de guardado específico según el tipo de servicio.
     * Fraudes tiene lógica propia por el comercio y la ubicación; Vigilancia no cierra la orden.
     */
    public function submit(): void
    {
        $data = $this->form->getState();

        // Descartar referencias temporales de Livewire que no llegaron a subirse a S3
        // (p.ej. un borrador restaurado con un archivo que quedó a medio subir).
        foreach (['imagenes', 'foto_detector_fuga', 'fotos_fachada', 'fotos_lectura', 'fotos_dispositivo', 'fotos_suspension', 'fotos_medidor', 'fotos_no_ejecucion'] as $campoArchivo) {
            if (array_key_exists($campoArchivo, $data)) {
                $data[$campoArchivo] = $this->descartarReferenciasTemporales($data[$campoArchivo]);
            }
        }

        if ($this->orden->tipo_auditoria_campo === 'visita_calidad_suspensiones') {
            $data = $this->limpiarCamposSuspensionNoAplicables($data);
        }

        // Normalizar actividades con UUID
        if (! empty($data['actividades']) && is_array($data['actividades'])) {
            foreach ($data['actividades'] as $i => $item) {
                if (empty($item['uuid'])) {
                    $data['actividades'][$i]['uuid'] = (string) Str::uuid();
                }
            }
        }

        match ($this->orden->tipo_servicio) {
            TipoServicio::Fraudes,
            TipoServicio::RevisionMedidores => $this->submitFraudes($data),
            TipoServicio::Investigacion => $this->submitServicioGenerico($data),
            TipoServicio::GestionLegal => $this->submitServicioGenerico($data),
            TipoServicio::Vigilancia => $this->submitVigilancia($data),
            TipoServicio::Gestion_Riesgo => $this->submitServicioGenerico($data),
            TipoServicio::AuditoriaCampo => $this->submitAuditoriaCampo($data),
        };
    }

    /** @param array<string, mixed> $data */
    private function submitFraudes(array $data): void
    {
        // Crear comercio si el tipo de investigado es comercio
        $comercioRecord = comercio::create([
            'nombre_comercio' => $data['nombre_comercio'],
            'tipo_comercio_id' => $data['tipo_comercio_id'],
        ]);
        // Normalizar imágenes para guardarlas en el reporte
        $imagenes = $this->normalizarImagenes($data);
        // Extraer foto de detector de fuga para posibles notificaciones e incidencias, pero no guardarla directamente en el reporte (se guarda en imágenes si viene en el formulario)
        $fotoDetectorFuga = $this->extraerFotoDetectorFuga($data);
        // Cargar contenido y mime type de la foto del detector de fuga para usar en notificaciones e incidencias si es necesario
        $fotoDetectorData = $this->cargarFotoDetectorData($fotoDetectorFuga);
        // Cargar mime type de la foto del detector de fuga para usar en notificaciones e incidencias si es necesario
        $fotoDetectorMimeType = $this->cargarFotoDetectorMimeType($fotoDetectorFuga);
        // Eliminar campos específicos de comercio e imagen del detector de fuga para no guardarlos directamente en el reporte (comercio se relaciona por ID, foto_detector_fuga se normaliza en imágenes)
        unset($data['nombre_comercio'], $data['tipo_comercio_id'], $data['foto_detector_fuga']);
        // Crear ubicación con latitud, longitud y dirección de la orden
        $ubicacionRecord = ubicacion::create([
            'latitud' => $this->latitud,
            'longitud' => $this->longitud,
            'direccion' => $this->orden->direccion,
        ]);
        // Crear el reporte con los datos del formulario, las imágenes normalizadas, y las relaciones con orden, personal, ubicación y comercio
        $reporte = reportes::create([
            ...$data,
            'imagenes' => $imagenes,
            'orden_job_id' => $this->orden->id,
            'personals_id' => auth()->user()->personals_id,
            'numero_orden' => $this->orden->numero_orden,
            'ubicacions_id' => $ubicacionRecord->id,
            'comercios_id' => $comercioRecord->id,
            'actividades' => $data['actividades'] ?? null,
        ]);
        // Actualizar estado de la orden a EnRevision para que el coordinador pueda revisarla
        $this->orden->update(['estado' => EstadoOrden::EnRevision]);
        // Notificar al coordinador que hay un nuevo reporte para revisar
        $this->notificarCoordinador();
        // Si hay fuga de gas, exceso de capacidad o bypass, notificar incidencias a los correos activos
        $this->dispatch('borrador-limpiar');
        // Verificar si el reporte tiene anomalia de tipo bypass para incluirlo en las condiciones de notificación de incidencias
        $bypassId = TipoAnomalia::where('activo', true)->where('nombre', 'Bypass')->value('id');
        // Verificar si el reporte tiene la anomalia de bypass seleccionada
        $hasBypass = $bypassId
            && ! empty($data['anomalia'])
            && is_array($data['anomalia'])
            && in_array($bypassId, $data['anomalia'], true);
        // Notificar incidencias si hay fuga de gas, exceso de capacidad o bypass
        if ($data['hay_fuga_gas'] || $data['excede_capacidad'] || $hasBypass) {
            $this->notificarIncidencias($reporte, $data, $fotoDetectorFuga, $fotoDetectorData, $fotoDetectorMimeType);
        }
        // Limpiar borrador del formulario
        $this->redirect(route('tecnico.mis-ordenes'), navigate: true);
    }

    /**
     * Descarta referencias temporales de Livewire (formato "livewire-file:...") que quedaron
     * en el estado del formulario sin llegar a subirse al disco S3 —por ejemplo, al restaurar
     * un borrador guardado mientras un archivo estaba a medio subir.
     *
     * @param  array<int, string>|string|null  $value
     * @return array<int, string>|string|null
     */
    private function descartarReferenciasTemporales(array|string|null $value): array|string|null
    {
        if (is_string($value)) {
            return str_starts_with($value, 'livewire-file:') ? null : $value;
        }

        if (is_array($value)) {
            return array_values(array_filter(
                $value,
                fn (mixed $path): bool => is_string($path) && ! str_starts_with($path, 'livewire-file:')
            ));
        }

        return $value;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<int, string>|null
     */
    private function normalizarImagenes(array $data): ?array
    {
        $imagenes = [];

        // Si vienen imágenes desde el formulario, agregarlas al arreglo de imágenes normalizadas
        if (! empty($data['imagenes']) && is_array($data['imagenes'])) {
            $imagenes = array_values($data['imagenes']);
        }

        if (! empty($data['foto_detector_fuga'])) {
            $fotoDetectorFuga = $data['foto_detector_fuga'];

            if (is_array($fotoDetectorFuga)) {
                $imagenes = array_merge($imagenes, array_values($fotoDetectorFuga));
            } elseif (is_string($fotoDetectorFuga)) {
                $imagenes[] = $fotoDetectorFuga;
            }
        }

        return $imagenes !== [] ? $imagenes : null;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function extraerFotoDetectorFuga(array $data): ?string
    {
        // Si no viene el campo de foto del detector de fuga, retornar null
        if (empty($data['foto_detector_fuga'])) {
            return null;
        }

        $fotoDetectorFuga = $data['foto_detector_fuga'];

        if (is_array($fotoDetectorFuga)) {
            $fotoDetectorFuga = reset($fotoDetectorFuga);
        }

        return is_string($fotoDetectorFuga) && $fotoDetectorFuga !== '' ? $fotoDetectorFuga : null;
    }

    private function cargarFotoDetectorData(?string $fotoDetectorFuga): ?string
    {

        // Si no hay foto del detector de fuga, retornar null
        if (! $fotoDetectorFuga) {
            return null;
        }

        try {
            return Storage::disk('s3')->exists($fotoDetectorFuga)
                ? Storage::disk('s3')->get($fotoDetectorFuga)
                : null;
        } catch (UnableToCheckExistence) {
            return null;
        }
    }

    private function cargarFotoDetectorMimeType(?string $fotoDetectorFuga): ?string
    {
        // Si no hay foto del detector de fuga, retornar null
        if (! $fotoDetectorFuga) {
            return null;
        }

        try {
            return Storage::disk('s3')->exists($fotoDetectorFuga)
                ? Storage::disk('s3')->mimeType($fotoDetectorFuga)
                : null;
        } catch (UnableToCheckExistence) {
            return null;
        }
    }

    /** @param array<string, mixed> $data */
    private function submitServicioGenerico(array $data): void
    {
        // Para servicios de Investigación, Gestión Legal y Gestión de Riesgo, el proceso de guardado es similar sin lógica específica de comercio o ubicación
        $datosServicio = $data;
        // Eliminar campos que no son parte de datos_servicio para guardarlos en columnas específicas del reporte
        unset($datosServicio['observaciones'], $datosServicio['imagenes'], $datosServicio['video'], $datosServicio['geo_referencia'], $datosServicio['actividades']);
        // Crear ubicación con latitud, longitud y dirección de la orden
        $ubicacionRecord = ubicacion::create([
            'latitud' => $this->latitud,
            'longitud' => $this->longitud,
            'direccion' => $this->orden->direccion ?? null,
        ]);

        // Crear el reporte con los datos del formulario y las relaciones con orden y personal
        reportes::create([
            'orden_job_id' => $this->orden->id,
            'personals_id' => auth()->user()->personals_id,
            'numero_orden' => $this->orden->numero_orden,
            'observaciones' => $data['observaciones'] ?? null,
            'imagenes' => $data['imagenes'] ?? null,
            'video' => $data['video'] ?? null,
            'geo_referencia' => $data['geo_referencia'] ?? null,
            'datos_servicio' => $datosServicio,
            'ubicacions_id' => $ubicacionRecord->id,
            'actividades' => $data['actividades'] ?? null,
        ]);

        // Actualizar estado de la orden a EnRevision para que el coordinador pueda revisarla
        $this->orden->update(['estado' => EstadoOrden::EnRevision]);
        // Notificar al coordinador que hay un nuevo reporte para revisar
        $this->notificarCoordinador();
        // Limpiar borrador del formulario
        $this->dispatch('borrador-limpiar');
        // Redirigir al técnico a sus órdenes después de enviar el reporte
        $this->redirect(route('tecnico.mis-ordenes'), navigate: true);
    }

    /** @param array<string, mixed> $data */
    private function submitVigilancia(array $data): void
    {
        // Para el servicio de Vigilancia, el proceso de guardado es similar a los servicios genéricos pero sin actualizar el estado de la orden (permanece EnProgreso) y sin notificar al coordinador
        $datosServicio = $data;
        // Eliminar campos que no son parte de datos_servicio para guardarlos en columnas específicas del reporte
        unset($datosServicio['observaciones'], $datosServicio['imagenes'], $datosServicio['video'], $datosServicio['geo_referencia'], $datosServicio['actividades']);
        // Crear ubicación con latitud, longitud y dirección de la orden
        $ubicacionRecord = ubicacion::create([
            'latitud' => $this->latitud,
            'longitud' => $this->longitud,
            'direccion' => $this->orden->direccion ?? null,
        ]);
        // Crear el reporte con los datos del formulario y las relaciones con orden y personal
        reportes::create([
            'orden_job_id' => $this->orden->id,
            'personals_id' => auth()->user()->personals_id,
            'numero_orden' => $this->orden->numero_orden,
            'observaciones' => $data['observaciones'] ?? null,
            'imagenes' => $data['imagenes'] ?? null,
            'video' => $data['video'] ?? null,
            'geo_referencia' => $data['geo_referencia'] ?? null,
            'datos_servicio' => $datosServicio,
            'ubicacions_id' => $ubicacionRecord->id,
            'actividades' => $data['actividades'] ?? null,
        ]);

        // Vigilancia permanece EnProgreso hasta que el investigador la cierre manualmente
        $this->dispatch('borrador-limpiar');
        // Redirigir al técnico a sus órdenes después de enviar el reporte
        $this->redirect(route('tecnico.mis-ordenes'), navigate: true);
    }

    /** @param array<string, mixed> $data */
    private function submitAuditoriaCampo(array $data): void
    {   // Para el servicio de Auditoría de Campo, el proceso de guardado es similar a los servicios genéricos pero con un esquema específico para auditoría y sin lógica de comercio o ubicación
        $datosServicio = $data;
        // Eliminar campos que no son parte de datos_servicio para guardarlos en columnas específicas del reporte
        unset($datosServicio['observaciones'], $datosServicio['imagenes'], $datosServicio['geo_referencia']);
        // Crear ubicación con latitud, longitud y dirección de la orden
        $ubicacionRecord = ubicacion::create([
            'latitud' => $this->latitud,
            'longitud' => $this->longitud,
            'direccion' => $this->orden->direccion ?? null,
        ]);
        // Crear el reporte con los datos del formulario y las relaciones con orden y personal
        reportes::create([
            'orden_job_id' => $this->orden->id,
            'personals_id' => auth()->user()->personals_id,
            'numero_orden' => $this->orden->numero_orden,
            'observaciones' => $data['observaciones'] ?? null,
            'imagenes' => $data['imagenes'] ?? null,
            'geo_referencia' => $data['geo_referencia'] ?? null,
            'ubicacions_id' => $ubicacionRecord->id,
            'datos_servicio' => $datosServicio,
            'actividades' => $data['actividades'] ?? null,
        ]);
        // Actualizar estado de la orden a EnRevision para que el coordinador pueda revisarla
        $this->orden->update(['estado' => EstadoOrden::EnRevision]);
        // Notificar al coordinador que hay un nuevo reporte para revisar
        $this->notificarCoordinador();
        // Limpiar borrador del formulario
        $this->dispatch('borrador-limpiar');
        // Redirigir al técnico a sus órdenes después de enviar el reporte
        $this->redirect(route('tecnico.mis-ordenes'), navigate: true);
    }

    /** Avisa al coordinador que el técnico envió el reporte para revisión. */
    protected function notificarCoordinador(): void
    {
        // Obtener el correo del coordinador a partir del usuario que creó la orden y el técnico asignado a la orden para incluir su nombre en la notificación
        $email = $this->orden->creadoPor?->email;
        $tecnico = $this->orden->personal;
        // Si no se encuentra el correo del coordinador o el técnico asignado, no se puede enviar la notificación
        if (! $email || ! $tecnico) {
            return;
        }

        // Enviar correo al coordinador notificando que hay un nuevo reporte para revisar, incluyendo el número de orden y el nombre del técnico en el asunto y cuerpo del correo
        try {
            Mail::to($email)->send(new ReporteEnRevision($this->orden, $tecnico));
        } catch (\Exception $e) {
            Log::error('No se pudo notificar al coordinador sobre el reporte.', [
                'orden' => $this->orden->numero_orden,
                'email' => $email,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Envía alertas a todos los correos activos cuando se detecta fuga de gas o exceso de capacidad.
     * Solo aplica a órdenes de tipo Fraudes.
     *
     * @param  array<string, mixed>  $data
     */
    protected function notificarIncidencias(
        reportes $reporte,
        array $data,
        ?string $fotoDetectorFuga = null,
        ?string $fotoDetectorData = null,
        ?string $fotoDetectorMimeType = null,
    ): void {
        $correos = CorreoAlerta::where('activo', true)->pluck('email');

        if ($correos->isEmpty()) {
            return;
        }

        $incidencias = [];

        if ($data['hay_fuga_gas']) {
            $incidencias[] = 'Hay Fuga de Gas';
        }

        if ($data['excede_capacidad']) {
            $incidencias[] = 'Excede Capacidad';
        }

        if (! empty($data['anomalia']) && is_array($data['anomalia'])) {
            $bypassId = TipoAnomalia::where('activo', true)->where('nombre', 'Bypass')->value('id');

            if ($bypassId && in_array($bypassId, $data['anomalia'], true)) {
                $incidencias[] = 'Bypass';
            }
        }

        foreach ($correos as $email) {
            try {
                Mail::to($email)->send(new IncidenciaDetectada(
                    $this->orden,
                    $incidencias,
                    $fotoDetectorFuga,
                    $fotoDetectorData,
                    $fotoDetectorMimeType,
                    $fotoDetectorFuga ? basename($fotoDetectorFuga) : null,
                ));
            } catch (\Exception $e) {
                Log::error('No se pudo enviar alerta de incidencia.', [
                    'orden' => $this->orden->numero_orden,
                    'email' => $email,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }

    public function buscarUbicacionGis(): void
    {
        if (! $this->orden->contrato) {
            return;
        }

        $resultado = (new DataGisServices)->DataGisubicacion($this->orden->contrato);

        if (isset($resultado['error'])) {
            Notification::make()
                ->title('No se pudo obtener la ubicación')
                ->body($resultado['error'])
                ->warning()
                ->send();

            return;
        }

        $this->mapaGisUrl = $resultado['geometry']['link'];
    }

    public function render(): View
    {
        return view('livewire.tecnico.reporte-create');
    }
}
