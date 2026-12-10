<?php

namespace App\Services\survey123;

use App\Models\CambioContratistaTecnico;
use App\Models\Contratista;
use App\Models\SurveyRegistro;
use App\Models\TecnicoSurvey;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Enlaza cada registro de Survey123 con su técnico del catálogo y guarda en el registro la contratista que tenía
 * el técnico en ese momento, para medir el rendimiento por contratista sin que un cambio posterior lo altere.
 */
class CatalogoDeTecnicos
{
    /** Crea el técnico la primera vez que aparece su nombre y le pone al registro el técnico y su contratista. */
    public function enlazar(SurveyRegistro $registro): void
    {
        $nombre = trim((string) $registro->tecnico);

        if ($nombre === '' || $registro->company_id === null) {
            if ($registro->tecnico_survey_id !== null) {
                $registro->forceFill(['tecnico_survey_id' => null])->saveQuietly();
            }

            return;
        }

        $tecnico = TecnicoSurvey::query()->withoutGlobalScopes()
            ->firstOrCreate(['company_id' => $registro->company_id, 'nombre' => $nombre]);

        $cambios = [];

        if ($registro->tecnico_survey_id !== $tecnico->id) {
            $cambios['tecnico_survey_id'] = $tecnico->id;
            $cambios['contratista_id'] = $tecnico->contratista_id;
        } elseif ($registro->contratista_id === null && $tecnico->contratista_id !== null) {
            $cambios['contratista_id'] = $tecnico->contratista_id;
        }

        if ($cambios !== []) {
            $registro->forceFill($cambios)->saveQuietly();
        }
    }

    /**
     * Asigna o cambia la contratista del técnico. Los registros que aún no tenían contratista quedan con la nueva;
     * los que ya tenían una solo se cambian si es una corrección (la anterior estaba mal), para no mover el historial.
     */
    public function asignarContratista(TecnicoSurvey $tecnico, Contratista $contratista, ?User $usuario, bool $corregirAnteriores = false): CambioContratistaTecnico
    {
        return DB::transaction(function () use ($tecnico, $contratista, $usuario, $corregirAnteriores): CambioContratistaTecnico {
            $anterior = $tecnico->contratista_id;

            $tecnico->update(['contratista_id' => $contratista->id]);

            $registros = SurveyRegistro::query()->withoutGlobalScopes()->where('tecnico_survey_id', $tecnico->id)
                ->when(! $corregirAnteriores, fn ($q) => $q->whereNull('contratista_id'))
                ->when($corregirAnteriores, fn ($q) => $q->where(fn ($q) => $q->whereNull('contratista_id')->orWhere('contratista_id', '!=', $contratista->id)));

            $actualizados = $registros->update(['contratista_id' => $contratista->id]);

            return CambioContratistaTecnico::query()->create([
                'tecnico_survey_id' => $tecnico->id,
                'contratista_anterior_id' => $anterior,
                'contratista_nueva_id' => $contratista->id,
                'corrigio_anteriores' => $corregirAnteriores,
                'registros_actualizados' => $actualizados,
                'user_id' => $usuario?->id,
            ]);
        });
    }
}
