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
 * Preoperacionales de motocicleta con los filtros del panel de SST: un registro (inicio o cierre) por fila
 * y una columna por cada punto de la revisión.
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
            ->with(['cierre', 'inicio'])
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
            'Fecha', 'Hora', 'Registro', 'Conductor', 'Cédula', 'Cargo / Empresa', 'Placa', 'Latitud', 'Longitud', 'Kilometraje',
            'Km fin', 'Km recorridos', 'Con novedades', 'Observaciones', 'Número de fotos',
            ...$puntos,
        ];
    }

    /**
     * @param  PreoperacionalMoto  $preoperacional
     * @return array<int, mixed>
     */
    public function map($preoperacional): array
    {
        $cierre = $preoperacional->esInicio() ? $preoperacional->cierre : $preoperacional;
        $puntos = [];

        foreach (PreoperacionalMoto::REVISION as $grupo => $definicion) {
            foreach (array_keys($definicion['puntos']) as $punto) {
                $puntos[] = $preoperacional->esInicio()
                    ? (($preoperacional->revision[$grupo][$punto] ?? false) === true ? 'Cumple' : 'No cumple')
                    : null;
            }
        }

        return [
            $preoperacional->fecha->format('d/m/Y'),
            $preoperacional->horaCorta(),
            $preoperacional->esInicio() ? 'Inicio' : 'Cierre',
            $preoperacional->nombre_completo,
            $this->numeroOTexto($preoperacional->cedula),
            $preoperacional->cargo_empresa,
            $preoperacional->placa,
            $preoperacional->latitud,
            $preoperacional->longitud,
            $preoperacional->kilometraje,
            $cierre?->kilometraje,
            $cierre?->km_recorridos,
            $preoperacional->con_novedades ? 'Sí' : 'No',
            $preoperacional->observaciones,
            count($preoperacional->fotos ?? []),
            ...$puntos,
        ];
    }

    /** @return array<int, array<string, mixed>> */
    public function styles(Worksheet $sheet): array
    {
        return [1 => ['font' => ['bold' => true]]];
    }
}
