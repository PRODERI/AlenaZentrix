<?php

namespace App\Services\survey123;

use App\Models\SurveyAdjunto;
use App\Models\SurveyRegistro;
use Illuminate\Support\Collection;

/**
 * Check de cada dato y de cada tipo de foto del PDF de la auditoría: «ok», «error», «alerta» o «na» (no aplica o sin auditar).
 *
 * Sale de los hallazgos guardados, así que respeta la gravedad que cada empresa configuró. Los hallazgos de fotos que no
 * apuntan a un campo (repetidas, parecidas, reutilizadas en otra visita y los de la revisión con IA) marcan las fotos que
 * nombran: por su etiqueta («Medidor»), por el nombre del archivo o por la OT de la otra visita.
 */
class ChecksDelInforme
{
    public const OK = 'ok';

    public const NO_APLICA = 'na';

    /**
     * @param  Collection<string, Collection<int, SurveyAdjunto>>  $gruposDeFotos  campo => adjuntos, con `visitas_donde_se_uso`
     * @param  array<int, array{severidad: string, detalle: string}>  $deLaRevision
     */
    public function __construct(
        private readonly SurveyRegistro $registro,
        private readonly Collection $gruposDeFotos,
        private readonly array $deLaRevision = [],
    ) {}

    /** Check de un dato del formulario según los hallazgos que apuntan a su campo. */
    public function dato(string $campo): string
    {
        if ($this->registro->auditado_en === null) {
            return self::NO_APLICA;
        }

        return $this->peor(collect($this->registro->hallazgos ?? [])->where('campo', $campo));
    }

    /** @return array<int, array{etiqueta: string, cantidad: int, estado: string}> */
    public function fotos(): array
    {
        $requisitos = collect(app(RequisitosDeFotos::class)->evaluar($this->registro)['requisitos'])->keyBy('campo');
        $orden = array_flip(RequisitosDeFotos::ORDEN);

        return $requisitos->keys()
            ->merge($this->gruposDeFotos->keys()->filter(fn (string $campo): bool => isset($orden[$campo])))
            ->unique()
            ->sortBy(fn (string $campo): int => $orden[$campo] ?? count($orden))
            ->map(function (string $campo) use ($requisitos): array {
                $cantidad = $this->gruposDeFotos->get($campo, collect())->count();
                $aplica = $cantidad > 0 || ($requisitos[$campo]['aplica'] ?? false);

                return [
                    'etiqueta' => app(RequisitosDeFotos::class)->etiqueta($campo),
                    'cantidad' => $cantidad,
                    'estado' => $aplica ? $this->estadoDeFoto($campo) : self::NO_APLICA,
                ];
            })
            ->values()->all();
    }

    private function estadoDeFoto(string $campo): string
    {
        if ($this->registro->auditado_en === null) {
            return self::NO_APLICA;
        }

        $etiqueta = app(RequisitosDeFotos::class)->etiqueta($campo);
        $adjuntos = $this->gruposDeFotos->get($campo, collect());
        $hallazgos = collect($this->registro->hallazgos ?? []);

        $deLaAuditoria = $hallazgos->filter(fn (array $h): bool => ($h['campo'] ?? null) === $campo
            || (($h['campo'] ?? null) === 'fotos' && $this->nombraLaFoto((string) ($h['mensaje'] ?? ''), $etiqueta, $adjuntos)));

        $deLaRevision = collect($this->deLaRevision)
            ->filter(fn (array $h): bool => preg_match('/«'.preg_quote($etiqueta, '/').'(?: \d+)?»/u', $h['detalle']) === 1);

        return $this->peor($deLaAuditoria->concat($deLaRevision));
    }

    /** @param  Collection<int, SurveyAdjunto>  $adjuntos */
    private function nombraLaFoto(string $mensaje, string $etiqueta, Collection $adjuntos): bool
    {
        return str_contains($mensaje, $etiqueta) || $adjuntos->contains(fn (SurveyAdjunto $a): bool => (filled($a->nombre) && str_contains($mensaje, (string) $a->nombre))
            || collect($a->visitas_donde_se_uso ?? [])->contains(fn (SurveyRegistro $v): bool => filled($v->orden_trabajo) && str_contains($mensaje, "OT {$v->orden_trabajo}")));
    }

    /** @param  Collection<int, array<string, mixed>>  $hallazgos */
    private function peor(Collection $hallazgos): string
    {
        return match (true) {
            $hallazgos->contains(fn (array $h): bool => ($h['severidad'] ?? null) === AuditoriaSurveyRegistro::ERROR) => AuditoriaSurveyRegistro::ERROR,
            $hallazgos->isNotEmpty() => AuditoriaSurveyRegistro::ALERTA,
            default => self::OK,
        };
    }
}
