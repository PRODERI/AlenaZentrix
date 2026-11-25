<?php

namespace App\Console\Commands;

use App\Jobs\RevisarFotosIAJob;
use App\Models\AjusteRevisionIA;
use App\Models\RevisionFotosIA;
use App\Models\SurveyRegistro;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * Vuelve a revisar con IA las suspensiones ejecutadas, por ejemplo después de cambiar las instrucciones. Por defecto salta
 * las que ya se revisaron con las instrucciones vigentes de su empresa, así una corrida repetida no cobra dos veces lo mismo.
 */
class RevisarIAEjecutadas extends Command
{
    protected $signature = 'survey123:revisar-ia-ejecutadas
        {--company= : Solo los registros de esta empresa (id)}
        {--desde= : Fecha de registro desde (AAAA-MM-DD, hora de Colombia)}
        {--hasta= : Fecha de registro hasta (AAAA-MM-DD, hora de Colombia)}
        {--limite=100 : Máximo de registros a encolar en esta corrida}
        {--todas : Incluye también las que ya se revisaron con las instrucciones vigentes}
        {--simular : Solo cuenta y estima el costo, sin encolar nada}
        {--si : No pide confirmación antes de encolar}';

    protected $description = 'Encola de nuevo la revisión con IA de las suspensiones ejecutadas (las marcadas con «Sí»).';

    public function handle(): int
    {
        if (blank(config('services.openai.api_key'))) {
            $this->error('Falta OPENAI_API_KEY en la configuración.');

            return self::FAILURE;
        }

        $zona = config('app.timezone');

        $registros = SurveyRegistro::query()
            ->withoutGlobalScopes()
            ->where('suspension_ejecutada', true)
            ->whereHas('adjuntos')
            ->when($this->option('company'), fn ($q, $empresa) => $q->where('company_id', $empresa))
            ->when($this->option('desde'), fn ($q, $desde) => $q->where('fecha_registro', '>=', Carbon::parse($desde, $zona)->startOfDay()))
            ->when($this->option('hasta'), fn ($q, $hasta) => $q->where('fecha_registro', '<=', Carbon::parse($hasta, $zona)->endOfDay()))
            ->select(['id', 'company_id'])
            ->addSelect(['hash_ultima_revision' => RevisionFotosIA::query()
                ->select('instrucciones_hash')
                ->whereColumn('survey_registro_id', 'survey_registros.id')
                ->latest()
                ->limit(1)])
            ->orderByDesc('fecha_registro')
            ->get();

        $hashVigente = [];
        $pendientes = $this->option('todas')
            ? $registros
            : $registros->reject(function (SurveyRegistro $r) use (&$hashVigente): bool {
                $hashVigente[$r->company_id] ??= sha1(AjusteRevisionIA::de($r->company_id)->instrucciones);

                return $r->hash_ultima_revision === $hashVigente[$r->company_id];
            });

        $lote = $pendientes->take(max(1, (int) $this->option('limite')))->pluck('id');

        $promedio = RevisionFotosIA::query()->whereNotNull('costo_usd')->avg('costo_usd');
        $estimado = $promedio === null ? 'sin datos para estimar el costo' : sprintf('~US$ %.2f', $lote->count() * $promedio);

        $this->line("Suspensiones ejecutadas con fotos: {$registros->count()}. Por revisar: {$pendientes->count()}. En esta corrida: {$lote->count()} ({$estimado}).");

        if ($this->option('simular') || $lote->isEmpty()) {
            return self::SUCCESS;
        }

        if (! $this->option('si') && ! $this->confirm("¿Encolar {$lote->count()} revisiones con IA?", false)) {
            $this->line('No se encoló nada.');

            return self::SUCCESS;
        }

        $lote->each(fn (string $id) => RevisarFotosIAJob::dispatch($id, automatica: false, forzar: true));

        $this->info("{$lote->count()} revisiones encoladas. Las procesa la cola.");

        return self::SUCCESS;
    }
}
