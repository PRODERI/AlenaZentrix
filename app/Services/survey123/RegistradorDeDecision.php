<?php

namespace App\Services\survey123;

use App\Enums\ConclusionAuditoria;
use App\Models\DecisionAuditoria;
use App\Models\SurveyRegistro;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Registra la decisión de quien revisa un registro como una ronda nueva del historial.
 * «Se aprueba tras la corrección» solo se puede después de haber pedido correcciones. Toda conclusión salvo pedir
 * correcciones cierra el registro; cambiarla después exige un comentario con el motivo.
 */
class RegistradorDeDecision
{
    public function __construct(private ControlDeCorrecciones $controlDeCorrecciones) {}

    /**
     * @param  array<int, array{regla?: string|null, mensaje: string}>  $correcciones  lo que se pidió corregir
     */
    public function registrar(SurveyRegistro $registro, ConclusionAuditoria $conclusion, array $correcciones, ?string $comentario, ?string $usuarioId): DecisionAuditoria
    {
        $correcciones = array_values(array_filter($correcciones, fn (array $c): bool => filled($c['mensaje'] ?? null)));

        $this->validar($registro, $conclusion, $correcciones, $comentario);

        return DB::transaction(function () use ($registro, $conclusion, $correcciones, $comentario, $usuarioId): DecisionAuditoria {
            $ultima = DecisionAuditoria::query()->where('survey_registro_id', $registro->id)->lockForUpdate()->max('ronda');
            $seguimiento = $this->seguimientoDeLaRondaAnterior($registro);

            // Con una decisión nueva, lo que el técnico envió antes ya quedó revisado.
            $registro->forceFill(['correccion_recibida_en' => null])->saveQuietly();

            return DecisionAuditoria::query()->create([
                'survey_registro_id' => $registro->id,
                'company_id' => $registro->company_id,
                'ronda' => ((int) $ultima) + 1,
                'conclusion' => $conclusion,
                'correcciones' => $conclusion === ConclusionAuditoria::AprobadaConCorrecciones ? $correcciones : null,
                'comentario' => filled($comentario) ? trim($comentario) : null,
                'user_id' => $usuarioId,
            ] + $seguimiento);
        });
    }

    /** Las conclusiones que se pueden elegir ahora para este registro. */
    public function opcionesPara(SurveyRegistro $registro): array
    {
        $opciones = ConclusionAuditoria::opciones();

        if (! $this->tieneCorreccionesPendientes($registro)) {
            unset($opciones[ConclusionAuditoria::AprobadaTrasCorreccion->value]);
        }

        return $opciones;
    }

    /** La última decisión pidió correcciones y todavía no se cerró con otra. */
    public function tieneCorreccionesPendientes(SurveyRegistro $registro): bool
    {
        return $this->conclusionVigente($registro) === ConclusionAuditoria::AprobadaConCorrecciones;
    }

    /** El registro ya tiene una decisión final: cambiarla exige explicar por qué. */
    public function estaCerrado(SurveyRegistro $registro): bool
    {
        return $this->conclusionVigente($registro)?->cierraElRegistro() ?? false;
    }

    /**
     * Si la ronda anterior pidió correcciones, deja constancia en la nueva de cuándo llegó el cambio del técnico y de
     * cuáles correcciones estaban resueltas al decidir; ese dato del registro se borra al registrar la decisión.
     *
     * @return array{correccion_recibida_en?: mixed, estado_correcciones?: array<int, array{mensaje: string, regla: ?string, resuelta: bool}>}
     */
    private function seguimientoDeLaRondaAnterior(SurveyRegistro $registro): array
    {
        $anterior = $this->controlDeCorrecciones->decisionVigente($registro);

        if ($anterior?->conclusion !== ConclusionAuditoria::AprobadaConCorrecciones) {
            return [];
        }

        return [
            'correccion_recibida_en' => $registro->newQueryWithoutScopes()->whereKey($registro->getKey())->value('correccion_recibida_en'),
            'estado_correcciones' => $this->controlDeCorrecciones->estadoDeCorrecciones($registro, $anterior),
        ];
    }

    private function conclusionVigente(SurveyRegistro $registro): ?ConclusionAuditoria
    {
        return DecisionAuditoria::query()
            ->where('survey_registro_id', $registro->id)
            ->orderByDesc('ronda')
            ->value('conclusion');
    }

    /** @param  array<int, array<string, mixed>>  $correcciones */
    private function validar(SurveyRegistro $registro, ConclusionAuditoria $conclusion, array $correcciones, ?string $comentario): void
    {
        $error = match (true) {
            $conclusion === ConclusionAuditoria::AprobadaConCorrecciones && $correcciones === [] => ['correcciones', 'Elige al menos una corrección para pedir.'],
            $conclusion === ConclusionAuditoria::AprobadaTrasCorreccion && ! $this->tieneCorreccionesPendientes($registro) => ['conclusion', 'Solo se puede aprobar tras la corrección cuando antes se pidieron correcciones.'],
            $conclusion === ConclusionAuditoria::NoAprobada && blank($comentario) => ['comentario', 'Escribe el motivo por el que no se aprueba.'],
            blank($comentario) && $this->estaCerrado($registro) => ['comentario', 'Escribe el motivo por el que cambias la decisión.'],
            mb_strlen((string) $comentario) > 1000 => ['comentario', 'El comentario no puede pasar de 1000 caracteres.'],
            default => null,
        };

        if ($error !== null) {
            throw ValidationException::withMessages([$error[0] => $error[1]]);
        }
    }
}
