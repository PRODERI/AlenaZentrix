<?php

namespace App\Http\Middleware;

use App\Models\AjusteModulos;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cierra el paso a un módulo que la empresa del usuario tiene desactivado en Configuración (uso: modulo:revision-medidores).
 */
class ModuloActivo
{
    public function handle(Request $request, Closure $next, string $modulo): Response
    {
        abort_unless(AjusteModulos::activo($modulo), 404);

        return $next($request);
    }
}
