<?php

namespace App\Exports\SurveyAuditoria;

use App\Enums\ConclusionAuditoria;
use App\Enums\EstadoSurveyRegistro;
use App\Models\Contratista;
use App\Models\SurveyRegistro;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Filtros de la exportación de registros de Survey123. La empresa es obligatoria:
 * la consulta nunca se arma sin ella, sea cual sea el usuario o el comando que exporte.
 */
final class FiltrosSurveyExportacion
{
    /** @var array<string, string> */
    public const DECISIONES_ESPECIALES = [
        'sin_decision' => 'Sin decisión',
        'correccion_recibida' => 'Corrección recibida (por verificar)',
        'esperando_correccion' => 'Esperando la corrección',
    ];

    /** @var array<string, string> */
    /** Valor del filtro «Contratista» para los registros sin contratista. */
    public const SIN_CONTRATISTA = 'sin_contratista';

    public const REVISIONES_IA = [
        'sin_revisar' => 'Sin revisar',
        'con_observaciones' => 'Con observaciones',
        'sin_observaciones' => 'Sin observaciones',
    ];

    /**
     * @param  array<int, string>|null  $ids
     */
    public function __construct(
        public readonly string $companyId,
        public readonly ?EstadoSurveyRegistro $estado = null,
        public readonly bool $soloConErrores = false,
        public readonly bool $soloConAlertas = false,
        public readonly ?Carbon $desde = null,
        public readonly ?Carbon $hasta = null,
        public readonly ?string $tecnico = null,
        public readonly ?array $ids = null,
        public readonly ?string $decision = null,
        public readonly ?string $revisionIa = null,
        public readonly ?string $categoria = null,
        public readonly ?string $metodo = null,
        public readonly ?bool $ejecutada = null,
        public readonly bool $tecnicoExacto = false,
        /** Id de la contratista, o SIN_CONTRATISTA para los registros cuyo técnico aún no tiene una. */
        public readonly ?string $contratista = null,
    ) {}

    /**
     * Los filtros aplicados, en frases cortas para la portada del informe.
     *
     * @return array<int, string>
     */
    public function descripcion(): array
    {
        $lineas = [];

        if ($this->estado !== null) {
            $lineas[] = "Estado: {$this->estado->label()}";
        }

        if ($this->soloConErrores) {
            $lineas[] = 'Solo registros con errores';
        }

        if ($this->soloConAlertas) {
            $lineas[] = 'Solo registros con alertas';
        }

        if ($this->desde !== null || $this->hasta !== null) {
            $lineas[] = 'Fecha de registro: '.match (true) {
                $this->desde !== null && $this->hasta !== null => 'del '.$this->desde->format('d/m/Y').' al '.$this->hasta->format('d/m/Y'),
                $this->desde !== null => 'desde el '.$this->desde->format('d/m/Y'),
                default => 'hasta el '.$this->hasta->format('d/m/Y'),
            };
        }

        if (filled($this->tecnico)) {
            $lineas[] = "Técnico: {$this->tecnico}";
        }

        if (filled($this->contratista)) {
            $lineas[] = 'Contratista: '.($this->contratista === self::SIN_CONTRATISTA
                ? 'sin contratista'
                : (Contratista::query()->withoutGlobalScopes()->whereKey($this->contratista)->value('nombre') ?? $this->contratista));
        }

        if ($this->decision !== null) {
            $lineas[] = 'Decisión: '.(self::DECISIONES_ESPECIALES[$this->decision] ?? ConclusionAuditoria::tryFrom($this->decision)?->label() ?? $this->decision);
        }

        if ($this->revisionIa !== null) {
            $lineas[] = 'Revisión de fotos: '.mb_strtolower(self::REVISIONES_IA[$this->revisionIa] ?? $this->revisionIa);
        }

        if (filled($this->categoria)) {
            $lineas[] = 'Categoría: '.ucfirst($this->categoria);
        }

        if (filled($this->metodo)) {
            $lineas[] = 'Método: '.(SurveyRegistro::METODOS[$this->metodo] ?? $this->metodo);
        }

        if ($this->ejecutada !== null) {
            $lineas[] = $this->ejecutada ? 'Solo suspensiones ejecutadas' : 'Solo suspensiones no ejecutadas';
        }

        if ($this->ids !== null) {
            $lineas[] = 'Solo '.count($this->ids).' registro(s) elegidos';
        }

        return $lineas;
    }

