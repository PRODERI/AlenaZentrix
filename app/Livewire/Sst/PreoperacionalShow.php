<?php

namespace App\Livewire\Sst;

use App\Http\Controllers\Sst\PreoperacionalFotoController;
use App\Models\PreoperacionalMoto;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Página de SST con una jornada completa: el preoperacional de inicio (revisión, observaciones, fotos y firma)
 * y su cierre (kilometraje final, fotos y firma). Si llega el id de un cierre, se va a la página de su inicio.
 */
#[Layout('layouts.app')]
#[Title('SST — Jornada de preoperacional')]
class PreoperacionalShow extends Component
{
    public PreoperacionalMoto $inicio;

    public function mount(PreoperacionalMoto $preoperacional): void
    {
        abort_unless(auth()->user()?->can('sst.ver'), 403);

        if ($preoperacional->esInicio()) {
            $this->inicio = $preoperacional;

            return;
        }

        $this->inicio = $preoperacional->inicio ?? abort(404);
        $this->redirectRoute('sst.preoperacionales.show', $this->inicio);
    }

    /**
     * Cada grupo de la revisión con sus puntos y cuántos cumplen.
     *
     * @return array<string, array{nombre: string, cumplen: int, total: int, puntos: array<string, array{nombre: string, cumple: bool}>}>
     */
    public function grupos(): array
    {
        $grupos = [];

        foreach (PreoperacionalMoto::REVISION as $grupo => $definicion) {
            $puntos = [];

            foreach ($definicion['puntos'] as $punto => $nombre) {
                $puntos[$punto] = ['nombre' => $nombre, 'cumple' => ($this->inicio->revision[$grupo][$punto] ?? false) === true];
            }

            $grupos[$grupo] = [
                'nombre' => $definicion['nombre'],
                'cumplen' => count(array_filter($puntos, fn (array $p): bool => $p['cumple'])),
                'total' => count($puntos),
                'puntos' => $puntos,
            ];
        }

        return $grupos;
    }

    /**
     * URLs temporales de las fotos de un registro de la jornada.
     *
     * @return array<int, string>
     */
    public static function urlsDeFotos(?PreoperacionalMoto $preoperacional): array
    {
        if ($preoperacional === null) {
            return [];
        }

        return collect($preoperacional->fotos ?? [])->keys()
            ->map(fn (int $indice): string => PreoperacionalFotoController::urlTemporal($preoperacional, $indice))
            ->all();
    }

    public function render(): View
    {
        $cierre = $this->inicio->cierre;
        $grupos = $this->grupos();

        return view('livewire.sst.preoperacional-show', [
            'cierre' => $cierre,
            'grupos' => $grupos,
            'noCumple' => $this->inicio->puntosNoCumple(),
            'cumplen' => array_sum(array_column($grupos, 'cumplen')),
            'totalPuntos' => array_sum(array_column($grupos, 'total')),
            'estadoJornada' => PreoperacionalesIndex::estadoDeJornada($this->inicio),
            'fotosInicio' => self::urlsDeFotos($this->inicio),
            'fotosCierre' => self::urlsDeFotos($cierre),
        ]);
    }
}
