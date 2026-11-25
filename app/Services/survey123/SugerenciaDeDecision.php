<?php

namespace App\Services\survey123;

use App\Enums\ConclusionAuditoria;
use App\Models\RevisionFotosIA;
use App\Models\SurveyRegistro;

/**
 * Sugiere la conclusión de la auditoría de un registro. La decide una regla con los hallazgos de la auditoría y los de la
 * revisión de la IA (errores: no se aprueba; solo alertas: se aprueba pidiendo correcciones; nada: se aprueba). La opinión
 * propia de la IA se muestra al lado como apoyo y no cambia la regla. Es solo una ayuda: quien audita decide.
 */
class SugerenciaDeDecision
{
    /** Motivos que se listan; el resto se resume en «y N más». */
    private const MOTIVOS_VISIBLES = 5;

    /** Reglas que se muestran como alerta pero no cuentan para la sugerencia: las fotos repetidas o parecidas. */
    public const REGLAS_INFORMATIVAS = ['fotos_repetidas', 'fotos_parecidas'];

    /**
     * @param  array<int, string>  $opcionesDisponibles  valores de conclusión que se pueden elegir ahora
     * @return array{conclusion: ConclusionAuditoria, motivos: array<int, string>, ia: array{conclusion: ConclusionAuditoria, razon: ?string}|null, coincide: bool|null, hay_revision_ia: bool}
     */
    public function sugerir(SurveyRegistro $registro, ?RevisionFotosIA $revision, array $opcionesDisponibles): array
    {
        $errores = [];
        $alertas = [];

        foreach ($registro->hallazgos ?? [] as $hallazgo) {
            if (in_array($hallazgo['regla'] ?? null, self::REGLAS_INFORMATIVAS, true)) {
                continue;
            }

            $mensaje = (string) ($hallazgo['mensaje'] ?? '');

            if (($hallazgo['severidad'] ?? null) === AuditoriaSurveyRegistro::ERROR) {
                $errores[] = $mensaje;
            } elseif (($hallazgo['severidad'] ?? null) === AuditoriaSurveyRegistro::ALERTA) {
                $alertas[] = $mensaje;
            }
        }

        $veredicto = NombresDeFotosRevision::enVeredicto($registro, (array) ($revision?->veredicto ?? []));

        foreach ($veredicto['hallazgos'] ?? [] as $hallazgo) {
            $detalle = 'Revisión de fotos: '.($hallazgo['detalle'] ?? '');

            match ($hallazgo['severidad'] ?? null) {
                'error' => $errores[] = $detalle,
                'alerta' => $alertas[] = $detalle,
                default => null,
            };
        }

        if ($errores === []) {
            $leidos = (array) ($veredicto['datos_leidos'] ?? []);

            foreach (['contrato_coincide' => 'el contrato', 'serie_coincide' => 'la serie del medidor', 'lectura_coincide' => 'la lectura del medidor', 'sonda_coincide' => 'la serie de la sonda', 'caps_coincide' => 'la serie del Caps', 'ivt_coincide' => 'el IVT (sus datos)'] as $campo => $dato) {
                if (($leidos[$campo] ?? null) === false) {
                    $errores[] = "Revisión de fotos: {$dato} que se lee en las fotos no coincide con lo reportado.";
                }
            }

            if (($veredicto['actividad_coherente'] ?? null) === false) {
                $errores[] = 'Revisión de fotos: lo que muestran las fotos no es coherente con la actividad reportada.';
            } elseif ($registro->suspension_ejecutada === true && ($veredicto['suspension_visible'] ?? null) === false) {
                $errores[] = 'Revisión de fotos: la suspensión se reportó como ejecutada y no se ve en ninguna foto.';
            }
        }

        if ($revision !== null && $revision->con_observaciones && $errores === [] && $alertas === []) {
            $alertas[] = 'Revisión de fotos: la revisión de las fotos señala observaciones.';
        }

        $conclusion = match (true) {
            $errores !== [] => ConclusionAuditoria::NoAprobada,
            $alertas !== [] => ConclusionAuditoria::AprobadaConCorrecciones,
            in_array(ConclusionAuditoria::AprobadaTrasCorreccion->value, $opcionesDisponibles, true) => ConclusionAuditoria::AprobadaTrasCorreccion,
            default => ConclusionAuditoria::Aprobada,
        };

        $motivos = array_values(array_unique([...$errores, ...$alertas]));
        $total = count($motivos);
        $motivos = array_slice($motivos, 0, self::MOTIVOS_VISIBLES);

        if ($total > self::MOTIVOS_VISIBLES) {
            $motivos[] = 'y '.($total - self::MOTIVOS_VISIBLES).' más.';
        }

        $ia = ConclusionAuditoria::tryFrom((string) ($veredicto['conclusion_sugerida'] ?? ''));

        return [
            'conclusion' => $conclusion,
            'motivos' => $motivos,
            'ia' => $ia === null ? null : ['conclusion' => $ia, 'razon' => $veredicto['razon_conclusion'] ?? null],
            'coincide' => $ia === null ? null : $this->categoria($ia) === $this->categoria($conclusion),
            'hay_revision_ia' => $revision !== null,
        ];
    }

    /** Las dos aprobaciones posteriores a una corrección cuentan como «se aprueba» al comparar con la IA. */
    private function categoria(ConclusionAuditoria $c): string
    {
        return $c === ConclusionAuditoria::AprobadaTrasCorreccion ? ConclusionAuditoria::Aprobada->value : $c->value;
    }
}
