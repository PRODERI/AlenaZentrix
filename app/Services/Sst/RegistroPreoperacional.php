<?php

namespace App\Services\Sst;

use App\Jobs\AvisarNovedadesPreoperacionalJob;
use App\Models\PreoperacionalMoto;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Throwable;

/**
 * Guarda el preoperacional de motocicleta. Nombre, cédula y cargo/empresa salen del perfil del usuario (lo enviado solo
 * se usa si el perfil no tiene el dato) y la fecha es siempre la de hoy en Colombia.
 */
class RegistroPreoperacional
{
    /** Tamaño máximo del texto base64 de la firma (unos 750 KB de imagen). */
    public const MAX_FIRMA = 1_000_000;

    public const MAX_FOTOS = 4;

    /** Solo fotos que el navegador muestra sin ejecutar nada (un SVG podría traer código). */
    public const TIPOS_DE_FOTO = ['image/jpeg', 'image/png', 'image/webp'];

    /**
     * Datos de identificación que da el perfil; null en los que el perfil no tiene.
     *
     * @return array{nombre_completo: ?string, cedula: ?string, cargo_empresa: ?string}
     */
    public function datosDelPerfil(User $usuario): array
    {
        $personal = $usuario->personal;
        $nombre = trim(($personal->nombres ?? '').' '.($personal->apellidos ?? ''));
        $cargo = trim((string) ($personal->cargo ?? ''));
        $empresa = trim((string) ($usuario->company->nombre ?? ''));

        return [
            'nombre_completo' => $nombre !== '' ? $nombre : null,
            'cedula' => filled($personal?->numero_documento) ? (string) $personal->numero_documento : null,
            'cargo_empresa' => $cargo !== '' ? ($empresa !== '' ? $cargo.' / '.$empresa : $cargo) : null,
        ];
    }

    /** Carpeta del almacenamiento de evidencias donde van las fotos del preoperacional. */
    public static function carpetaDeFotos(string $companyId): string
    {
        return $companyId.'/sst/preoperacional/'.PreoperacionalMoto::hoy()->format('Y-m');
    }

    /** @param array<string, mixed> $datos */
    public function registrarInicio(User $usuario, array $datos): PreoperacionalMoto
    {
        abort_if(PreoperacionalMoto::inicioAbiertoDe($usuario) !== null, 403, 'Tienes una jornada abierta: envía su cierre antes de un nuevo inicio.');

        $datos = $this->conDatosDelPerfil($usuario, $datos);

        $validos = Validator::make($datos, [
            ...$this->reglasComunes($usuario),
            'placa' => ['required', 'string', 'max:10'],
            'kilometraje' => ['required', 'integer', 'min:0', 'max:9999999'],
            'revision' => ['nullable', 'array'],
            'observaciones' => ['nullable', 'string', 'max:2000'],
        ], [], $this->nombresDeCampos())->validate();

        $revision = PreoperacionalMoto::normalizarRevision((array) ($validos['revision'] ?? []));
        $conNovedades = collect($revision)->flatten()->contains(false);

        $preoperacional = PreoperacionalMoto::query()->create([
            'company_id' => $usuario->company_id,
            'user_id' => $usuario->id,
            'tipo' => PreoperacionalMoto::INICIO,
            'nombre_completo' => $validos['nombre_completo'],
            'cedula' => $validos['cedula'],
            'cargo_empresa' => $validos['cargo_empresa'],
            ...$this->fechaHoraYUbicacion($validos),
            'placa' => mb_strtoupper(trim($validos['placa'])),
            'kilometraje' => (int) $validos['kilometraje'],
            'revision' => $revision,
            'con_novedades' => $conNovedades,
            'observaciones' => $validos['observaciones'] ?? null,
            'fotos' => array_values($validos['fotos'] ?? []),
            'firma' => $validos['firma'],
        ]);

        if ($conNovedades) {
            $this->avisarNovedades($preoperacional);
        }

        return $preoperacional;
    }

    /**
     * Cierre de la jornada: se liga al inicio abierto más reciente del usuario y toma su placa.
     * Sin inicio abierto no se puede cerrar (403).
     *
     * @param  array<string, mixed>  $datos
     */
    public function registrarCierre(User $usuario, array $datos): PreoperacionalMoto
    {
        abort_if(PreoperacionalMoto::inicioAbiertoDe($usuario) === null, 403, 'No tienes un preoperacional de inicio abierto para cerrar.');

        $datos = $this->conDatosDelPerfil($usuario, $datos);

        // Se bloquea el inicio mientras se cierra: un doble envío no puede crear dos cierres para la misma jornada.
        return DB::transaction(function () use ($usuario, $datos): PreoperacionalMoto {
            $inicio = PreoperacionalMoto::query()->abiertos()
                ->where('user_id', $usuario->id)
                ->latest('created_at')
                ->lockForUpdate()
                ->first();

            abort_if($inicio === null, 403, 'No tienes un preoperacional de inicio abierto para cerrar.');

            $validos = Validator::make($datos, [
                ...$this->reglasComunes($usuario),
                'kilometraje' => ['required', 'integer', 'min:'.$inicio->kilometraje, 'max:9999999'],
            ], [
                'kilometraje.min' => 'El kilometraje final no puede ser menor al inicial ('.number_format($inicio->kilometraje, 0, ',', '.').' km).',
            ], $this->nombresDeCampos())->validate();

            return PreoperacionalMoto::query()->create([
                'company_id' => $usuario->company_id,
                'user_id' => $usuario->id,
                'inicio_id' => $inicio->id,
                'tipo' => PreoperacionalMoto::CIERRE,
                'nombre_completo' => $validos['nombre_completo'],
                'cedula' => $validos['cedula'],
                'cargo_empresa' => $validos['cargo_empresa'],
                ...$this->fechaHoraYUbicacion($validos),
                'placa' => $inicio->placa,
                'kilometraje' => (int) $validos['kilometraje'],
                'km_recorridos' => (int) $validos['kilometraje'] - $inicio->kilometraje,
                'revision' => null,
                'con_novedades' => false,
                'fotos' => array_values($validos['fotos'] ?? []),
                'firma' => $validos['firma'],
            ]);
        });
    }

