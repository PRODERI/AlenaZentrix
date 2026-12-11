<?php

namespace App\Services\survey123;

use App\Enums\EstadoOrden;
use App\Enums\ResultadoComparacion;
use App\Models\Company;
use App\Models\DecisionAuditoria;
use App\Models\SurveyAdjunto;
use App\Models\SurveyRegistro;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Arma los datos del PDF de un registro de la auditoría de suspensiones.
 */
class DatosPdfAuditoria
{
    use ArmaDetalleDeRegistro;

    private const LADO_MAXIMO_FOTO = 700;

    private const CALIDAD_FOTO = 65;

    /** Fotos que sube el auditor en la visita de campo, por clave de `datos_servicio`, en el orden en que se muestran. */
    public const FOTOS_DE_LA_VISITA = [
        'fotos_fachada' => 'Fachada',
        'fotos_medidor' => 'Medidor',
        'fotos_lectura' => 'Lectura',
        'fotos_dispositivo' => 'Dispositivo',
        'fotos_suspension' => 'Suspensión',
        'fotos_no_ejecucion' => 'No ejecución',
    ];

    /** @return array<string, mixed> */
    public function armar(SurveyRegistro $registro): array
    {
        $registro->load(['adjuntos', 'ordenes.reportes', 'decisiones.usuario.personal', 'ultimaRevisionIA']);

        $zona = config('survey_auditoria.zona_horaria_excel');
        $decisiones = $registro->decisiones->map(fn (DecisionAuditoria $d): array => $this->decision($d, $zona))->values()->all();
        $ultima = $registro->decisiones->last();
        $distancia = $this->distanciaAlContrato($registro);
        $revisionFotos = $this->revisionFotos($registro);
        $hallazgos = $this->hallazgos($registro, $revisionFotos['hallazgos'] ?? []);
        $deLaRevision = collect($revisionFotos['hallazgos'] ?? []);
        $gruposDeFotos = $this->gruposDeFotos($registro);
        $checks = new ChecksDelInforme($registro, $gruposDeFotos, $revisionFotos['hallazgos'] ?? []);

        return [
            'registro' => $registro,
            'metodo' => SurveyRegistro::METODOS[$registro->metodo_suspension] ?? $registro->metodo_suspension,
            'motivo' => SurveyRegistro::MOTIVOS[$registro->motivo_no_ejecucion] ?? $registro->motivo_no_ejecucion,
            'empresa' => (string) (Company::query()->find($registro->company_id)?->nombre ?? ''),
            'logoProderi' => $this->archivoABase64(public_path('assets/image/LOGO PRODERI CON SLOGAN.png'), 'image/png'),
            'generado' => now()->timezone($zona)->format('d/m/Y h:i a'),
            'hallazgos' => $hallazgos,
            'totalErrores' => (int) $registro->total_errores + $deLaRevision->where('severidad', 'error')->count(),
            'totalAlertas' => (int) $registro->total_alertas + $deLaRevision->where('severidad', '!=', 'error')->count(),
            'checks' => $checks,
            'checksDeFotos' => $checks->fotos(),
            'grupos' => $this->grupos($gruposDeFotos),
            'revisionFotos' => $revisionFotos,
            'decisiones' => $decisiones,
            'ultimaDecision' => $decisiones === [] ? null : end($decisiones),
            'firma' => $ultima === null ? null : $this->firma($ultima, $zona),
            'visita' => $this->visita($registro),
            'fotosVisita' => $this->fotosVisita($registro),
            'cierreVisita' => $this->cierreVisita($registro, $zona),
            'ubicacion' => [
                'latitud' => $registro->latitud,
                'longitud' => $registro->longitud,
                'distancia' => $distancia['distancia'] ?? null,
            ],
        ];
    }

    /**
     * Hallazgos de la auditoría y de la revisión de fotos en una sola lista, primero los errores.
     *
     * @param  array<int, array{severidad: string, detalle: string}>  $deLaRevision
     * @return array<int, array{severidad: string, mensaje: string, origen: ?string}>
     */
    private function hallazgos(SurveyRegistro $registro, array $deLaRevision): array
    {
        $deLaAuditoria = collect($registro->hallazgos ?? [])
            ->map(fn (array $h): array => ['severidad' => $h['severidad'] ?? 'alerta', 'mensaje' => (string) ($h['mensaje'] ?? ''), 'origen' => null]);

        $deLasFotos = collect($deLaRevision)
            ->map(fn (array $h): array => ['severidad' => $h['severidad'] === 'error' ? 'error' : 'alerta', 'mensaje' => $h['detalle'], 'origen' => 'Revisión de fotos']);

        return $deLaAuditoria->concat($deLasFotos)
            ->sortBy(fn (array $h): int => $h['severidad'] === 'error' ? 0 : 1)
            ->values()->all();
    }

