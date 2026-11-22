<?php

namespace App\Services\survey123;

use App\Enums\ConclusionAuditoria;
use App\Models\DecisionAuditoria;
use App\Models\SurveyRegistro;

/**
 * Seguimiento de las correcciones que se pidieron con «Se aprueba solicitando correcciones»: marca cuándo llegó un cambio
 * del técnico y dice cuáles de las correcciones pedidas ya no aparecen en los hallazgos actuales.
 */
class ControlDeCorrecciones
{
    /**
     * Se llama cuando la sincronización trae un cambio de un registro ya existente (datos editados o fotos nuevas).
     * Solo marca si la última decisión pidió correcciones.
     */
    public function registrarCambio(SurveyRegistro $registro): bool
    {
        $ultima = $this->decisionVigente($registro);

        if ($ultima?->conclusion !== ConclusionAuditoria::AprobadaConCorrecciones) {
            return false;
        }

        $registro->forceFill(['correccion_recibida_en' => now()])->saveQuietly();

        return true;
    }

    /**
     * Cada corrección pedida en la decisión, con si ya quedó resuelta: deja de aparecer entre los hallazgos actuales
     * (por regla; si la corrección no tiene regla, por el texto del hallazgo).
     *
     * @return array<int, array{mensaje: string, regla: ?string, resuelta: bool}>
     */
    public function estadoDeCorrecciones(SurveyRegistro $registro, DecisionAuditoria $decision): array
    {
        $actuales = collect($registro->hallazgos ?? []);

        return collect($decision->correcciones ?? [])->map(function (array $correccion) use ($actuales): array {
            $regla = $correccion['regla'] ?? null;
            $sigue = $actuales->contains(fn (array $h): bool => $regla !== null
                ? ($h['regla'] ?? null) === $regla
                : ($h['mensaje'] ?? null) === $correccion['mensaje']);

            return ['mensaje' => $correccion['mensaje'], 'regla' => $regla, 'resuelta' => ! $sigue];
        })->all();
    }

    /** La decisión vigente (la última ronda), si la hay. */
    public function decisionVigente(SurveyRegistro $registro): ?DecisionAuditoria
    {
        return DecisionAuditoria::query()->where('survey_registro_id', $registro->id)->orderByDesc('ronda')->first();
    }
}
