<?php

use App\Enums\ConclusionAuditoria;
use App\Exports\SurveyAuditoria\HojaAuditoriaExport;
use App\Livewire\Coordinador\SurveyAuditoria\SurveyRegistroShow;
use App\Livewire\Coordinador\SurveyAuditoria\SurveyRegistrosIndex;
use App\Models\DecisionAuditoria;
use App\Models\SurveyRegistro;
use App\Models\User;
use App\Services\survey123\AuditoriaSurveyRegistro;
use App\Services\survey123\ControlDeCorrecciones;
use App\Services\survey123\EliminadorDeRegistros;
use App\Services\survey123\RegistradorDeDecision;
use Database\Seeders\PermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

uses(RefreshDatabase::class);

/** @return array{0: User, 1: SurveyRegistro} un revisor y un registro auditado con hallazgos (le faltan las fotos) */
function revisorConRegistroAuditado(string $rol = 'Coordinador'): array
{
    test()->seed(PermissionsSeeder::class);
    Storage::fake('s3');

    $usuario = User::factory()->create();
    $usuario->assignRole($rol);

    $registro = SurveyRegistro::factory()->create(['company_id' => $usuario->company_id, 'orden_trabajo' => '700']);
    (new AuditoriaSurveyRegistro)->auditarYGuardar($registro);

    return [$usuario, $registro->fresh()];
}

function llavesDeCorrecciones(SurveyRegistro $registro): array
{
    return collect($registro->hallazgos)
        ->mapWithKeys(fn (array $h): array => [md5(($h['regla'] ?? '').'|'.($h['campo'] ?? '').'|'.($h['mensaje'] ?? '')) => $h])
        ->keys()->values()->all();
}

function conclusionDeLaFila(SurveyRegistro $registro): ?string
{
    $hoja = new HojaAuditoriaExport(SurveyRegistro::query());
    $fila = $hoja->map($registro->load(['ultimaRevisionIA', 'ultimaDecision']));

    return $fila[array_key_last($fila)];
}

test('se registra la primera ronda pidiendo correcciones, con la lista, el comentario y quién la pidió', function () {
    [$revisor, $registro] = revisorConRegistroAuditado();
    $llaves = llavesDeCorrecciones($registro);
    expect($llaves)->not->toBeEmpty();

    Livewire::actingAs($revisor)->test(SurveyRegistroShow::class, ['registro' => $registro])
        ->set('conclusion', 'aprobada_con_correcciones')->set('correccionesElegidas', [$llaves[0]])->set('comentarioDecision', 'Subir la foto del medidor')
        ->call('registrarDecision')->assertHasNoErrors();

    $decision = DecisionAuditoria::query()->firstOrFail();

    expect($decision->ronda)->toBe(1)
        ->and($decision->conclusion)->toBe(ConclusionAuditoria::AprobadaConCorrecciones)
        ->and($decision->correcciones)->toHaveCount(1)
        ->and($decision->correcciones[0]['mensaje'])->toBe(collect($registro->hallazgos)->first()['mensaje'])
        ->and($decision->comentario)->toBe('Subir la foto del medidor')
        ->and($decision->user_id)->toBe($revisor->id)
        ->and($decision->company_id)->toBe($revisor->company_id);
});

test('la segunda ronda cierra con «Se aprueba tras la corrección» y la primera queda en el historial', function () {
    [$revisor, $registro] = revisorConRegistroAuditado();
    $servicio = app(RegistradorDeDecision::class);

    $servicio->registrar($registro, ConclusionAuditoria::AprobadaConCorrecciones, [['regla' => 'fotos_minimas', 'mensaje' => 'Falta la foto del medidor']], null, $revisor->id);
    $servicio->registrar($registro, ConclusionAuditoria::AprobadaTrasCorreccion, [], 'Ya quedó corregida', $revisor->id);

    $rondas = $registro->decisiones()->get();

    expect($rondas->pluck('ronda')->all())->toBe([1, 2])
        ->and($rondas->pluck('conclusion')->all())->toBe([ConclusionAuditoria::AprobadaConCorrecciones, ConclusionAuditoria::AprobadaTrasCorreccion])
        ->and($registro->fresh()->ultimaDecision->ronda)->toBe(2);
});