    /**
     * @param  Collection<string, Collection<int, SurveyAdjunto>>  $gruposDeFotos
     * @return array<int, array{titulo: string, fotos: array<int, array{src: string, etiqueta: string, aviso: ?string}>}>
     */
    private function grupos(Collection $gruposDeFotos): array
    {
        $disco = Storage::disk(config('services.survey123.disco_fotos'));

        return $gruposDeFotos
            ->map(function ($adjuntos, string $campo) use ($disco): array {
                $fotos = $adjuntos->map(function (SurveyAdjunto $a) use ($disco): ?array {
                    $src = $this->fotoABase64($disco, $a->ruta);

                    return $src === null ? null : [
                        'src' => $src,
                        'etiqueta' => (string) $a->nombre,
                        'aviso' => $this->avisoDeFoto($a),
                    ];
                })->filter()->values()->all();

                return ['titulo' => $this->etiquetaFoto($campo), 'fotos' => $fotos];
            })
            ->filter(fn (array $grupo): bool => $grupo['fotos'] !== [])
            ->values()->all();
    }

    private function avisoDeFoto(SurveyAdjunto $adjunto): ?string
    {
        $avisos = [];

        if ($adjunto->repetida_aqui) {
            $avisos[] = 'Repetida en este registro';
        }

        if ($adjunto->visitas_donde_se_uso->isNotEmpty()) {
            $avisos[] = 'Usada en otra visita: '.$adjunto->visitas_donde_se_uso->take(3)->map(fn (SurveyRegistro $v): string => "OT {$v->orden_trabajo}")->implode(', ');
        }

        return $avisos === [] ? null : implode(' · ', $avisos);
    }

    /** @return array{con_observaciones: bool, resumen: ?string, hallazgos: array<int, array{severidad: string, detalle: string}>}|null */
    private function revisionFotos(SurveyRegistro $registro): ?array
    {
        $revision = $registro->ultimaRevisionIA;

        if ($revision === null) {
            return null;
        }

        $veredicto = NombresDeFotosRevision::enVeredicto($registro, (array) $revision->veredicto);

        return [
            'con_observaciones' => (bool) $revision->con_observaciones,
            'resumen' => $veredicto['resumen'] ?? null,
            'hallazgos' => collect($veredicto['hallazgos'] ?? [])
                ->map(fn (array $h): array => ['severidad' => (string) ($h['severidad'] ?? ''), 'detalle' => (string) ($h['detalle'] ?? '')])
                ->values()->all(),
        ];
    }

    /** @return array{ronda: int, conclusion: string, color: string, fecha: string, auditor: string, correcciones: array<int, string>, comentario: ?string} */
    private function decision(DecisionAuditoria $decision, string $zona): array
    {
        return [
            'ronda' => $decision->ronda,
            'conclusion' => $decision->conclusion->label(),
            'color' => $decision->conclusion->color(),
            'fecha' => $decision->created_at->timezone($zona)->format('d/m/Y h:i a'),
            'auditor' => $this->nombreDeQuienDecidio($decision),
            'correcciones' => collect($decision->correcciones ?? [])->pluck('mensaje')->filter()->values()->all(),
            'comentario' => filled($decision->comentario) ? $decision->comentario : null,
        ];
    }

    /** Firma de texto de quien guardó la decisión vigente, no de quien descarga el PDF. */
    private function firma(DecisionAuditoria $decision, string $zona): array
    {
        return [
            'nombre' => $this->nombreDeQuienDecidio($decision),
            'cargo' => $decision->usuario?->personal?->cargo,
            'email' => $decision->usuario?->email,
            'fecha' => $decision->created_at->timezone($zona)->format('d/m/Y h:i a'),
        ];
    }

    /** Nombre con la inicial de cada palabra en mayúscula; si el usuario no tiene datos personales, su correo tal cual. */
    private function nombreDeQuienDecidio(DecisionAuditoria $decision): string
    {
        return $decision->usuario?->personal
            ? mb_convert_case($decision->usuario->fullName(), MB_CASE_TITLE, 'UTF-8')
            : ($decision->usuario?->fullName() ?? 'Usuario eliminado');
    }

    /** @return array{resultado: ?string, filas: array<int, array{variable: string, reportado: mixed, encontrado: mixed, coincide: ?bool}>}|null */
    private function visita(SurveyRegistro $registro): ?array
    {
        $reporte = $registro->ordenes->sortByDesc('created_at')->first()?->reportes->sortByDesc('created_at')->first();
        $filas = $reporte?->comparacion['filas'] ?? [];

        if ($filas === []) {
            return null;
        }

        return [
            'resultado' => ResultadoComparacion::tryFrom((string) $reporte->resultado_comparacion)?->label(),
            'filas' => collect($filas)->map(fn (array $f): array => [
                'variable' => (string) ($f['etiqueta'] ?? ''),
                'reportado' => $f['reportado'] ?? null,
                'encontrado' => $f['encontrado'] ?? null,
                'coincide' => match ($f['resultado'] ?? null) {
                    'coincide' => true,
                    'no_coincide' => false,
                    default => null,
                },
                'parcial' => ($f['resultado'] ?? null) === 'parcial',
                'detalle' => $f['detalle'] ?? null,
            ])->all(),
        ];
    }

