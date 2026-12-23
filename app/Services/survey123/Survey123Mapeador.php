<?php

namespace App\Services\survey123;

use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Traduce los atributos de un registro de Survey123 a las columnas de survey_registros.
 * Localiza cada campo por su alias (la pregunta del formulario) y convierte las opciones
 * a los mismos códigos que usa el formulario del auditor.
 */
class Survey123Mapeador
{
    /** @var array<string, string> columna destino => alias de la pregunta */
    private const ALIAS = [
        'fecha_registro' => 'Fecha de registro',
        'tecnico' => 'Nombre del Técnico',
        'contrato' => 'Contrato',
        'orden_trabajo' => 'Orden de Trabajo',
        'categoria' => 'Categoría en campo',
        'serie_medidor' => 'Serie de medidor instalado',
        'lectura_medidor' => 'Lectura del medidor instalado',
        'actividad' => '¿Qué actividad va a ejecutar?',
        'suspension_ejecutada' => '¿Se pudo ejecutar la suspensión?',
        'metodo_suspension' => '¿Método de suspensión?',
        'serie_sonda' => 'Serie de la sonda utilizada',
        'serie_caps' => 'Serie del Caps',
        'serie_sonda_texto' => 'Serie de la sonda suspensión',
        'serie_caps_texto' => 'Serie del CAPS suspensión',
        'tecnico_nuevo' => 'Escriba el nombre del técnico',
        'motivo_no_ejecucion' => 'Motivo por el cual no se pudo ejecutar la suspensión',
        'justificacion' => 'JUSTIFICACIÓN',
        'reconexion_ejecutada' => '¿Se pudo ejecutar la reconexión?',
        'metodo_reconexion' => '¿Método de reconexión?',
        'motivo_no_reconexion' => 'Motivo por el cual no se pudo ejecutar la reconexión',
    ];

    /** @var array<string, string> columna destino => otro alias con que antes se llamaba la pregunta */
    private const ALIAS_ANTERIORES = [
        'metodo_suspension' => '¿Método de suspensión instalado?',
    ];

    /** @var array<string, string> columna destino => nombre real del campo en el servicio */
    private array $campos = [];

    /** @var array<int, string> campos que se llaman «Nombre del técnico»: el anterior y la lista desplegable nueva, en orden del formulario */
    private array $camposTecnico = [];

    /** @var array<string, array<int|string, string>> nombre del campo => código => etiqueta */
    private array $dominios = [];

    private ?string $campoId = null;

    private ?string $campoGlobalId = null;

    private ?string $campoEdicion = null;

    private ?string $campoCreacion = null;

    /** @param array<string, mixed> $metadatos respuesta del servicio con `fields`. */
    public function __construct(array $metadatos)
    {
        $porAlias = [];

        foreach ($metadatos['fields'] ?? [] as $campo) {
            $porAlias[self::normalizar($campo['alias'] ?? $campo['name'])][] = $campo['name'];

            foreach ($campo['domain']['codedValues'] ?? [] as $valor) {
                $this->dominios[$campo['name']][$valor['code']] = $valor['name'];
            }
        }

        foreach (self::ALIAS as $columna => $alias) {
            // Si dos preguntas comparten alias (sonda/Caps de reconexión y de suspensión),
            // la de suspensión es la última del formulario.
            $nombres = $porAlias[self::normalizar($alias)]
                ?? $porAlias[self::normalizar(self::ALIAS_ANTERIORES[$columna] ?? $alias)]
                ?? [];

            if ($columna === 'tecnico') {
                $this->camposTecnico = $nombres;
            }

            if ($nombres !== []) {
                $this->campos[$columna] = end($nombres);
            }
        }

        $this->campoId = $metadatos['objectIdField'] ?? 'OBJECTID';
        $this->campoGlobalId = $metadatos['globalIdField'] ?? 'GlobalID';
        $this->campoEdicion = $metadatos['editFieldsInfo']['editDateField'] ?? 'EditDate';
        $this->campoCreacion = $metadatos['editFieldsInfo']['creationDateField'] ?? 'CreationDate';
    }

    public function campoId(): string
    {
        return $this->campoId;
    }

    public function campoEdicion(): string
    {
        return $this->campoEdicion;
    }