test('«Se aprueba tras la corrección» solo se ofrece y se acepta si antes se pidieron correcciones', function () {
    [$revisor, $registro] = revisorConRegistroAuditado();
    $servicio = app(RegistradorDeDecision::class);

    expect($servicio->opcionesPara($registro))->not->toHaveKey('aprobada_tras_correccion');
    expect(fn () => $servicio->registrar($registro, ConclusionAuditoria::AprobadaTrasCorreccion, [], null, $revisor->id))->toThrow(ValidationException::class);

    $servicio->registrar($registro, ConclusionAuditoria::AprobadaConCorrecciones, [['mensaje' => 'Corregir algo']], null, $revisor->id);
    expect($servicio->opcionesPara($registro))->toHaveKey('aprobada_tras_correccion');

    // Una vez cerrada con otra decisión, ya no hay correcciones pendientes.
    $servicio->registrar($registro, ConclusionAuditoria::AprobadaTrasCorreccion, [], null, $revisor->id);
    expect($servicio->opcionesPara($registro))->not->toHaveKey('aprobada_tras_correccion');
});

test('pedir correcciones exige elegir al menos una y no aprobar exige el motivo', function () {
    [$revisor, $registro] = revisorConRegistroAuditado();
    $pantalla = Livewire::actingAs($revisor)->test(SurveyRegistroShow::class, ['registro' => $registro]);

    $pantalla->set('conclusion', 'aprobada_con_correcciones')->set('correccionesElegidas', [])->call('registrarDecision')
        ->assertHasErrors(['correccionesElegidas']);
    $pantalla->set('conclusion', 'no_aprobada')->set('comentarioDecision', '')->call('registrarDecision')
        ->assertHasErrors(['comentarioDecision']);
    $pantalla->set('conclusion', 'no_aprobada')->set('comentarioDecision', 'La suspensión no se ejecutó')->call('registrarDecision')
        ->assertHasNoErrors();

    expect(DecisionAuditoria::query()->count())->toBe(1);
});

test('no se acepta una conclusión inventada ni se deja vacía', function () {
    [$revisor, $registro] = revisorConRegistroAuditado();

    Livewire::actingAs($revisor)->test(SurveyRegistroShow::class, ['registro' => $registro])
        ->set('conclusion', 'muy_bien')->call('registrarDecision')->assertHasErrors(['conclusion'])
        ->set('conclusion', '')->call('registrarDecision')->assertHasErrors(['conclusion']);

    expect(DecisionAuditoria::query()->count())->toBe(0);
});

test('quien no puede revisar no registra decisiones ni ve el formulario', function () {
    [$lector, $registro] = revisorConRegistroAuditado('Lector');

    Livewire::actingAs($lector)->test(SurveyRegistroShow::class, ['registro' => $registro])
        ->assertDontSee('Registrar decisión')
        ->set('conclusion', 'aprobada')->call('registrarDecision')->assertForbidden();

    expect(DecisionAuditoria::query()->count())->toBe(0);
});

test('el detalle muestra la decisión vigente y el historial de rondas con sus correcciones', function () {
    [$revisor, $registro] = revisorConRegistroAuditado();
    $servicio = app(RegistradorDeDecision::class);
    $servicio->registrar($registro, ConclusionAuditoria::AprobadaConCorrecciones, [['mensaje' => 'Falta la foto de la fachada']], 'Revisar fachada', $revisor->id);
    $servicio->registrar($registro, ConclusionAuditoria::AprobadaTrasCorreccion, [], 'Quedó corregida', $revisor->id);

    Livewire::actingAs($revisor)->test(SurveyRegistroShow::class, ['registro' => $registro->fresh()])
        ->assertSee('Ronda 2: Se aprueba tras la corrección')
        ->assertSee('Historial de decisiones')->assertSee('Ronda 1 · Se aprueba solicitando correcciones')
        ->assertSee('Falta la foto de la fachada')->assertSee('Revisar fachada')->assertSee('Quedó corregida');
});

test('el detalle de un registro sin decisión lo indica', function () {
    [$revisor, $registro] = revisorConRegistroAuditado();

    Livewire::actingAs($revisor)->test(SurveyRegistroShow::class, ['registro' => $registro])
        ->assertSee('Sin decisión')->assertDontSee('Historial de decisiones');
});