    /**
     * Reemplaza lo enviado por lo que tiene el perfil; lo enviado solo queda en los datos que el perfil no tiene.
     *
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    private function conDatosDelPerfil(User $usuario, array $datos): array
    {
        foreach ($this->datosDelPerfil($usuario) as $campo => $valor) {
            if ($valor !== null) {
                $datos[$campo] = $valor;
            }
        }

        return $datos;
    }

    /** @return array<string, array<int, mixed>> */
    private function reglasComunes(User $usuario): array
    {
        $carpeta = $usuario->company_id.'/sst/preoperacional/';

        return [
            'nombre_completo' => ['required', 'string', 'max:255'],
            'cedula' => ['required', 'string', 'max:30'],
            'cargo_empresa' => ['required', 'string', 'max:255'],
            'fotos' => ['nullable', 'array', 'max:'.self::MAX_FOTOS],
            'fotos.*' => ['string', 'max:255', 'starts_with:'.$carpeta, 'not_regex:/\.\./'],
            'firma' => ['required', 'string', 'max:'.self::MAX_FIRMA, $this->reglaDeFirma()],
            'latitud' => ['nullable', 'required_with:longitud', 'numeric', 'between:-90,90'],
            'longitud' => ['nullable', 'required_with:latitud', 'numeric', 'between:-180,180'],
        ];
    }

    /**
     * Fecha y hora del servidor en Colombia (nunca las enviadas) y las coordenadas que dio el celular, si las dio.
     *
     * @param  array<string, mixed>  $validos
     * @return array{fecha: string, hora: string, latitud: ?float, longitud: ?float}
     */
    private function fechaHoraYUbicacion(array $validos): array
    {
        $ahora = now(PreoperacionalMoto::ZONA_HORARIA);
        $conUbicacion = filled($validos['latitud'] ?? null) && filled($validos['longitud'] ?? null);

        return [
            'fecha' => $ahora->toDateString(),
            'hora' => $ahora->format('H:i:s'),
            'latitud' => $conUbicacion ? round((float) $validos['latitud'], 7) : null,
            'longitud' => $conUbicacion ? round((float) $validos['longitud'], 7) : null,
        ];
    }

    /** La firma debe ser una imagen PNG o JPEG en base64 (data URL) que de verdad se pueda leer como imagen. */
    private function reglaDeFirma(): Closure
    {
        return function (string $atributo, mixed $valor, Closure $falla): void {
            if (! is_string($valor) || preg_match('#^data:image/(png|jpeg);base64,([A-Za-z0-9+/]+={0,2})$#', $valor, $partes) !== 1) {
                $falla('La firma debe ser una imagen PNG o JPEG.');

                return;
            }

            $binario = base64_decode($partes[2], true);
            $info = $binario !== false ? @getimagesizefromstring($binario) : false;
            $esperado = $partes[1] === 'png' ? IMAGETYPE_PNG : IMAGETYPE_JPEG;

            if ($info === false || $info[2] !== $esperado) {
                $falla('La firma debe ser una imagen PNG o JPEG.');
            }
        };
    }

    /** @return array<string, string> */
    private function nombresDeCampos(): array
    {
        return [
            'nombre_completo' => 'nombre completo',
            'cedula' => 'cédula',
            'cargo_empresa' => 'cargo / empresa',
            'placa' => 'placa de la motocicleta',
            'latitud' => 'latitud',
            'longitud' => 'longitud',
            'kilometraje' => 'kilometraje',
            'firma' => 'firma',
            'fotos' => 'fotos',
        ];
    }

    /** Encola el aviso por correo. Si no se puede encolar, queda en el log y el envío del técnico sigue. */
    private function avisarNovedades(PreoperacionalMoto $preoperacional): void
    {
        try {
            AvisarNovedadesPreoperacionalJob::dispatch($preoperacional->id, $preoperacional->company_id);
        } catch (Throwable $e) {
            Log::error('No se pudo encolar el aviso del preoperacional con novedades.', [
                'preoperacional' => $preoperacional->id,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