    /**
     * Condición para pedirle al servicio solo los registros cuya actividad es la de suspensión, con los códigos que el propio
     * formulario define para esa lista. Devuelve null si el formulario no trae la lista (entonces se filtra al guardar).
     */
    public function filtroSoloSuspension(): ?string
    {
        return $this->filtroDeActividad('suspension');
    }

    /** Igual que el de suspensión, para pedir las reconexiones. */
    public function filtroSoloReconexion(): ?string
    {
        return $this->filtroDeActividad('reconexion');
    }

    private function filtroDeActividad(string $actividad): ?string
    {
        $campo = $this->campos['actividad'] ?? null;

        $codigos = collect($this->dominios[$campo] ?? [])
            ->filter(fn (string $nombre, int|string $codigo): bool => str_contains(self::normalizar($nombre.' '.$codigo), $actividad))
            ->keys()
            ->map(fn (int|string $codigo): string => "'".str_replace("'", "''", (string) $codigo)."'")
            ->all();

        return $campo === null || $codigos === [] ? null : "{$campo} IN (".implode(', ', $codigos).')';
    }

    /** @param array<string, mixed> $datos registro ya mapeado */
    public static function esDeSuspension(array $datos): bool
    {
        return str_contains((string) ($datos['actividad'] ?? ''), 'suspension');
    }

    /** @param array<string, mixed> $datos registro ya mapeado */
    public static function esDeReconexion(array $datos): bool
    {
        return str_contains((string) ($datos['actividad'] ?? ''), 'reconexion');
    }

    /**
     * Columnas de survey_reconexiones a partir del registro ya mapeado.
     *
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    public function datosDeReconexion(array $datos): array
    {
        $valor = fn (string $columna): mixed => isset($this->campos[$columna])
            ? ($datos['payload'][$this->campos[$columna]] ?? null)
            : null;

        return [
            'global_id' => $datos['global_id'],
            'object_id' => $datos['object_id'],
            'contrato' => $datos['contrato'],
            'orden_trabajo' => $datos['orden_trabajo'],
            'tecnico' => $datos['tecnico'],
            'fecha_registro' => $datos['fecha_registro'],
            'ejecutada' => $this->booleano($this->etiqueta('reconexion_ejecutada', $valor('reconexion_ejecutada'))),
            'metodo' => $this->etiqueta('metodo_reconexion', $valor('metodo_reconexion')),
            'motivo_no_ejecucion' => $this->etiqueta('motivo_no_reconexion', $valor('motivo_no_reconexion')),
            'payload' => $datos['payload'],
        ];
    }

    /**
     * @param  array<string, mixed>  $feature
     * @return array<string, mixed>
     */
    public function mapear(array $feature): array
    {
        $atributos = $feature['attributes'] ?? [];
        $valor = fn (string $columna): mixed => isset($this->campos[$columna])
            ? ($atributos[$this->campos[$columna]] ?? null)
            : null;
        $etiqueta = fn (string $columna): ?string => $this->etiqueta($columna, $valor($columna));

        $geometria = $feature['geometry'] ?? [];

        return [
            'object_id' => $atributos[$this->campoId] ?? null,
            'global_id' => $atributos[$this->campoGlobalId] ?? null,
            'fecha_registro' => $this->fecha($valor('fecha_registro')),
            'tecnico' => $this->tecnico($atributos),
            'contrato' => $this->numeroComoTexto($valor('contrato')),
            'orden_trabajo' => $this->numeroComoTexto($valor('orden_trabajo')),
            'categoria' => $this->categoria($etiqueta('categoria')),
            'serie_medidor' => $this->numeroComoTexto($valor('serie_medidor')),
            'lectura_medidor' => $this->numeroComoTexto($valor('lectura_medidor')),
            'actividad' => Str::lower(Str::ascii((string) $etiqueta('actividad'))) ?: null,
            'suspension_ejecutada' => $this->booleano($etiqueta('suspension_ejecutada')),
            'metodo_suspension' => $this->metodo($etiqueta('metodo_suspension'), $valor('metodo_suspension')),
            'serie_sonda' => $this->texto($valor('serie_sonda_texto')) ?? $this->numeroComoTexto($valor('serie_sonda')),
            'serie_caps' => $this->texto($valor('serie_caps_texto')) ?? $this->numeroComoTexto($valor('serie_caps')),
            'motivo_no_ejecucion' => $this->motivo($etiqueta('motivo_no_ejecucion')),
            'justificacion' => $this->texto($valor('justificacion')),
            'latitud' => $geometria['y'] ?? null,
            'longitud' => $geometria['x'] ?? null,
            'creado_en_origen' => $this->fecha($atributos[$this->campoCreacion] ?? null),
            'editado_en_origen' => $this->fecha($atributos[$this->campoEdicion] ?? null),
            'payload' => $atributos,
        ];
    }