test('la lista muestra la decisión de cada registro y se puede filtrar por ella', function () {
    [$revisor, $conCorrecciones] = revisorConRegistroAuditado();
    $aprobado = SurveyRegistro::factory()->create(['company_id' => $revisor->company_id]);
    $sinDecision = SurveyRegistro::factory()->create(['company_id' => $revisor->company_id]);
    $servicio = app(RegistradorDeDecision::class);
    $servicio->registrar($conCorrecciones, ConclusionAuditoria::AprobadaConCorrecciones, [['mensaje' => 'Corregir']], null, $revisor->id);
    $servicio->registrar($aprobado, ConclusionAuditoria::Aprobada, [], null, $revisor->id);

    $lista = Livewire::actingAs($revisor)->test(SurveyRegistrosIndex::class);
    $lista->assertSee('Se aprueba solicitando correcciones')->assertSee('Sin decisión');

    $lista->filterTable('decision', 'aprobada_con_correcciones')
        ->assertCanSeeTableRecords([$conCorrecciones])->assertCanNotSeeTableRecords([$aprobado, $sinDecision]);
    $lista->filterTable('decision', 'sin_decision')
        ->assertCanSeeTableRecords([$sinDecision])->assertCanNotSeeTableRecords([$conCorrecciones, $aprobado]);
});

test('el filtro usa la decisión vigente: tras cerrarla con la corrección, ya no cuenta como pendiente de corrección', function () {
    [$revisor, $registro] = revisorConRegistroAuditado();
    $servicio = app(RegistradorDeDecision::class);
    $servicio->registrar($registro, ConclusionAuditoria::AprobadaConCorrecciones, [['mensaje' => 'Corregir']], null, $revisor->id);
    $servicio->registrar($registro, ConclusionAuditoria::AprobadaTrasCorreccion, [], null, $revisor->id);

    Livewire::actingAs($revisor)->test(SurveyRegistrosIndex::class)
        ->filterTable('decision', 'aprobada_con_correcciones')->assertCanNotSeeTableRecords([$registro])
        ->filterTable('decision', 'aprobada_tras_correccion')->assertCanSeeTableRecords([$registro]);
});

test('el Excel usa la conclusión y el comentario de quien audita y, si no hay decisión, los deja vacíos', function () {
    [$revisor, $registro] = revisorConRegistroAuditado();

    expect(conclusionDeLaFila($registro))->toBeNull();

    app(RegistradorDeDecision::class)->registrar($registro, ConclusionAuditoria::NoAprobada, [], 'No cumple', $revisor->id);
    expect(conclusionDeLaFila($registro->fresh()))->toBe('No se aprueba');

    app(RegistradorDeDecision::class)->registrar($registro, ConclusionAuditoria::Aprobada, [], 'Se revisó de nuevo', $revisor->id);
    expect(conclusionDeLaFila($registro->fresh()))->toBe('Se aprueba');
});

test('el resumen del Excel es el comentario de quien audita y no el de la revisión automática', function () {
    [$revisor, $registro] = revisorConRegistroAuditado();
    $registro->revisionesIA()->create(['con_observaciones' => true, 'veredicto' => ['resumen' => 'TEXTO AUTOMATICO'], 'detalle_imagen' => 'high', 'instrucciones_hash' => sha1('x'), 'fotos' => 1, 'tokens_entrada' => 1, 'tokens_salida' => 1, 'modelo' => 'gpt-4o']);
    app(RegistradorDeDecision::class)->registrar($registro, ConclusionAuditoria::NoAprobada, [], 'Comentario del auditor', $revisor->id);

    $fila = (new HojaAuditoriaExport(SurveyRegistro::query()))->map($registro->fresh()->load(['ultimaRevisionIA', 'ultimaDecision']));

    expect($fila)->toContain('Comentario del auditor')->not->toContain('TEXTO AUTOMATICO');
});

test('la lista desplegable del Excel trae las cuatro opciones y coincide con las etiquetas de la plataforma', function () {
    expect(HojaAuditoriaExport::CONCLUSIONES)->toContain('Se aprueba tras la corrección')
        ->and(collect(ConclusionAuditoria::cases())->map->label()->all())->each->toBeIn(HojaAuditoriaExport::CONCLUSIONES);
});

