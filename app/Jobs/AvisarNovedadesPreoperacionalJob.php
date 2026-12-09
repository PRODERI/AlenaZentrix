<?php

namespace App\Jobs;

use App\Mail\PreoperacionalConNovedades;
use App\Models\CorreoAlerta;
use App\Models\PreoperacionalMoto;
use App\Models\Scopes\CompanyScope;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Avisa por correo a los correos de alerta activos de la empresa que un preoperacional de inicio tiene puntos No cumple.
 * En la cola no hay empresa en sesión, así que todo se filtra por la empresa recibida.
 */
class AvisarNovedadesPreoperacionalJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $preoperacionalId, public string $companyId) {}

    public function handle(): void
    {
        $preoperacional = PreoperacionalMoto::query()->withoutGlobalScope(CompanyScope::class)
            ->where('company_id', $this->companyId)
            ->find($this->preoperacionalId);

        if ($preoperacional === null) {
            return;
        }

        $correos = CorreoAlerta::query()->withoutGlobalScope(CompanyScope::class)
            ->where('company_id', $this->companyId)
            ->where('activo', true)
            ->pluck('email');

        foreach ($correos as $email) {
            try {
                Mail::to($email)->send(new PreoperacionalConNovedades($preoperacional));
            } catch (Throwable $e) {
                Log::error('No se pudo enviar el aviso del preoperacional con novedades.', [
                    'preoperacional' => $preoperacional->id,
                    'email' => $email,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }
}
