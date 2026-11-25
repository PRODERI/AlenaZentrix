<?php

use App\Jobs\RevisarFotosIAJob;
use App\Models\Company;
use App\Models\SurveyAdjunto;
use App\Models\SurveyRegistro;
use App\Services\survey123\RevisorFotosIA;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['services.openai.api_key' => 'clave-de-prueba']);
    Storage::fake('s3');
});

/** Un registro con una foto; con $instrucciones, además una revisión previa hecha con esas instrucciones. */
function suspensionParaRevisar(Company $empresa, ?bool $ejecutada, ?string $instrucciones = null, string $fecha = '2026-11-20 10:00:00'): SurveyRegistro
{
    $registro = SurveyRegistro::factory()->create(['company_id' => $empresa->id, 'suspension_ejecutada' => $ejecutada, 'fecha_registro' => $fecha]);
    SurveyAdjunto::query()->create([
        'survey_registro_id' => $registro->id, 'attachment_id' => random_int(1, 10_000_000), 'campo' => 'foto_fachada',
        'nombre' => 'f.jpg', 'ruta' => "survey123/{$registro->id}/f.jpg", 'hash' => sha1($registro->id),
    ]);

    if ($instrucciones !== null) {
        $registro->revisionesIA()->create([
            'modelo' => 'gpt-4o', 'detalle_imagen' => 'high', 'instrucciones_hash' => sha1($instrucciones), 'veredicto' => [],
            'fotos' => 1, 'tokens_entrada' => 10, 'tokens_salida' => 5,
        ]);
    }

    return $registro;
}

test('encola solo las suspensiones ejecutadas que no se revisaron con las instrucciones vigentes', function () {
    Bus::fake();
    $empresa = Company::factory()->create();

    $sinRevisar = suspensionParaRevisar($empresa, true);
    $conInstruccionesViejas = suspensionParaRevisar($empresa, true, 'instrucciones viejas');
    $yaAlDia = suspensionParaRevisar($empresa, true, RevisorFotosIA::INSTRUCCIONES_RECOMENDADAS);
    $noEjecutada = suspensionParaRevisar($empresa, false);
    $sinDato = suspensionParaRevisar($empresa, null);

    $this->artisan('survey123:revisar-ia-ejecutadas', ['--si' => true])
        ->expectsOutputToContain('Suspensiones ejecutadas con fotos: 3. Por revisar: 2. En esta corrida: 2')
        ->assertSuccessful();

    $encolados = collect(Bus::dispatched(RevisarFotosIAJob::class))->map(fn (RevisarFotosIAJob $j) => $j->registroId)->sort()->values()->all();

    expect($encolados)->toBe(collect([$sinRevisar->id, $conInstruccionesViejas->id])->sort()->values()->all())
        ->and(collect(Bus::dispatched(RevisarFotosIAJob::class))->every(fn (RevisarFotosIAJob $j) => $j->forzar && ! $j->automatica))->toBeTrue()
        ->and($encolados)->not->toContain($yaAlDia->id, $noEjecutada->id, $sinDato->id);
});

test('con --todas incluye las que ya están al día, y respeta empresa, fechas y límite', function () {
    Bus::fake();
    $empresa = Company::factory()->create();
    $otra = Company::factory()->create();

    suspensionParaRevisar($empresa, true, RevisorFotosIA::INSTRUCCIONES_RECOMENDADAS, '2026-11-20 10:00:00');
    suspensionParaRevisar($empresa, true, null, '2026-11-21 10:00:00');
    suspensionParaRevisar($empresa, true, null, '2026-11-01 10:00:00'); // fuera de las fechas
    suspensionParaRevisar($otra, true, null, '2026-11-20 10:00:00');    // otra empresa

    $this->artisan('survey123:revisar-ia-ejecutadas', ['--todas' => true, '--company' => $empresa->id, '--desde' => '2026-11-15', '--hasta' => '2026-11-30', '--si' => true])
        ->expectsOutputToContain('Por revisar: 2. En esta corrida: 2')
        ->assertSuccessful();

    Bus::assertDispatchedTimes(RevisarFotosIAJob::class, 2);

    Bus::fake();
    $this->artisan('survey123:revisar-ia-ejecutadas', ['--todas' => true, '--company' => $empresa->id, '--limite' => 1, '--si' => true])->assertSuccessful();

    Bus::assertDispatchedTimes(RevisarFotosIAJob::class, 1);
});

test('simular no encola nada, y sin confirmar tampoco', function () {
    Bus::fake();
    suspensionParaRevisar(Company::factory()->create(), true);

    $this->artisan('survey123:revisar-ia-ejecutadas', ['--simular' => true])->assertSuccessful();
    $this->artisan('survey123:revisar-ia-ejecutadas')
        ->expectsConfirmation('¿Encolar 1 revisiones con IA?', 'no')
        ->expectsOutput('No se encoló nada.')
        ->assertSuccessful();

    Bus::assertNotDispatched(RevisarFotosIAJob::class);
});

test('el job forzado vuelve a revisar aunque no hayan llegado fotos nuevas; el normal no', function () {
    Http::fake(['api.openai.com/*' => Http::response(['choices' => [['message' => ['content' => json_encode(['hallazgos' => [], 'resumen' => 'ok'])]]], 'usage' => ['prompt_tokens' => 1, 'completion_tokens' => 1]])]);
    $registro = suspensionParaRevisar(Company::factory()->create(), true, 'instrucciones viejas', now()->toDateTimeString());
    Storage::disk('s3')->put("survey123/{$registro->id}/f.jpg", 'bytes');
    $registro->revisionesIA()->update(['created_at' => now()->addMinute()]);

    RevisarFotosIAJob::dispatchSync($registro->id, automatica: false);
    expect($registro->revisionesIA()->count())->toBe(1);

    RevisarFotosIAJob::dispatchSync($registro->id, automatica: false, forzar: true);
    expect($registro->revisionesIA()->count())->toBe(2);
});

test('sin clave de OpenAI no hace nada', function () {
    config(['services.openai.api_key' => null]);

    $this->artisan('survey123:revisar-ia-ejecutadas', ['--si' => true])->assertFailed();
});
