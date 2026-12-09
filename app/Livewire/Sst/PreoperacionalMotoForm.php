<?php

namespace App\Livewire\Sst;

use App\Filament\Forms\Components\SignaturePad;
use App\Models\PreoperacionalMoto;
use App\Services\Sst\RegistroPreoperacional;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Wizard;
use Filament\Schemas\Components\Wizard\Step;
use Filament\Schemas\Schema;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Preoperacional de motocicleta del técnico: el de inicio (con la revisión de puntos) y el de cierre (kilometraje final).
 * La ruta define cuál se muestra (parámetro tipo). Va en pasos (wizard) para no desplazarse en el celular, y toma
 * la ubicación del celular; si no la da, se envía igual sin coordenadas.
 */
#[Layout('layouts.app')]
class PreoperacionalMotoForm extends Component implements HasActions, HasForms
{
    use InteractsWithActions;
    use InteractsWithForms;

    #[Locked]
    public string $tipo = PreoperacionalMoto::INICIO;

    /** @var array{nombre_completo: ?string, cedula: ?string, cargo_empresa: ?string} */
    #[Locked]
    public array $perfil = [];

    #[Locked]
    public ?string $inicioAbiertoId = null;

    /** @var array<string, mixed> */
    public array $data = [];

    /** Coordenadas que da el celular (navigator.geolocation); null si no las dio. */
    public ?float $latitud = null;

    public ?float $longitud = null;

    public function mount(string $tipo = PreoperacionalMoto::INICIO): void
    {
        abort_unless(in_array($tipo, [PreoperacionalMoto::INICIO, PreoperacionalMoto::CIERRE], true), 404);

        $this->tipo = $tipo;
        $this->perfil = app(RegistroPreoperacional::class)->datosDelPerfil(auth()->user());
        $this->inicioAbiertoId = PreoperacionalMoto::inicioAbiertoDe(auth()->user())?->id;

        $datos = [
            ...$this->perfil,
            'fecha' => now(PreoperacionalMoto::ZONA_HORARIA)->format('d/m/Y H:i'),
            'fotos' => [],
            'firma' => null,
        ];

        if ($this->esCierre()) {
            $datos['placa'] = $this->inicioAbierto()?->placa;
        } else {
            $datos['revision'] = collect(PreoperacionalMoto::REVISION)
                ->map(fn (array $grupo): array => array_fill_keys(array_keys($grupo['puntos']), 1))
                ->all();
        }

        $this->form->fill($datos);
    }

    public function form(Schema $form): Schema
    {
        return $form->schema([
            Wizard::make([
                $this->pasoDeDatos(),
                ...($this->esCierre() ? [] : $this->pasosDeRevision()),
                $this->pasoDeEvidencias(),
            ])
                ->submitAction(new HtmlString(Blade::render(
                    '<x-filament::button type="submit" icon="heroicon-o-paper-airplane" wire:loading.attr="disabled">{{ $texto }}</x-filament::button>',
                    ['texto' => $this->esCierre() ? 'Enviar cierre' : 'Enviar preoperacional'],
                ))),
        ])->statePath('data');
    }

    public function submit(): void
    {
        $usuario = auth()->user();

        abort_unless($usuario->can('sst.preoperacional'), 403);
        abort_if($this->esCierre() && PreoperacionalMoto::inicioAbiertoDe($usuario) === null, 403, 'No tienes un preoperacional de inicio abierto para cerrar.');
        abort_if(! $this->esCierre() && PreoperacionalMoto::inicioAbiertoDe($usuario) !== null, 403, 'Tienes una jornada abierta: envía su cierre antes de un nuevo inicio.');

        $datos = $this->form->getState();
        $datos['latitud'] = $this->latitud;
        $datos['longitud'] = $this->longitud;
        $datos['fotos'] = collect($datos['fotos'] ?? [])
            ->filter(fn (mixed $ruta): bool => is_string($ruta) && ! str_starts_with($ruta, 'livewire-file:'))
            ->values()->all();

        $registro = app(RegistroPreoperacional::class);

        try {
            $preoperacional = $this->esCierre()
                ? $registro->registrarCierre($usuario, $datos)
                : $registro->registrarInicio($usuario, $datos);
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(
                collect($e->errors())->mapWithKeys(fn (array $mensajes, string $campo): array => [
                    (in_array($campo, ['latitud', 'longitud'], true) ? $campo : 'data.'.$campo) => $mensajes,
                ])->all()
            );
        }

        Notification::make()
            ->title($this->esCierre()
                ? 'Cierre enviado. Recorriste '.number_format((int) $preoperacional->km_recorridos, 0, ',', '.').' km.'
                : ($preoperacional->con_novedades ? 'Preoperacional enviado con novedades.' : 'Preoperacional enviado.'))
            ->{$preoperacional->con_novedades ? 'warning' : 'success'}()
            ->send();

        $this->redirect($usuario->can('mis-ordenes.ver') ? route('tecnico.mis-ordenes') : route('dashboard'), navigate: true);
    }