test('al eliminar un registro se eliminan también sus decisiones', function () {
    [$revisor, $registro] = revisorConRegistroAuditado();
    app(RegistradorDeDecision::class)->registrar($registro, ConclusionAuditoria::Aprobada, [], null, $revisor->id);

    app(EliminadorDeRegistros::class)->eliminar(collect([$registro]), $revisor->id);

    expect(DecisionAuditoria::query()->count())->toBe(0);
});

// ── Corrección recibida: las correcciones se hacen en Survey123 y llegan con la sincronización ──

test('cada corrección pedida se muestra como pendiente mientras su regla siga en los hallazgos y como corregida cuando ya no', function () {
    [$revisor, $registro] = revisorConRegistroAuditado();
    $regla = collect($registro->hallazgos)->first()['regla'];
    $decision = app(RegistradorDeDecision::class)->registrar($registro, ConclusionAuditoria::AprobadaConCorrecciones, [
        ['regla' => $regla, 'mensaje' => 'Corregir lo primero'],
        ['regla' => 'regla_que_ya_no_aplica', 'mensaje' => 'Corregir lo segundo'],
        ['regla' => null, 'mensaje' => 'Algo sin regla'],
    ], null, $revisor->id);

    $estado = collect(app(ControlDeCorrecciones::class)->estadoDeCorrecciones($registro, $decision))->pluck('resuelta', 'mensaje');

    expect($estado['Corregir lo primero'])->toBeFalse()
        ->and($estado['Corregir lo segundo'])->toBeTrue()
        ->and($estado['Algo sin regla'])->toBeTrue();
});

test('el detalle muestra qué correcciones ya llegaron y cuáles siguen pendientes, y avisa que se corrige en Survey123', function () {
    [$revisor, $registro] = revisorConRegistroAuditado();
    $regla = collect($registro->hallazgos)->first()['regla'];
    app(RegistradorDeDecision::class)->registrar($registro, ConclusionAuditoria::AprobadaConCorrecciones, [
        ['regla' => $regla, 'mensaje' => 'Sigue pendiente'],
        ['regla' => 'regla_que_ya_no_aplica', 'mensaje' => 'Ya quedó resuelta'],
    ], null, $revisor->id);

    $detalle = Livewire::actingAs($revisor)->test(SurveyRegistroShow::class, ['registro' => $registro->fresh()]);
    $detalle->assertSee('1 de 2 ya corregidas')->assertSee('Corregida')->assertSee('Pendiente')
        ->assertSee('Todavía no ha llegado ningún cambio del técnico')->assertDontSee('Corrección recibida:');

    $registro->forceFill(['correccion_recibida_en' => now()])->saveQuietly();
    Livewire::actingAs($revisor)->test(SurveyRegistroShow::class, ['registro' => $registro->fresh()])
        ->assertSee('Corrección recibida:')->assertSee('el técnico envió cambios desde Survey123');
});

test('no hay seguimiento de correcciones si la última decisión no las pidió', function () {
    [$revisor, $registro] = revisorConRegistroAuditado();
    $servicio = app(RegistradorDeDecision::class);
    $servicio->registrar($registro, ConclusionAuditoria::AprobadaConCorrecciones, [['regla' => 'x', 'mensaje' => 'Corregir']], null, $revisor->id);
    $servicio->registrar($registro, ConclusionAuditoria::AprobadaTrasCorreccion, [], null, $revisor->id);

    Livewire::actingAs($revisor)->test(SurveyRegistroShow::class, ['registro' => $registro->fresh()])
        ->assertDontSee('Correcciones pedidas en la ronda');
});

test('al registrar una decisión nueva se borra la marca de corrección recibida', function () {
    [$revisor, $registro] = revisorConRegistroAuditado();
    $servicio = app(RegistradorDeDecision::class);
    $servicio->registrar($registro, ConclusionAuditoria::AprobadaConCorrecciones, [['mensaje' => 'Corregir']], null, $revisor->id);
    expect(app(ControlDeCorrecciones::class)->registrarCambio($registro->fresh()))->toBeTrue()
        ->and($registro->fresh()->correccion_recibida_en)->not->toBeNull();

    $servicio->registrar($registro->fresh(), ConclusionAuditoria::AprobadaTrasCorreccion, [], null, $revisor->id);

    expect($registro->fresh()->correccion_recibida_en)->toBeNull();
});