    public static function normalizar(string $texto): string
    {
        return preg_replace('/[^a-z0-9]/', '', Str::lower(Str::ascii($texto))) ?? '';
    }

    private function etiqueta(string $columna, mixed $valor): ?string
    {
        if ($valor === null || $valor === '') {
            return null;
        }

        $campo = $this->campos[$columna] ?? null;

        return (string) ($this->dominios[$campo][$valor] ?? $valor);
    }

    /**
     * El formulario trae el nombre del técnico en varios campos: el anterior (texto), la lista desplegable nueva
     * (se guarda el código, p. ej. edgar_carmona) y «Escriba el nombre del técnico» cuando elige «Otro».
     *
     * @param  array<string, mixed>  $atributos
     */
    private function tecnico(array $atributos): ?string
    {
        $escrito = $this->texto($atributos[$this->campos['tecnico_nuevo'] ?? ''] ?? null);

        foreach (array_reverse($this->camposTecnico) as $campo) {
            $codigo = $atributos[$campo] ?? null;

            if ($codigo === null || $codigo === '') {
                continue;
            }

            $nombre = $codigo === 'otro' ? $escrito : (string) ($this->dominios[$campo][$codigo] ?? $codigo);
            $nombre = $this->soloNombre($nombre);

            if ($nombre !== null) {
                return $nombre;
            }
        }

        return $this->soloNombre($escrito);
    }

    /** Quita los números (a veces escriben el celular junto al nombre) y los espacios sobrantes. */
    private function soloNombre(?string $nombre): ?string
    {
        return $this->texto(preg_replace('/\s+/', ' ', (string) preg_replace('/\d+/', '', (string) $nombre)));
    }

    private function texto(mixed $valor): ?string
    {
        $texto = trim((string) $valor);

        return $texto === '' ? null : $texto;
    }

    private function numeroComoTexto(mixed $valor): ?string
    {
        if ($valor === null || $valor === '') {
            return null;
        }

        if (is_float($valor) && floor($valor) === $valor) {
            return (string) (int) $valor;
        }

        return (string) $valor;
    }

    private function fecha(mixed $valor): ?Carbon
    {
        // ArcGIS entrega milisegundos desde 1970 (un momento exacto). Se pasa a la zona de la aplicación (Colombia)
        // porque Laravel guarda la fecha con la zona que trae el objeto: en UTC se escribiría 5 horas de más.
        return is_numeric($valor) ? Carbon::createFromTimestampMs((int) $valor)->setTimezone(config('app.timezone')) : null;
    }

    private function booleano(?string $valor): ?bool
    {
        return match (self::normalizar((string) $valor)) {
            'si', 'yes', 'true', '1' => true,
            'no', 'false', '0' => false,
            default => null,
        };
    }

    private function categoria(?string $etiqueta): ?string
    {
        return $etiqueta === null ? null : Str::lower(Str::ascii($etiqueta));
    }

    private function metodo(?string $etiqueta, mixed $codigo): ?string
    {
        $clave = self::normalizar((string) $etiqueta);

        return match (true) {
            $clave === '' => null,
            str_contains($clave, 'ips') => 'sonda_ips',
            str_contains($clave, 'cts') => 'sonda_cts',
            str_contains($clave, 'multifamiliar') => 'taponamiento_multifamiliar',
            str_contains($clave, 'acometida') => 'taponamiento_acometida',
            default => (string) $codigo,
        };
    }

    private function motivo(?string $etiqueta): ?string
    {
        $clave = self::normalizar((string) $etiqueta);

        return match (true) {
            $clave === '' => null,
            str_contains($clave, 'ubico') => 'no_ubico_direccion',
            str_contains($clave, 'predio') => 'predio_cerrado',
            str_contains($clave, 'impide') => 'usuario_impide',
            str_contains($clave, 'riesgo') => 'riesgo_sitio',
            str_contains($clave, 'terraza') => 'redes_terraza',
            str_contains($clave, 'taponado') => 'usuario_taponado',
            default => $clave,
        };
    }
}
