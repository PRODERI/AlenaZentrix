<?php

use App\Enums\EstadoSurveyRegistro;
use App\Livewire\Coordinador\SurveyAuditoria\SurveyRegistroShow;
use App\Models\Company;
use App\Models\RevisionFotosIA;
use App\Models\SurveyAdjunto;
use App\Models\SurveyRegistro;
use App\Models\User;
use App\Services\survey123\RevisorFotosIA;
use Database\Seeders\PermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function usuarioDeRevisionIA(string $rol): User
{
    test()->seed(PermissionsSeeder::class);
    $user = User::factory()->create(['company_id' => Company::factory()->create()->id]);
    $user->assignRole($rol);

    return $user;
}

function registroConFotoParaIA(User $user): SurveyRegistro
{
    Storage::fake('s3');
    $registro = SurveyRegistro::factory()->create(['company_id' => $user->company_id, 'estado' => EstadoSurveyRegistro::Pendiente]);
    Storage::disk('s3')->put('survey123/x/foto.jpg', 'bytes-de-foto');
    SurveyAdjunto::query()->create([
        'survey_registro_id' => $registro->id, 'attachment_id' => 1, 'campo' => 'foto_fachada',
        'nombre' => 'foto.jpg', 'ruta' => 'survey123/x/foto.jpg', 'hash' => sha1('foto'),
    ]);

    return $registro;
}

function respuestaIAConResumen(string $resumen): array
{
    $veredicto = [
        'fotos' => [['numero' => 1, 'campo_declarado' => 'foto_fachada', 'muestra' => 'fachada', 'coincide_con_campo' => true, 'calidad' => 'buena', 'observacion' => '']],
        'fotos_repetidas' => false,
        'suspension_visible' => null,
        'datos_leidos' => ['contrato' => null, 'serie_medidor' => null, 'lectura_medidor' => null, 'contrato_coincide' => null, 'serie_coincide' => null, 'lectura_coincide' => null],
        'hallazgos' => [],
        'resumen' => $resumen,
    ];

    return ['choices' => [['message' => ['content' => json_encode($veredicto)]]], 'usage' => ['prompt_tokens' => 1000, 'completion_tokens' => 100]];
}

test('revisar y guardar conserva el veredicto, el modelo y el costo sin tocar la auditoría', function () {
    config(['services.openai.api_key' => 'clave-de-prueba', 'services.openai.modelo' => 'gpt-4o']);
    Http::fake(['api.openai.com/*' => Http::response(respuestaIAConResumen('Todo en orden.'))]);
    $user = usuarioDeRevisionIA('Coordinador');
    $registro = registroConFotoParaIA($user);
    $hallazgosAntes = $registro->hallazgos;

    $revision = app(RevisorFotosIA::class)->revisarYGuardar($registro, $user->id);

    expect($revision->exists)->toBeTrue()
        ->and($revision->modelo)->toBe('gpt-4o')
        ->and($revision->veredicto['resumen'])->toBe('Todo en orden.')
        ->and($revision->fotos)->toBe(1)
        ->and($revision->tokens_entrada)->toBe(1000)
        ->and($revision->costo_usd)->toEqualWithDelta(1000 / 1e6 * 2.5 + 100 / 1e6 * 10, 0.00001)
        ->and($revision->user_id)->toBe($user->id)
        ->and($revision->instrucciones_hash)->toBe(sha1(RevisorFotosIA::INSTRUCCIONES_RECOMENDADAS))
        ->and($registro->fresh()->estado)->toBe(EstadoSurveyRegistro::Pendiente)
        ->and($registro->fresh()->hallazgos)->toBe($hallazgosAntes);
});

test('el detalle ofrece revisar con IA a quien puede revisar y dice que aún no hay revisión', function () {
    $user = usuarioDeRevisionIA('Coordinador');
    $registro = registroConFotoParaIA($user);

    $this->actingAs($user)->get(route('operaciones.survey-auditoria.show', $registro))
        ->assertOk()
        ->assertSee('Revisión de fotos')
        ->assertSee('Todavía no se han revisado las fotos.')
        ->assertSee('Revisar fotos');
});

