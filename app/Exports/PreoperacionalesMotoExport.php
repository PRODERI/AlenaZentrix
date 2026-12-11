<?php

namespace App\Exports;

use App\Exports\SurveyAuditoria\ValoresSeguros;
use App\Models\PreoperacionalMoto;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Jornadas de preoperacional de motocicleta con los filtros del panel de SST: una fila por jornada (el inicio con su cierre)
 * y una columna por cada punto de la revisión del inicio.
 */
class PreoperacionalesMotoExport implements FromQuery, ShouldAutoSize, WithCustomValueBinder, WithHeadings, WithMapping, WithStrictNullComparison, WithStyles, WithTitle
{
    use ValoresSeguros;

    /** @param Builder<PreoperacionalMoto> $preoperacionales */
    public function __construct(private readonly Builder $preoperacionales) {}

    /** @return Builder<PreoperacionalMoto> */
    public function query(): Builder
    {
        return $this->preoperacionales->clone()
            ->inicios()
            ->with(['cierre', 'cerradoPor.personal'])
            ->reorder()
            ->orderByDesc('created_at');
    }

    public function title(): string
    {
        return 'Preoperacionales';
    }

    /** @return array<int, string> */
    public function headings(): array
    {
        $puntos = [];

        foreach (PreoperacionalMoto::REVISION as $grupo) {
            foreach ($grupo['puntos'] as $nombre) {
                $puntos[] = $grupo['nombre'].' — '.$nombre;
            }
        }

        return [
            'Fecha', 'Conductor', 'Cédula', 'Cargo / Empresa', 'Placa',
            'Hora inicio', 'Latitud inicio', 'Longitud inicio', 'Km inicial',
            'Hora cierre', 'Latitud cierre', 'Longitud cierre', 'Km final', 'Km recorridos',
            'Con novedades', 'Observaciones', 'Fotos inicio', 'Fotos cierre',
            'Cierre forzado', 'Cierre forzado por', 'Motivo cierre forzado',
            ...$puntos,
        ];
    }

    /**
     * @param  PreoperacionalMoto  $inicio
     * @return array<int, mixed>
     */
    public function map($inicio): array
    {
        $cierre = $inicio->cierre;
        $puntos = [];

        foreach (PreoperacionalMoto::REVISION as $grupo => $definicion) {
            foreach (array_keys($definicion['puntos']) as $punto) {
                $puntos[] = ($inicio->revision[$grupo][$punto] ?? false) === true ? 'Cumple' : 'No cumple';
            }
        }

        return [
            $inicio->fecha->format('d/m/Y'),
            $inicio->nombre_completo,
            $this->numeroOTexto($inicio->cedula),
            $inicio->cargo_empresa,
            $inicio->placa,
            $inicio->horaCorta(),
            $inicio->latitud,
            $inicio->longitud,
            $inicio->kilometraje,
            $cierre?->horaCorta(),
            $cierre?->latitud,
            $cierre?->longitud,
            $cierre?->kilometraje,
            $cierre?->km_recorridos,
            $inicio->con_novedades ? 'Sí' : 'No',
            $inicio->observaciones,
            count($inicio->fotos ?? []),
            $cierre === null ? null : count($cierre->fotos ?? []),
            $inicio->cierre_forzado_at?->timezone(PreoperacionalMoto::ZONA_HORARIA)->format('d/m/Y H:i'),
            $inicio->cerradaAFuerza() ? ($inicio->cerradoPor?->fullName() ?? 'Administrador') : null,
            $inicio->motivo_cierre_forzado,
            ...$puntos,
        ];
    }

    /** @return array<int, array<string, mixed>> */
    public function styles(Worksheet $sheet): array
    {
        return [1 => ['font' => ['bold' => true]]];
    }
}