test('la ronda que cierra las correcciones guarda cuándo llegó la corrección y qué estaba resuelto al decidir', function () {
    [$revisor, $registro] = revisorConRegistroAuditado();
    $regla = collect($registro->hallazgos)->first()['regla'];
    $servicio = app(RegistradorDeDecision::class);
    $servicio->registrar($registro, ConclusionAuditoria::AprobadaConCorrecciones, [
        ['regla' => $regla, 'mensaje' => 'Sigue pendiente'],
        ['regla' => 'regla_que_ya_no_aplica', 'mensaje' => 'Ya quedó resuelta'],
    ], null, $revisor->id);

    $this->travelTo(now()->setDateTime(2026, 11, 20, 9, 30));
    app(ControlDeCorrecciones::class)->registrarCambio($registro->fresh());
    $this->travelBack();

    $cierre = $servicio->registrar($registro->fresh(), ConclusionAuditoria::AprobadaTrasCorreccion, [], 'Quedó corregida', $revisor->id)->fresh();

    expect($cierre->correccion_recibida_en->format('Y-m-d H:i'))->toBe('2026-11-20 09:30')
        ->and(collect($cierre->estado_correcciones)->pluck('resuelta', 'mensaje')->all())->toBe(['Sigue pendiente' => false, 'Ya quedó resuelta' => true])
        ->and($registro->fresh()->correccion_recibida_en)->toBeNull();

    // Lo guardado no cambia aunque después cambien los hallazgos del registro.
    $registro->forceFill(['hallazgos' => []])->saveQuietly();
    expect(collect($cierre->fresh()->estado_correcciones)->pluck('resuelta')->all())->toBe([false, true]);

    Livewire::actingAs($revisor)->test(SurveyRegistroShow::class, ['registro' => $registro->fresh()])
        ->assertSee('Al decidir, el técnico había enviado la corrección el 20/11/2026 09:30 am')
        ->assertSee('Pendiente: Sigue pendiente')->assertSee('Corregida: Ya quedó resuelta');
});

test('si se decide sin que haya llegado la corrección, la ronda lo deja dicho', function () {
    [$revisor, $registro] = revisorConRegistroAuditado();
    $servicio = app(RegistradorDeDecision::class);
    $servicio->registrar($registro, ConclusionAuditoria::AprobadaConCorrecciones, [['regla' => 'x', 'mensaje' => 'Corregir']], null, $revisor->id);

    $cierre = $servicio->registrar($registro->fresh(), ConclusionAuditoria::NoAprobada, [], 'No corrigió', $revisor->id)->fresh();

    expect($cierre->correccion_recibida_en)->toBeNull()
        ->and($cierre->estado_correcciones)->toHaveCount(1);

    Livewire::actingAs($revisor)->test(SurveyRegistroShow::class, ['registro' => $registro->fresh()])
        ->assertSee('Al decidir, no había llegado ningún cambio del técnico.');
});

test('las rondas que no siguen a un pedido de correcciones no guardan seguimiento', function () {
    [$revisor, $registro] = revisorConRegistroAuditado();
    $servicio = app(RegistradorDeDecision::class);

    $primera = $servicio->registrar($registro, ConclusionAuditoria::Aprobada, [], null, $revisor->id)->fresh();
    $segunda = $servicio->registrar($registro->fresh(), ConclusionAuditoria::NoAprobada, [], 'Cambio', $revisor->id)->fresh();

    expect($primera->estado_correcciones)->toBeNull()->and($primera->correccion_recibida_en)->toBeNull()
        ->and($segunda->estado_correcciones)->toBeNull()->and($segunda->correccion_recibida_en)->toBeNull();
});