    /**
     * Fotos que tomó el auditor en la visita de campo (último reporte de la orden más reciente), agrupadas por tipo
     * como las del técnico. Las adicionales del reporte van al final; la que falte en el disco se omite.
     *
     * @return array<int, array{titulo: string, fotos: array<int, array{src: string, etiqueta: string, aviso: ?string}>}>
     */
    private function fotosVisita(SurveyRegistro $registro): array
    {
        $reporte = $registro->ordenes->sortByDesc('created_at')->first()?->reportes->sortByDesc('created_at')->first();

        if ($reporte === null) {
            return [];
        }

        $disco = Storage::disk('s3');
        $datos = $reporte->datos_servicio ?? [];
        $rutasPorTipo = collect(self::FOTOS_DE_LA_VISITA)
            ->mapWithKeys(fn (string $titulo, string $clave): array => [$titulo => $datos[$clave] ?? []])
            ->put('Adicionales', $reporte->imagenes ?? []);

        return $rutasPorTipo
            ->map(function (mixed $rutas, string $titulo) use ($disco): array {
                $fotos = collect(is_array($rutas) ? $rutas : [])
                    ->filter(fn (mixed $ruta): bool => is_string($ruta))
                    ->map(fn (string $ruta): ?string => $this->fotoABase64($disco, $ruta))
                    ->filter()
                    ->values()
                    ->map(fn (string $src, int $i): array => ['src' => $src, 'etiqueta' => 'Foto '.($i + 1), 'aviso' => null])
                    ->all();

                return ['titulo' => $titulo, 'fotos' => $fotos];
            })
            ->filter(fn (array $grupo): bool => $grupo['fotos'] !== [])
            ->values()
            ->all();
    }

    /**
     * Conclusión final que se escribe al completar la orden de la visita de campo, después de
     * revisar el reporte del auditor. Es distinta de la decisión del Survey y es la que cierra el caso.
     *
     * @return array{resultado: ?string, conclusion: string, fecha: ?string}|null
     */
    private function cierreVisita(SurveyRegistro $registro, string $zona): ?array
    {
        $orden = $registro->ordenes->sortByDesc('created_at')->first();
        $conclusion = $orden?->reportes->sortByDesc('created_at')->first()?->conclusion;

        if ($orden?->estado !== EstadoOrden::Completada || blank($conclusion)) {
            return null;
        }

        return [
            'resultado' => match ($orden->resultado) {
                'positivo' => 'Positivo',
                'negativo' => 'Negativo',
                default => null,
            },
            'conclusion' => (string) $conclusion,
            'fecha' => $orden->fecha_completado?->timezone($zona)->format('d/m/Y h:i a'),
        ];
    }

    /** Lee la foto del disco y la reduce; devuelve null si falta o no se puede leer. */
    private function fotoABase64(mixed $disco, ?string $ruta): ?string
    {
        if (blank($ruta)) {
            return null;
        }

        try {
            $contenido = $disco->get($ruta);

            return $contenido === null ? null : $this->reducirABase64($contenido);
        } catch (Throwable) {
            return null;
        }
    }

    /** Reduce la imagen a un máximo de 700 px (en el PDF se ve a unos 2,4 pulgadas) y la recomprime en JPEG para que el PDF pese poco. */
    private function reducirABase64(string $contenido): ?string
    {
        $imagen = @imagecreatefromstring($contenido);

        if ($imagen === false) {
            return null;
        }

        $ancho = imagesx($imagen);
        $alto = imagesy($imagen);
        $escala = min(1, self::LADO_MAXIMO_FOTO / max($ancho, $alto));

        if ($escala < 1) {
            $reducida = imagecreatetruecolor(max(1, (int) round($ancho * $escala)), max(1, (int) round($alto * $escala)));
            imagecopyresampled($reducida, $imagen, 0, 0, 0, 0, imagesx($reducida), imagesy($reducida), $ancho, $alto);
            imagedestroy($imagen);
            $imagen = $reducida;
        }

        ob_start();
        imagejpeg($imagen, null, self::CALIDAD_FOTO);
        $datos = ob_get_clean();
        imagedestroy($imagen);

        return 'data:image/jpeg;base64,'.base64_encode($datos);
    }

    private function archivoABase64(string $ruta, string $mime): string
    {
        return is_file($ruta) ? 'data:'.$mime.';base64,'.base64_encode((string) file_get_contents($ruta)) : '';
    }
}
