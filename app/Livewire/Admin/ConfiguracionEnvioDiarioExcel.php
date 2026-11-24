<?php

namespace App\Livewire\Admin;

use App\Models\AjusteEnvioExcel;
use App\Models\EnvioExcel;
use App\Services\survey123\EnvioDiarioDeExcel;
use App\Services\TenantService;
use Closure;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Livewire\WithPagination;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Pestaña de Configuración del envío diario del Excel por correo: hora, días, destinatarios, asunto y mensaje.
 */
class ConfiguracionEnvioDiarioExcel extends Component
{
    use WithPagination;

    /** Envíos por página en «Últimos envíos». */
    public const ENVIOS_POR_PAGINA = 10;

    public const DIAS = [1 => 'Lunes', 2 => 'Martes', 3 => 'Miércoles', 4 => 'Jueves', 5 => 'Viernes', 6 => 'Sábado', 7 => 'Domingo'];

    public bool $activo = false;

    public string $hora = '18:00';

    /** @var array<int, string> números ISO de los días (1 = lunes ... 7 = domingo) */
    public array $dias = [];

    public string $registrosAEnviar = AjusteEnvioExcel::TODAS;

    public string $destinatarios = '';

    public string $asunto = '';

    public string $mensaje = '';

    public ?string $envioAbierto = null;

    public ?string $envioAReenviar = null;

    public string $reenvioDestinatarios = '';

    public string $manualDesde = '';

    public string $manualHasta = '';

