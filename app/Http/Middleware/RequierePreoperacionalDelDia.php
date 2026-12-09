<?php

namespace App\Http\Middleware;

use App\Models\AjusteModulos;
use App\Models\PreoperacionalMoto;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Quien llena el preoperacional (sst.preoperacional) y no administra órdenes (ordenes.ver) no puede usar sus órdenes
 * hasta enviar el preoperacional de inicio de hoy. No aplica al superadmin ni si la empresa tiene el módulo SST apagado.
 */
class RequierePreoperacionalDelDia
{
    public const MENSAJE = 'Antes de usar tus órdenes debes enviar el preoperacional de la motocicleta de hoy.';

    public function handle(Request $request, Closure $next): Response
    {
        $usuario = $request->user();

        if ($usuario === null
            || $usuario->is_superadmin
            || ! AjusteModulos::activo(AjusteModulos::SST_PREOPERACIONAL)
            || ! $usuario->can('sst.preoperacional')
            || $usuario->can('ordenes.ver')
            || PreoperacionalMoto::inicioHoy($usuario)) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            return response()->json(['message' => self::MENSAJE, 'preoperacional_url' => route('sst.preoperacional.inicio')], 423);
        }

        return redirect()->route('sst.preoperacional.inicio')->with('aviso_preoperacional', self::MENSAJE);
    }
}