test('la lista muestra «Corrección recibida» y se puede filtrar entre las recibidas y las que siguen esperando', function () {
    [$revisor, $recibida] = revisorConRegistroAuditado();
    $esperando = SurveyRegistro::factory()->create(['company_id' => $revisor->company_id]);
    $otra = SurveyRegistro::factory()->create(['company_id' => $revisor->company_id]);
    $servicio = app(RegistradorDeDecision::class);
    $servicio->registrar($recibida, ConclusionAuditoria::AprobadaConCorrecciones, [['mensaje' => 'Corregir']], null, $revisor->id);
    $servicio->registrar($esperando, ConclusionAuditoria::AprobadaConCorrecciones, [['mensaje' => 'Corregir']], null, $revisor->id);
    $servicio->registrar($otra, ConclusionAuditoria::Aprobada, [], null, $revisor->id);
    app(ControlDeCorrecciones::class)->registrarCambio($recibida->fresh());

    $lista = Livewire::actingAs($revisor)->test(SurveyRegistrosIndex::class);
    $lista->assertSee('Corrección recibida');

    $lista->filterTable('decision', 'correccion_recibida')
        ->assertCanSeeTableRecords([$recibida])->assertCanNotSeeTableRecords([$esperando, $otra]);
    $lista->filterTable('decision', 'esperando_correccion')
        ->assertCanSeeTableRecords([$esperando])->assertCanNotSeeTableRecords([$recibida, $otra]);
});

test('en el detalle la decisión va en el panel lateral, antes que la revisión de las fotos', function () {
    [$revisor, $registro] = revisorConRegistroAuditado();

    Livewire::actingAs($revisor)->test(SurveyRegistroShow::class, ['registro' => $registro])
        ->assertSeeInOrder(['Decisión de la auditoría', 'Registrar decisión', 'Revisión de fotos']);
});

test('la lista principal muestra las ejecutadas y la otra vista las no ejecutadas, con el motivo y el conteo sin decisión', function () {
    [$revisor] = revisorConRegistroAuditado();
    $ejecutada = SurveyRegistro::factory()->create(['company_id' => $revisor->company_id, 'suspension_ejecutada' => true]);
    $sinDato = SurveyRegistro::factory()->create(['company_id' => $revisor->company_id, 'suspension_ejecutada' => null]);
    $noEjecutada = SurveyRegistro::factory()->create(['company_id' => $revisor->company_id, 'suspension_ejecutada' => false, 'motivo_no_ejecucion' => 'predio_cerrado']);

    Livewire::actingAs($revisor)->test(SurveyRegistrosIndex::class)
        ->assertSet('vista', 'ejecutadas')
        ->assertCanSeeTableRecords([$ejecutada, $sinDato])->assertCanNotSeeTableRecords([$noEjecutada])
        ->assertTableColumnHidden('motivo_no_ejecucion')
        ->assertSeeInOrder(['Ejecutadas', '3 sin decisión', 'No ejecutadas', '1 sin decisión'])
        ->assertSeeHtml('aria-current="page"')
        ->assertSeeHtml('border-t-green-600');

    Livewire::withQueryParams(['vista' => 'no_ejecutadas'])->actingAs($revisor)->test(SurveyRegistrosIndex::class)
        ->assertCanSeeTableRecords([$noEjecutada])->assertCanNotSeeTableRecords([$ejecutada, $sinDato])
        ->assertTableColumnVisible('motivo_no_ejecucion')
        ->assertSee('Predio cerrado o desocupado')
        ->assertSeeHtml('border-t-amber-500');

    Livewire::withQueryParams(['vista' => 'cualquier-cosa'])->actingAs($revisor)->test(SurveyRegistrosIndex::class)
        ->assertSet('vista', 'ejecutadas');
});

test('con una decisión final el registro queda cerrado: no se ofrece el formulario ni se habla de rondas', function () {
    [$revisor, $registro] = revisorConRegistroAuditado();
    app(RegistradorDeDecision::class)->registrar($registro, ConclusionAuditoria::Aprobada, [], 'Todo en orden', $revisor->id);

    Livewire::actingAs($revisor)->test(SurveyRegistroShow::class, ['registro' => $registro->fresh()])
        ->assertSee('Registro cerrado con la decisión «Se aprueba»')
        ->assertSee('Todo en orden')
        ->assertSee('Cambiar decisión')
        ->assertDontSee('Registrar decisión')
        ->assertDontSee('Ronda 1');
});

test('pedir correcciones no cierra el registro: el formulario sigue abierto para la segunda decisión', function () {
    [$revisor, $registro] = revisorConRegistroAuditado();
    app(RegistradorDeDecision::class)->registrar($registro, ConclusionAuditoria::AprobadaConCorrecciones, [['mensaje' => 'Falta la foto de la fachada']], null, $revisor->id);

    Livewire::actingAs($revisor)->test(SurveyRegistroShow::class, ['registro' => $registro->fresh()])
        ->assertSee('Registrar decisión')
        ->assertDontSee('Cambiar decisión');
});