test('quien no puede revisar ve la sugerencia pero no el botón', function () {
    $user = usuarioDeRevisionIA('Legal');
    $registro = registroConFotoParaIA($user);

    $this->actingAs($user)->get(route('operaciones.survey-auditoria.show', $registro))
        ->assertOk()
        ->assertSee('Todavía no se han revisado las fotos.')
        ->assertDontSee('Revisar fotos');

    Livewire::actingAs($user)->test(SurveyRegistroShow::class, ['registro' => $registro])->call('revisarConIA')->assertForbidden();
    expect(RevisionFotosIA::query()->count())->toBe(0);
});

test('el botón guarda la revisión y el detalle muestra la última', function () {
    config(['services.openai.api_key' => 'clave-de-prueba']);
    $user = usuarioDeRevisionIA('Coordinador');
    $registro = registroConFotoParaIA($user);

    Http::fake(['api.openai.com/*' => Http::sequence()
        ->push(respuestaIAConResumen('Primera revisión.'))
        ->push(respuestaIAConResumen('Segunda revisión.'))]);

    $componente = Livewire::actingAs($user)->test(SurveyRegistroShow::class, ['registro' => $registro]);

    $componente->call('revisarConIA')->assertSee('Primera revisión.')->assertSee('Volver a revisar');
    $componente->call('revisarConIA')->assertSee('Segunda revisión.')->assertDontSee('Primera revisión.');

    expect(RevisionFotosIA::query()->where('survey_registro_id', $registro->id)->count())->toBe(2);
});

test('si la IA falla no se guarda nada y la pantalla sigue funcionando', function () {
    config(['services.openai.api_key' => 'clave-de-prueba']);
    Http::fake(['api.openai.com/*' => Http::response(['error' => ['message' => 'Rate limit']], 429)]);
    $user = usuarioDeRevisionIA('Coordinador');
    $registro = registroConFotoParaIA($user);

    Livewire::actingAs($user)->test(SurveyRegistroShow::class, ['registro' => $registro])
        ->call('revisarConIA')
        ->assertOk()
        ->assertSee('Todavía no se han revisado las fotos.');

    expect(RevisionFotosIA::query()->count())->toBe(0);
});

test('un registro sin fotos no ofrece la revisión con IA', function () {
    $user = usuarioDeRevisionIA('Coordinador');
    $registro = SurveyRegistro::factory()->create(['company_id' => $user->company_id]);

    $this->actingAs($user)->get(route('operaciones.survey-auditoria.show', $registro))
        ->assertOk()
        ->assertDontSee('Revisar fotos');
});

function registroConRevisionParaEvaluar(User $user): SurveyRegistro
{
    $registro = registroConFotoParaIA($user);
    $registro->revisionesIA()->create([
        'modelo' => 'gpt-4o', 'detalle_imagen' => 'high', 'instrucciones_hash' => sha1('x'),
        'veredicto' => json_decode(respuestaIAConResumen('Revisión a evaluar.')['choices'][0]['message']['content'], true),
        'fotos' => 1, 'tokens_entrada' => 1, 'tokens_salida' => 1,
    ]);

    return $registro;
}

test('una persona marca si está de acuerdo con la revisión de la IA y deja un comentario', function () {
    $user = usuarioDeRevisionIA('Coordinador');
    $registro = registroConRevisionParaEvaluar($user);

    Livewire::actingAs($user)->test(SurveyRegistroShow::class, ['registro' => $registro])
        ->assertSee('¿Qué opinas de esta revisión?')
        ->set('comentarioEvaluacion', 'Acertó con las fotos repetidas.')
        ->call('evaluarRevisionIA', 'de_acuerdo')
        ->assertSee('De acuerdo con la revisión')
        ->assertSee('Acertó con las fotos repetidas.');

    $revision = $registro->revisionesIA()->first();

    expect($revision->evaluacion)->toBe('de_acuerdo')
        ->and($revision->comentario_evaluacion)->toBe('Acertó con las fotos repetidas.')
        ->and($revision->evaluado_por)->toBe($user->id)
        ->and($revision->evaluado_en)->not->toBeNull();
});

test('en desacuerdo se guarda sin comentario y se puede cambiar la opinión', function () {
    $user = usuarioDeRevisionIA('Coordinador');
    $registro = registroConRevisionParaEvaluar($user);

    Livewire::actingAs($user)->test(SurveyRegistroShow::class, ['registro' => $registro])
        ->call('evaluarRevisionIA', 'en_desacuerdo')
        ->assertSee('En desacuerdo con la revisión')
        ->call('reabrirEvaluacionIA')
        ->assertSee('¿Qué opinas de esta revisión?');

    expect($registro->revisionesIA()->first()->evaluacion)->toBeNull()
        ->and($registro->revisionesIA()->first()->comentario_evaluacion)->toBeNull();
});