    /**
     * Arma los filtros desde lo que llega de una pantalla o de la dirección (valores vacíos = sin filtro).
     * Las fechas son días en hora de Colombia; las que no se entienden se ignoran.
     *
     * @param  array<string, mixed>  $datos
     */
    public static function desdeArreglo(string $companyId, array $datos): self
    {
        $texto = fn (string $clave): ?string => filled($datos[$clave] ?? null) && is_scalar($datos[$clave]) ? (string) $datos[$clave] : null;
        $dia = function (string $clave) use ($texto): ?Carbon {
            try {
                return ($valor = $texto($clave)) === null ? null : Carbon::parse($valor);
            } catch (\Throwable) {
                return null;
            }
        };
        $opcion = fn (?string $valor, array $validos): ?string => $valor !== null && in_array($valor, $validos, true) ? $valor : null;
        $ejecutada = $texto('ejecutada');

        return new self(
            companyId: $companyId,
            estado: EstadoSurveyRegistro::tryFrom((string) $texto('estado')),
            soloConErrores: filter_var($datos['con_errores'] ?? false, FILTER_VALIDATE_BOOLEAN),
            soloConAlertas: filter_var($datos['con_alertas'] ?? false, FILTER_VALIDATE_BOOLEAN),
            desde: $dia('desde'),
            hasta: $dia('hasta'),
            tecnico: $texto('tecnico'),
            decision: $opcion($texto('decision'), array_merge(array_keys(self::DECISIONES_ESPECIALES), array_column(ConclusionAuditoria::cases(), 'value'))),
            revisionIa: $opcion($texto('revision_ia'), array_keys(self::REVISIONES_IA)),
            categoria: $texto('categoria'),
            metodo: $opcion($texto('metodo'), array_keys(SurveyRegistro::METODOS)),
            ejecutada: $ejecutada === null ? null : filter_var($ejecutada, FILTER_VALIDATE_BOOLEAN),
            tecnicoExacto: true,
            contratista: $texto('contratista'),
        );
    }

    /** @return Builder<SurveyRegistro> */
    public function query(): Builder
    {
        return SurveyRegistro::query()
            ->withoutGlobalScopes()
            ->where('survey_registros.company_id', $this->companyId)
            ->when($this->estado, fn (Builder $q) => $q->where('survey_registros.estado', $this->estado->value))
            ->when($this->soloConErrores, fn (Builder $q) => $q->where('survey_registros.total_errores', '>', 0))
            ->when($this->soloConAlertas, fn (Builder $q) => $q->where('survey_registros.total_alertas', '>', 0))
            ->when($this->desde, fn (Builder $q) => $q->where('survey_registros.fecha_registro', '>=', $this->inicioDelDia($this->desde)))
            ->when($this->hasta, fn (Builder $q) => $q->where('survey_registros.fecha_registro', '<=', $this->finDelDia($this->hasta)))
            ->when(filled($this->tecnico), fn (Builder $q) => $this->tecnicoExacto
                ? $q->where('survey_registros.tecnico', $this->tecnico)
                : $q->where('survey_registros.tecnico', 'like', '%'.addcslashes((string) $this->tecnico, '%_\\').'%'))
            ->when($this->decision !== null, fn (Builder $q) => $this->filtrarDecision($q, $this->decision))
            ->when($this->revisionIa !== null, fn (Builder $q) => match ($this->revisionIa) {
                'sin_revisar' => $q->whereDoesntHave('revisionesIA'),
                'con_observaciones' => $q->whereHas('ultimaRevisionIA', fn (Builder $r) => $r->where('con_observaciones', true)),
                default => $q->whereHas('ultimaRevisionIA', fn (Builder $r) => $r->where('con_observaciones', false)),
            })
            ->when(filled($this->categoria), fn (Builder $q) => $q->where('survey_registros.categoria', $this->categoria))
            ->when(filled($this->metodo), fn (Builder $q) => $q->where('survey_registros.metodo_suspension', $this->metodo))
            ->when($this->ejecutada !== null, fn (Builder $q) => $q->where('survey_registros.suspension_ejecutada', $this->ejecutada))
            ->when(filled($this->contratista), fn (Builder $q) => $this->contratista === self::SIN_CONTRATISTA
                ? $q->whereNull('survey_registros.contratista_id')
                : $q->where('survey_registros.contratista_id', $this->contratista))
            ->when($this->ids !== null, fn (Builder $q) => $q->whereIn('survey_registros.id', $this->ids));
    }

    /**
     * Misma lógica del filtro «Decisión» de la lista de registros.
     *
     * @param  Builder<SurveyRegistro>  $q
     * @return Builder<SurveyRegistro>
     */
    private function filtrarDecision(Builder $q, string $decision): Builder
    {
        $conCorrecciones = fn (Builder $r) => $r->where('conclusion', ConclusionAuditoria::AprobadaConCorrecciones->value);

        return match ($decision) {
            'sin_decision' => $q->whereDoesntHave('decisiones'),
            'correccion_recibida' => $q->whereNotNull('survey_registros.correccion_recibida_en')->whereHas('ultimaDecision', $conCorrecciones),
            'esperando_correccion' => $q->whereNull('survey_registros.correccion_recibida_en')->whereHas('ultimaDecision', $conCorrecciones),
            default => $q->whereHas('ultimaDecision', fn (Builder $r) => $r->where('conclusion', $decision)),
        };
    }

    private function inicioDelDia(Carbon $dia): Carbon
    {
        return $dia->copy()->shiftTimezone(config('survey_auditoria.zona_horaria_excel'))->startOfDay()->setTimezone(config('app.timezone'));
    }

    private function finDelDia(Carbon $dia): Carbon
    {
        return $dia->copy()->shiftTimezone(config('survey_auditoria.zona_horaria_excel'))->endOfDay()->setTimezone(config('app.timezone'));
    }
}