test('cambiar una decisión final exige el motivo y deja la anterior en el historial', function () {
    [$revisor, $registro] = revisorConRegistroAuditado();
    app(RegistradorDeDecision::class)->registrar($registro, ConclusionAuditoria::Aprobada, [], null, $revisor->id);

    $pantalla = Livewire::actingAs($revisor)->test(SurveyRegistroShow::class, ['registro' => $registro->fresh()])
        ->call('cambiarDecision')
        ->assertSee('Estás cambiando una decisión ya registrada')
        ->assertSee('Registrar decisión');

    $pantalla->set('conclusion', 'no_aprobada')->set('comentarioDecision', 'La foto del medidor es de otra visita')->call('registrarDecision')
        ->assertHasNoErrors()
        ->assertSee('Registro cerrado con la decisión «No se aprueba»')
        ->assertSee('Ronda 2: No se aprueba');

    expect($registro->decisiones()->pluck('conclusion')->all())->toBe([ConclusionAuditoria::Aprobada, ConclusionAuditoria::NoAprobada]);

    $sinMotivo = Livewire::actingAs($revisor)->test(SurveyRegistroShow::class, ['registro' => $registro->fresh()])
        ->call('cambiarDecision')->set('conclusion', 'aprobada')->call('registrarDecision');
    $sinMotivo->assertHasErrors(['comentarioDecision']);
    expect(DecisionAuditoria::query()->count())->toBe(2);
});

test('cancelar el cambio vuelve a mostrar la decisión cerrada', function () {
    [$revisor, $registro] = revisorConRegistroAuditado();
    app(RegistradorDeDecision::class)->registrar($registro, ConclusionAuditoria::Aprobada, [], null, $revisor->id);

    Livewire::actingAs($revisor)->test(SurveyRegistroShow::class, ['registro' => $registro->fresh()])
        ->call('cambiarDecision')->set('conclusion', 'no_aprobada')
        ->call('cancelarCambioDeDecision')
        ->assertSet('conclusion', '')
        ->assertSee('Cambiar decisión')
        ->assertDontSee('Registrar decisión');
});

test('el servicio también exige el motivo al cambiar una decisión final', function () {
    [$revisor, $registro] = revisorConRegistroAuditado();
    $servicio = app(RegistradorDeDecision::class);
    $servicio->registrar($registro, ConclusionAuditoria::Aprobada, [], null, $revisor->id);

    expect(fn () => $servicio->registrar($registro, ConclusionAuditoria::Aprobada, [], '  ', $revisor->id))
        ->toThrow(ValidationException::class, 'Escribe el motivo por el que cambias la decisión.');
});

test('quien solo puede ver no tiene el botón de cambiar la decisión', function () {
    [$lector, $registro] = revisorConRegistroAuditado('Lector');
    $revisor = User::factory()->create(['company_id' => $lector->company_id]);
    $revisor->assignRole('Coordinador');
    app(RegistradorDeDecision::class)->registrar($registro, ConclusionAuditoria::Aprobada, [], null, $revisor->id);

    Livewire::actingAs($lector)->test(SurveyRegistroShow::class, ['registro' => $registro->fresh()])
        ->assertSee('Registro cerrado con la decisión «Se aprueba»')
        ->assertDontSee('Cambiar decisión')
        ->call('cambiarDecision')->assertForbidden();
});

test('el motivo de no ejecución muestra lo que reportó el técnico y no un motivo de la sugerencia', function () {
    [$revisor, $registro] = revisorConRegistroAuditado();
    $registro->forceFill(['suspension_ejecutada' => false, 'motivo_no_ejecucion' => 'predio_cerrado'])->save();
    (new AuditoriaSurveyRegistro)->auditarYGuardar($registro);
    $registro = $registro->fresh();
    $ultimoMotivo = collect($registro->hallazgos)->last()['mensaje'];

    $html = Livewire::actingAs($revisor)->test(SurveyRegistroShow::class, ['registro' => $registro])->html();
    $datos = substr($html, strpos($html, 'Motivo de no ejecución'), 400);

    expect($registro->hallazgos)->not->toBeEmpty()
        ->and($datos)->toContain('Predio cerrado o desocupado')
        ->and($datos)->not->toContain($ultimoMotivo);
});