test('solo quien puede revisar da su opinión y no se aceptan valores inventados', function () {
    $legal = usuarioDeRevisionIA('Legal');
    $registro = registroConRevisionParaEvaluar($legal);

    Livewire::actingAs($legal)->test(SurveyRegistroShow::class, ['registro' => $registro])
        ->assertSee('Todavía nadie ha dado su opinión')
        ->assertDontSee('De acuerdo')
        ->call('evaluarRevisionIA', 'de_acuerdo')->assertForbidden();

    $coordinador = usuarioDeRevisionIA('Coordinador');
    $propio = registroConRevisionParaEvaluar($coordinador);

    Livewire::actingAs($coordinador)->test(SurveyRegistroShow::class, ['registro' => $propio])
        ->call('evaluarRevisionIA', 'quizas');

    expect(RevisionFotosIA::query()->whereNotNull('evaluacion')->count())->toBe(0);
});

test('la opinión es de cada revisión: una nueva revisión empieza sin evaluar', function () {
    config(['services.openai.api_key' => 'clave-de-prueba']);
    Http::fake(['api.openai.com/*' => Http::response(respuestaIAConResumen('Nueva revisión.'))]);
    $user = usuarioDeRevisionIA('Coordinador');
    $registro = registroConRevisionParaEvaluar($user);

    $componente = Livewire::actingAs($user)->test(SurveyRegistroShow::class, ['registro' => $registro]);
    $componente->call('evaluarRevisionIA', 'de_acuerdo')->call('revisarConIA')
        ->assertSee('Nueva revisión.')->assertSee('¿Qué opinas de esta revisión?');

    expect(RevisionFotosIA::query()->whereNotNull('evaluacion')->count())->toBe(1)
        ->and(RevisionFotosIA::query()->count())->toBe(2);
});

test('la IA recibe la categoría, la actividad y las series de la sonda y del Caps, y el esquema acepta sonda y Caps', function () {
    config(['services.openai.api_key' => 'clave-de-prueba', 'services.openai.modelo' => 'gpt-4o']);
    Http::fake(['api.openai.com/*' => Http::response(respuestaIAConResumen('Todo en orden.'))]);
    $user = usuarioDeRevisionIA('Coordinador');
    $registro = registroConFotoParaIA($user);
    $registro->update(['metodo_suspension' => 'sonda_cts', 'serie_sonda' => '11', 'serie_caps' => '119', 'suspension_ejecutada' => true]);
    SurveyAdjunto::query()->where('survey_registro_id', $registro->id)->update(['campo' => 'foto_caps_suspension']);

    app(RevisorFotosIA::class)->revisar($registro->fresh());

    Http::assertSent(function ($peticion): bool {
        $texto = json_encode($peticion->data()['messages'][1]['content'], JSON_UNESCAPED_UNICODE);
        $esquema = $peticion->data()['response_format']['json_schema']['schema']['properties'];

        return str_contains($texto, '- Serie de la sonda: 11')
            && str_contains($texto, '- Serie del Caps: 119')
            && str_contains($texto, '- Categoría:')
            && str_contains($texto, '- Actividad:')
            && in_array('caps', $esquema['fotos']['items']['properties']['muestra']['enum'], true)
            && array_key_exists('caps_coincide', $esquema['datos_leidos']['properties'])
            && in_array('caps_coincide', $esquema['datos_leidos']['required'], true);
    });
});

test('las instrucciones recomendadas cubren la sonda, el Caps, los tres momentos de la actividad y el caso no ejecutada', function () {
    $prompt = RevisorFotosIA::INSTRUCCIONES_RECOMENDADAS;

    foreach (['foto_sonda_suspension', 'foto_caps_suspension', 'foto_actividad1', 'foto_actividad2', 'foto_actividad3', 'taponamiento_multifamiliar', 'Si no se ejecutó', 'RECUADRO ROJO se omiten', 'ÚLTIMO renglón', 'O.T. No.', 'CONCLUSIÓN SUGERIDA'] as $clave) {
        expect($prompt)->toContain($clave);
    }
});
