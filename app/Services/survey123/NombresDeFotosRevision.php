<?php

namespace App\Services\survey123;

use App\Models\SurveyAdjunto;
use App\Models\SurveyRegistro;

/**
 * La revisión de fotos con IA numera las fotos en el orden en que se le enviaron («Foto 3 repite la Foto 1»), un número
 * que quien lee el informe no conoce. Esto cambia cada «Foto N» por el nombre de su campo («la foto «Medidor»»),
 * con el mapa número → adjunto que se guardó con el veredicto. Si no reconoce el número, deja el texto como está.
 */
class NombresDeFotosRevision
{
    /** @var array<int, string> número de foto => nombre que se muestra */
    private array $nombres = [];

    /**
     * @param  array<int|string, string>  $mapaDeFotos  número de foto => id del adjunto
     */
    public function __construct(SurveyRegistro $registro, array $mapaDeFotos)
    {
        $requisitos = app(RequisitosDeFotos::class);
        $adjuntos = $registro->adjuntos->keyBy('id');
        $porCampo = collect($mapaDeFotos)->map(fn (mixed $id): ?string => $adjuntos->get($id)?->campo)->filter();
        $vistasDelCampo = [];

        foreach ($mapaDeFotos as $numero => $id) {
            $adjunto = $adjuntos->get($id);

            if (! $adjunto instanceof SurveyAdjunto) {
                continue;
            }

            $nombre = $requisitos->etiqueta($adjunto->campo);

            if ($porCampo->filter(fn (string $campo): bool => $campo === $adjunto->campo)->count() > 1) {
                $vistasDelCampo[$adjunto->campo] = ($vistasDelCampo[$adjunto->campo] ?? 0) + 1;
                $nombre .= ' '.$vistasDelCampo[$adjunto->campo];
            }

            $this->nombres[(int) $numero] = $nombre;
        }
    }

    /**
     * El veredicto con el resumen y los hallazgos en palabras de quien audita.
     *
     * @param  array<string, mixed>  $veredicto
     * @return array<string, mixed>
     */
    public static function enVeredicto(SurveyRegistro $registro, array $veredicto): array
    {
        $nombres = new self($registro, (array) ($veredicto['mapa_de_fotos'] ?? []));

        if (isset($veredicto['resumen'])) {
            $veredicto['resumen'] = $nombres->legible((string) $veredicto['resumen']);
        }

        $veredicto['hallazgos'] = collect($veredicto['hallazgos'] ?? [])
            ->map(fn (array $h): array => ['detalle' => $nombres->legible((string) ($h['detalle'] ?? ''))] + $h)
            ->all();

        return $veredicto;
    }

    public function legible(string $texto): string
    {
        $texto = preg_replace_callback(
            '/\b(?:(las|Las)\s+)?([Ff])otos\s+(\d+)\s+y\s+(\d+)(?:\s*\([a-z0-9_]+\))?/u',
            function (array $m): string {
                if (! isset($this->nombres[(int) $m[3]], $this->nombres[(int) $m[4]])) {
                    return $m[0];
                }

                $articulo = $m[1] !== '' ? $m[1] : ($m[2] === 'F' ? 'Las' : 'las');

                return "{$articulo} fotos «{$this->nombres[(int) $m[3]]}» y «{$this->nombres[(int) $m[4]]}»";
            },
            $texto,
        );

        return preg_replace_callback(
            '/\b(?:(la|La)\s+)?([Ff])oto\s+(\d+)(?:\s*\([a-z0-9_]+\))?/u',
            function (array $m): string {
                if (! isset($this->nombres[(int) $m[3]])) {
                    return $m[0];
                }

                $articulo = $m[1] !== '' ? $m[1] : ($m[2] === 'F' ? 'La' : 'la');

                return "{$articulo} foto «{$this->nombres[(int) $m[3]]}»";
            },
            $texto,
        );
    }
}