    public function esCierre(): bool
    {
        return $this->tipo === PreoperacionalMoto::CIERRE;
    }

    public function render(): View
    {
        $usuario = auth()->user();

        return view('livewire.sst.preoperacional-moto-form', [
            'inicioAbierto' => $this->inicioAbierto(),
            'yaInicioHoy' => PreoperacionalMoto::inicioHoy($usuario),
            'declaracion' => PreoperacionalMoto::DECLARACION,
        ])->title($this->esCierre() ? 'Preoperacional — Cierre' : 'Preoperacional — Inicio');
    }

    private function inicioAbierto(): ?PreoperacionalMoto
    {
        return $this->inicioAbiertoId ? PreoperacionalMoto::query()->find($this->inicioAbiertoId) : null;
    }

    private function pasoDeDatos(): Step
    {
        $bloqueado = fn (string $campo): bool => filled($this->perfil[$campo] ?? null);

        return Step::make($this->esCierre() ? 'Datos y kilometraje final' : 'Datos')
            ->icon('heroicon-o-identification')
            ->columns(2)
            ->schema([
                Forms\Components\TextInput::make('nombre_completo')->label('Nombre completo')
                    ->required()->maxLength(255)->disabled($bloqueado('nombre_completo')),
                Forms\Components\TextInput::make('cedula')->label('Cédula')
                    ->required()->maxLength(30)->disabled($bloqueado('cedula')),
                Forms\Components\TextInput::make('cargo_empresa')->label('Cargo / Empresa')
                    ->required()->maxLength(255)->disabled($bloqueado('cargo_empresa')),
                Forms\Components\TextInput::make('fecha')->label('Fecha y hora')
                    ->disabled()->dehydrated(false),
                Forms\Components\TextInput::make('placa')->label('Placa de la motocicleta')
                    ->required(! $this->esCierre())->maxLength(10)
                    ->disabled($this->esCierre())->dehydrated(! $this->esCierre())
                    ->extraInputAttributes(['style' => 'text-transform: uppercase', 'autocomplete' => 'off']),
                Forms\Components\TextInput::make('kilometraje')
                    ->label($this->esCierre() ? 'Kilometraje final' : 'Kilometraje al inicio')
                    ->required()->integer()->minValue($this->esCierre() ? (int) $this->inicioAbierto()?->kilometraje : 0)
                    ->suffix('km')
                    ->helperText($this->esCierre() && $this->inicioAbierto()
                        ? 'Al inicio marcaba '.number_format($this->inicioAbierto()->kilometraje, 0, ',', '.').' km.'
                        : null),
            ]);
    }

    /** @return array<int, Step> */
    private function pasosDeRevision(): array
    {
        return collect(PreoperacionalMoto::REVISION)
            ->map(fn (array $definicion, string $grupo): Step => Step::make($definicion['nombre'])
                ->icon('heroicon-o-check-badge')
                ->schema(collect($definicion['puntos'])
                    ->map(fn (string $nombre, string $punto): Forms\Components\ToggleButtons => Forms\Components\ToggleButtons::make('revision.'.$grupo.'.'.$punto)
                        ->label($nombre)
                        ->boolean('Cumple', 'No cumple')
                        ->inline())
                    ->values()->all()))
            ->values()->all();
    }

    private function pasoDeEvidencias(): Step
    {
        return Step::make($this->esCierre() ? 'Fotos y firma' : 'Observaciones, fotos y firma')
            ->icon('heroicon-o-camera')
            ->schema([
                Forms\Components\Textarea::make('observaciones')->label('Observaciones / novedades')
                    ->rows(3)->maxLength(2000)
                    ->visible(! $this->esCierre()),
                Forms\Components\FileUpload::make('fotos')->label('Fotos (opcional)')
                    ->helperText($this->esCierre()
                        ? 'Hasta 4 fotos: el tablero con el kilometraje final.'
                        : 'Hasta 4 fotos: el tablero con el kilometraje y las novedades que encuentres.')
                    ->disk('s3')
                    ->directory(RegistroPreoperacional::carpetaDeFotos((string) auth()->user()->company_id))
                    ->fetchFileInformation(false)
                    ->multiple()
                    ->image()
                    ->acceptedFileTypes(RegistroPreoperacional::TIPOS_DE_FOTO)
                    ->imagePreviewHeight('100')
                    ->maxFiles(RegistroPreoperacional::MAX_FOTOS)
                    ->maxSize(5120)
                    ->panelLayout('grid'),
                Text::make(PreoperacionalMoto::DECLARACION),
                SignaturePad::make('firma')->label('Firma')->required(),
            ]);
    }
}
