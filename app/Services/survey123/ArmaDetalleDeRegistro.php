<?php

namespace App\Services\survey123;

use App\Models\SurveyAdjunto;
use App\Models\SurveyRegistro;
use Illuminate\Support\Collection;

/**
 * Lógica compartida entre el detalle de un registro de suspensión y su PDF: fotos agrupadas, lista de verificación
 * y distancia al punto del contrato.
 */
trait ArmaDetalleDeRegistro
{
    private const ORDEN_DE_FOTOS = RequisitosDeFotos::ORDEN;

    /**
     * A qué distancia en línea recta de la visita está el punto del contrato según el GIS, si ya lo tenemos guardado.
     * `ruta` abre «Cómo llegar» de Google Maps con la ubicación del técnico de origen y el punto del contrato de destino.
     *
     * @return array{distancia: string, lejos: bool, ruta: string}|null
     */
    private function distanciaAlContrato(SurveyRegistro $registro): ?array
    {
        if ($registro->latitud === null || $registro->longitud === null) {
            return null;
        }

        $punto = app(UbicacionDelContrato::class)->registrada($registro->company_id, (string) $registro->contrato);

        if ($punto === null || ! $punto->encontrada) {
            return null;
        }

        $metros = Geografia::distanciaMetros((float) $registro->latitud, (float) $registro->longitud, $punto->latitud, $punto->longitud);

        return [
            'distancia' => Geografia::legible($metros),
            'lejos' => $metros > (float) config('survey_auditoria.parametros.distancia_contrato_max_m'),
            'ruta' => 'https://www.google.com/maps/dir/?'.http_build_query([
                'api' => 1,
                'origin' => "{$registro->latitud},{$registro->longitud}",
                'destination' => "{$punto->latitud},{$punto->longitud}",
                'travelmode' => 'walking',
            ]),
        ];
    }

    /** @return array<int, array{campo: string, etiqueta: string, requeridas: int, subidas: int, completa: bool, aplica: bool, mensaje: string}> */
    private function listaDeVerificacion(SurveyRegistro $registro): array
    {
        return app(RequisitosDeFotos::class)->evaluar($registro)['requisitos'];
    }

    /**
     * Fotos agrupadas por tipo, marcando las repetidas dentro del registro y las usadas en otras visitas.
     *
     * @return Collection<string, Collection<int, SurveyAdjunto>>
     */
    private function gruposDeFotos(SurveyRegistro $registro): Collection
    {
        $repetidasAqui = $registro->adjuntos->whereNotNull('hash')->groupBy('hash')->filter(fn ($g) => $g->count() > 1)->keys();

        $usadasEnOtros = SurveyAdjunto::query()
            ->with('registro:id,orden_trabajo,object_id')
            ->whereIn('hash', $registro->adjuntos->pluck('hash')->filter())
            ->where('survey_registro_id', '!=', $registro->id)
            ->get()
            ->groupBy('hash')
            ->map(fn (Collection $adjuntos): Collection => $adjuntos
                ->pluck('registro')
                ->filter()
                ->unique('id')
                ->values());

        return $registro->adjuntos
            ->sortBy('attachment_id')
            ->each(function (SurveyAdjunto $a) use ($repetidasAqui, $usadasEnOtros): void {
                $a->setAttribute('repetida_aqui', $repetidasAqui->contains($a->hash));
                $a->setAttribute('visitas_donde_se_uso', $usadasEnOtros->get($a->hash, collect()));
            })
            ->groupBy(fn (SurveyAdjunto $a): string => $a->campo ?? 'otros')
            ->sortBy(function ($grupo, string $campo): int {
                $posicion = array_search($campo, self::ORDEN_DE_FOTOS, true);

                return $posicion === false ? count(self::ORDEN_DE_FOTOS) : $posicion;
            });
    }

    public function etiquetaFoto(string $campo): string
    {
        return app(RequisitosDeFotos::class)->etiqueta($campo);
    }
}