    public string $manualDestinatarios = '';

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('admin.configuracion'), 403);

        $ajuste = AjusteEnvioExcel::de($this->empresaId());

        $this->activo = $ajuste->activo;
        $this->hora = $ajuste->hora;
        $this->dias = array_map('strval', $ajuste->dias ?? []);
        $this->registrosAEnviar = $ajuste->registros_a_enviar ?? AjusteEnvioExcel::TODAS;
        $this->destinatarios = $ajuste->destinatarios;
        $this->asunto = $ajuste->asunto;
        $this->mensaje = $ajuste->mensaje;
        $this->manualDestinatarios = $ajuste->destinatarios;
        $this->manualHasta = now()->format('Y-m-d\TH:i');
        $this->manualDesde = now()->subDay()->format('Y-m-d\TH:i');
    }

    /** @return array<string, array<int, mixed>> */
    protected function rules(): array
    {
        return [
            'activo' => ['boolean'],
            'hora' => ['required', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'dias' => [$this->activo ? 'required' : 'nullable', 'array'],
            'dias.*' => ['in:1,2,3,4,5,6,7'],
            'registrosAEnviar' => ['required', Rule::in(array_keys(AjusteEnvioExcel::REGISTROS_A_ENVIAR))],
            'destinatarios' => [$this->activo ? 'required' : 'nullable', 'string', 'max:2000', $this->reglaDeCorreos()],
            'asunto' => ['required', 'string', 'max:150'],
            'mensaje' => ['required', 'string', 'max:2000'],
        ];
    }

    /** @return array<string, string> */
    protected function messages(): array
    {
        return [
            'hora.regex' => 'Escribe la hora con el formato 18:00.',
            'dias.required' => 'Elige al menos un día.',
            'destinatarios.required' => 'Escribe al menos un correo.',
            'asunto.required' => 'Escribe el asunto del correo.',
            'mensaje.required' => 'Escribe el mensaje del correo.',
        ];
    }

    public function guardar(): void
    {
        abort_unless(auth()->user()?->can('admin.configuracion'), 403);

        $empresa = $this->empresaId();

        if ($empresa === null) {
            Flux::toast(text: 'Tu usuario no tiene una empresa asignada.', variant: 'danger');

            return;
        }

        $this->validate();

        $anterior = AjusteEnvioExcel::query()->where('company_id', $empresa)->first();

        // El primer correo trae lo que llegue desde que se enciende el envío; si se apaga, al encenderlo de nuevo se empieza otra vez.
        $activoDesde = match (true) {
            ! $this->activo => null,
            $anterior?->activo && $anterior->activo_desde !== null => $anterior->activo_desde,
            default => now(),
        };

        AjusteEnvioExcel::query()->updateOrCreate(['company_id' => $empresa], $this->datos() + ['activo_desde' => $activoDesde]);

        $this->destinatarios = implode("\n", $this->ajusteDeLaPantalla()->correos());

        Flux::toast(text: 'Configuración guardada.', variant: 'success');
    }

    /** Envía el Excel solo al correo de quien está en sesión, con lo que hay en pantalla (guardado o no) y lo que llevaría el próximo envío. */
    public function enviarPrueba(EnvioDiarioDeExcel $envios): void
    {
        abort_unless(auth()->user()?->can('admin.configuracion'), 403);

        $empresa = $this->empresaId();
        $correo = auth()->user()->email;

        if ($empresa === null || blank($correo)) {
            Flux::toast(text: 'No hay un correo al cual enviar la prueba.', variant: 'danger');

            return;
        }

        $this->validateOnly('asunto');
        $this->validateOnly('mensaje');

        $prueba = $this->ajusteDeLaPantalla();
        $prueba->activo_desde = AjusteEnvioExcel::de($empresa)->activo_desde;

        $envio = $envios->enviar($prueba, EnvioExcel::PRUEBA, [$correo]);

        $envio->estado === EnvioExcel::ENVIADO
            ? Flux::toast(text: "Prueba enviada a {$correo} con {$envio->registros} registro(s) nuevos.", variant: 'success')
            : Flux::toast(heading: 'No se pudo enviar la prueba', text: (string) $envio->error, variant: 'danger');
    }

    /** Descarga la copia del Excel que se envió. */
    public function descargar(string $id): StreamedResponse
    {
        abort_unless(auth()->user()?->can('admin.configuracion'), 403);

        $envio = $this->envioDeLaEmpresa($id);

        abort_unless($envio->tieneCopia(), 404);

        return Storage::disk(EnvioDiarioDeExcel::disco())->download($envio->archivo_ruta, $envio->archivo_nombre);
    }

    /** Abre la ventana con el mensaje tal como se envió. */
    public function verMensaje(string $id): void
    {
        abort_unless(auth()->user()?->can('admin.configuracion'), 403);

        $this->envioAbierto = $this->envioDeLaEmpresa($id)->id;
        Flux::modal('ver-mensaje')->show();
    }

    /** Abre la ventana para repetir un envío, con los mismos destinatarios para cambiarlos si hace falta. */
    public function prepararReenvio(string $id): void
    {
        abort_unless(auth()->user()?->can('admin.configuracion'), 403);

        $envio = $this->envioDeLaEmpresa($id);

        $this->envioAReenviar = $envio->id;
        $this->reenvioDestinatarios = implode("\n", $envio->destinatarios);
        $this->resetErrorBag();
        Flux::modal('reenviar-excel')->show();
    }

    /** Repite el período de un envío anterior; manda el mismo archivo si su copia sigue guardada. No mueve el corte del próximo envío automático. */
    public function reenviar(EnvioDiarioDeExcel $envios): void
    {
        abort_unless(auth()->user()?->can('admin.configuracion'), 403);

        $this->validate(['reenvioDestinatarios' => ['required', 'string', 'max:2000', $this->reglaDeCorreos()]], [], ['reenvioDestinatarios' => 'destinatarios']);

        $original = $this->envioDeLaEmpresa((string) $this->envioAReenviar);
        $correos = (new AjusteEnvioExcel(['destinatarios' => $this->reenvioDestinatarios]))->correos();

        $envio = $envios->enviar(AjusteEnvioExcel::de($this->empresaId()), EnvioExcel::REENVIO, $correos, reenvioDe: $original);

        Flux::modal('reenviar-excel')->close();
        $this->avisarEnvio($envio);
    }

    /** Envía el Excel de un período a elección (por el momento en que llegaron los registros), sin mover el corte del envío automático. */
    public function enviarManual(EnvioDiarioDeExcel $envios): void
    {
        abort_unless(auth()->user()?->can('admin.configuracion'), 403);

        $this->validate([
            'manualDesde' => ['required', 'date'],
            'manualHasta' => ['required', 'date', 'after:manualDesde'],
            'manualDestinatarios' => ['required', 'string', 'max:2000', $this->reglaDeCorreos()],
        ], [
            'manualDesde.required' => 'Elige desde cuándo.',
            'manualHasta.required' => 'Elige hasta cuándo.',
            'manualHasta.after' => 'La fecha final debe ser posterior a la inicial.',
            'manualDestinatarios.required' => 'Escribe al menos un correo.',
        ]);

        $zona = config('app.timezone');
        $desde = Carbon::parse($this->manualDesde, $zona);
        $hasta = Carbon::parse($this->manualHasta, $zona);

        if ($hasta->isFuture()) {
            $hasta = now();
        }

        if ($desde->diffInDays($hasta) > 31) {
            $this->addError('manualHasta', 'El período no puede pasar de 31 días.');

            return;
        }

        $correos = (new AjusteEnvioExcel(['destinatarios' => $this->manualDestinatarios]))->correos();

        $envio = $envios->enviar(AjusteEnvioExcel::de($this->empresaId()), EnvioExcel::MANUAL, $correos, desde: $desde, hasta: $hasta);

        $this->avisarEnvio($envio);
    }

    public function render(): View
    {
        $empresa = $this->empresaId();

        return view('livewire.admin.configuracion-envio-diario-excel', [
            // No se llama «dias»: Livewire ya entrega a la vista la propiedad pública $dias (los días elegidos) y la pisaría.
            'nombresDeDias' => self::DIAS,
            'envios' => EnvioExcel::query()->where('company_id', $empresa ?? '')->latest()->paginate(self::ENVIOS_POR_PAGINA, pageName: 'envios'),
            'envioParaVer' => $this->envioAbierto === null || $empresa === null ? null : EnvioExcel::query()->where('company_id', $empresa)->find($this->envioAbierto),
            'origenes' => EnvioExcel::ORIGENES,
            'opcionesDeRegistros' => AjusteEnvioExcel::REGISTROS_A_ENVIAR,
        ]);
    }

    private function envioDeLaEmpresa(string $id): EnvioExcel
    {
        return EnvioExcel::query()->where('company_id', $this->empresaId())->findOrFail($id);
    }

    private function avisarEnvio(EnvioExcel $envio): void
    {
        $envio->estado === EnvioExcel::ENVIADO
            ? Flux::toast(text: $envio->registros > 0 ? "Enviado con el Excel de {$envio->registros} registro(s)." : 'Enviado, pero en ese período no hay registros: el correo no lleva Excel.', variant: $envio->registros > 0 ? 'success' : 'warning')
            : Flux::toast(heading: 'No se pudo enviar', text: (string) $envio->error, variant: 'danger');
    }

    private function reglaDeCorreos(): Closure
    {
        return function (string $atributo, mixed $valor, Closure $fallo): void {
            $correos = (new AjusteEnvioExcel(['destinatarios' => (string) $valor]))->correos();

            if (count($correos) > 10) {
                $fallo('Máximo 10 correos.');
            }

            foreach ($correos as $correo) {
                if (filter_var($correo, FILTER_VALIDATE_EMAIL) === false) {
                    $fallo("«{$correo}» no es un correo válido.");

                    return;
                }
            }
        };
    }

    /** @return array<string, mixed> */
    private function datos(): array
    {
        return [
            'activo' => $this->activo,
            'hora' => $this->hora,
            'dias' => collect($this->dias)->map(fn ($d): int => (int) $d)->unique()->sort()->values()->all(),
            'registros_a_enviar' => $this->registrosAEnviar,
            'destinatarios' => implode("\n", $this->ajusteDeLaPantalla()->correos()),
            'asunto' => trim($this->asunto),
            'mensaje' => trim($this->mensaje),
        ];
    }

    private function ajusteDeLaPantalla(): AjusteEnvioExcel
    {
        return new AjusteEnvioExcel([
            'company_id' => $this->empresaId(),
            'activo' => $this->activo,
            'hora' => $this->hora,
            'dias' => array_map('intval', $this->dias),
            'registros_a_enviar' => $this->registrosAEnviar,
            'destinatarios' => $this->destinatarios,
            'asunto' => trim($this->asunto),
            'mensaje' => trim($this->mensaje),
        ]);
    }

    private function empresaId(): ?string
    {
        return app(TenantService::class)->id() ?? auth()->user()?->company_id;
    }
}
