<?php

namespace App\Http\Controllers;

use App\Models\OrdenJob;
use App\Services\survey123\FachadaVerificada;
use App\Services\survey123\MapaDeUbicacion;
use App\Services\UbicacionDeLaOrden;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Entrega al técnico las imágenes con las que ubica el predio, solo a quien puede ver la orden:
 * - la foto de fachada (solo si la IA confirmó que es una fachada), en órdenes originadas en un registro de suspensión;
 * - el mapa del lugar, en cualquier orden con punto (el de la visita de Survey123 o el del contrato según el GIS).
 */
class OrdenReferenciaController extends Controller
{
    public function fachada(OrdenJob $orden, FachadaVerificada $fachada): StreamedResponse
    {
        abort_if($orden->survey_registro_id === null || $orden->surveyRegistro === null, 404);

        $this->autorizar($orden);

        $foto = $fachada->para($orden->surveyRegistro);

        abort_if($foto === null, 404);

        return $this->enviar($foto->ruta, $foto->nombre, $foto->content_type);
    }

    public function mapa(OrdenJob $orden, MapaDeUbicacion $mapa, UbicacionDeLaOrden $ubicacion): StreamedResponse
    {
        $this->autorizar($orden);

        $punto = $ubicacion->punto($orden);

        abort_if($punto === null, 404);

        $ruta = $mapa->rutaDelPunto($punto['mapa'], $punto['latitud'], $punto['longitud']);

        abort_if($ruta === null, 404);

        return $this->enviar($ruta, 'mapa.png', 'image/png');
    }

    private function autorizar(OrdenJob $orden): void
    {
        $usuario = auth()->user();

        abort_unless(
            $usuario->can('ordenes.ver') || ($usuario->personals_id !== null && $usuario->personals_id === $orden->personals_id),
            403,
        );
    }

    private function enviar(string $ruta, string $nombre, ?string $tipo): StreamedResponse
    {
        $disco = Storage::disk(config('services.survey123.disco_fotos'));

        abort_unless($disco->exists($ruta), 404);

        return $disco->response($ruta, basename($nombre), [
            'Content-Type' => in_array($tipo, ['image/jpeg', 'image/png', 'image/webp'], true) ? $tipo : 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }
}
