<?php

namespace App\Services\survey123;

use App\Models\AjusteSincronizacion;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Deja rastro de por qué la sincronización automática no corre y avisa en pantalla cuando lleva demasiado sin sincronizar.
 * El programador manda la salida del comando a /dev/null, así que sin esto los motivos se perdían.
 */
class SaludDeSincronizacion
{
    public const SIN_CREDENCIALES = 'credenciales';

    public const EMPRESA_AMBIGUA = 'empresa';

    /** Cada cuánto se repite el aviso en el registro de la aplicación mientras siga el mismo motivo. */
    private const MINUTOS_ENTRE_AVISOS_EN_EL_REGISTRO = 60;

    /** @var array<string, string> */
    private const MOTIVOS = [
        self::SIN_CREDENCIALES => 'faltan el usuario o la contraseña de Survey123 en la configuración del servidor',
        self::EMPRESA_AMBIGUA => 'hay varias empresas y no se indicó cuál sincronizar (SURVEY123_EMPRESA_ID)',
    ];

    private const CLAVE = 'survey123:sincronizacion-omitida';

    /** Se llama cuando el programador se salta la sincronización por un motivo que hay que corregir. */
    public function registrarOmision(string $motivo): void
    {
        $actual = Cache::get(self::CLAVE);
        $desde = ($actual['motivo'] ?? null) === $motivo ? $actual['desde'] : now()->toIso8601String();

        Cache::forever(self::CLAVE, ['motivo' => $motivo, 'desde' => $desde, 'ultima' => now()->toIso8601String()]);

        if (Cache::add(self::CLAVE.":registro:{$motivo}", true, now()->addMinutes(self::MINUTOS_ENTRE_AVISOS_EN_EL_REGISTRO))) {
            Log::warning('Survey123: la sincronización automática se omitió porque '.(self::MOTIVOS[$motivo] ?? $motivo).'.', ['motivo' => $motivo, 'desde' => $desde]);
        }
    }

    /** Se llama cuando el programador ya puede sincronizar (o la sincronización automática está apagada a propósito). */
    public function limpiarOmision(): void
    {
        Cache::forget(self::CLAVE);
    }

    /** @return array{motivo: string, texto: string, desde: Carbon}|null */
    public function omision(): ?array
    {
        $actual = Cache::get(self::CLAVE);

        if ($actual === null) {
            return null;
        }

        return [
            'motivo' => $actual['motivo'],
            'texto' => self::MOTIVOS[$actual['motivo']] ?? $actual['motivo'],
            'desde' => Carbon::parse($actual['desde']),
        ];
    }

    /**
     * Mensaje de aviso para la pantalla de registros, o null si todo va bien: o la automática no está corriendo por un
     * motivo que hay que corregir, o la última sincronización terminó hace mucho más de lo que debería.
     */
    public function aviso(?string $companyId, ?EstadoSincronizacion $estados = null): ?string
    {
        $omision = $this->omision();

        if ($omision !== null) {
            return "La sincronización automática no está corriendo desde {$omision['desde']->diffForHumans()}: {$omision['texto']}. Avisa a soporte para corregirlo.";
        }

        if ($companyId === null || ! config('services.survey123.sincronizacion_automatica') || ! AjusteSincronizacion::automaticaActiva($companyId)) {
            return null;
        }

        $estados ??= app(EstadoSincronizacion::class);

        if ($estados->enCurso($companyId)) {
            return null;
        }

        $fin = $estados->estado($companyId)['fin'] ?? null;

        if ($fin === null) {
            return null;
        }

        $fin = Carbon::parse($fin);

        if ($fin->gt(now()->subMinutes($this->minutosDeAtraso()))) {
            return null;
        }

        return "Hace {$fin->diffForHumans(null, true)} que no se sincroniza y debería hacerse cada {$this->intervalo()} min. Si sigue así, avisa a soporte para revisar el proceso en segundo plano.";
    }

    /** Pasado este tiempo desde la última sincronización se considera que algo falla: 4 veces el intervalo, mínimo una hora. */
    public function minutosDeAtraso(): int
    {
        return max(60, 4 * $this->intervalo());
    }

    private function intervalo(): int
    {
        return max(5, (int) config('services.survey123.sincronizacion_cada_minutos'));
    }
}
