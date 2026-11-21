<?php

namespace App\Services\survey123;

use App\Models\SurveyRegistro;
use App\Models\SurveyRegistroDescartado;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Elimina registros de Survey123 con sus fotos y revisiones de IA. Deja solo el identificador de origen
 * para que la sincronización no los traiga otra vez. No borra registros con una orden de trabajo vinculada.
 */
class EliminadorDeRegistros
{
    /**
     * @param  Collection<int, SurveyRegistro>  $registros
     * @return array{eliminados: int, con_orden: int}
     */
    public function eliminar(Collection $registros, ?string $usuarioId): array
    {
        $resumen = ['eliminados' => 0, 'con_orden' => 0];

        foreach ($registros as $registro) {
            if ($registro->ordenes()->withoutGlobalScopes()->exists()) {
                $resumen['con_orden']++;

                continue;
            }

            $this->eliminarUno($registro, $usuarioId);
            $resumen['eliminados']++;
        }

        return $resumen;
    }

    private function eliminarUno(SurveyRegistro $registro, ?string $usuarioId): void
    {
        $rutas = $registro->adjuntos()->pluck('ruta')->filter()->all();

        DB::transaction(function () use ($registro, $usuarioId): void {
            if (filled($registro->global_id)) {
                SurveyRegistroDescartado::query()->updateOrCreate(
                    ['company_id' => $registro->company_id, 'global_id' => $registro->global_id],
                    ['object_id' => $registro->object_id, 'eliminado_por' => $usuarioId],
                );
            }

            $registro->delete();
        });

        $this->borrarFotos($rutas, $registro->id);
    }

    /** @param  array<int, string>  $rutas */
    private function borrarFotos(array $rutas, string $registroId): void
    {
        $disco = Storage::disk(config('services.survey123.disco_fotos'));

        foreach ($rutas as $ruta) {
            try {
                $disco->delete($ruta);
            } catch (Throwable $e) {
                Log::warning('Survey123: no se pudo borrar una foto del almacenamiento.', ['registro' => $registroId, 'ruta' => $ruta, 'error' => $e->getMessage()]);
            }
        }
    }
}
