<?php

use App\Enums\ConclusionAuditoria;
use App\Livewire\Coordinador\SurveyAuditoria\SurveyRegistroShow;
use App\Models\RevisionFotosIA;
use App\Models\SurveyRegistro;
use App\Models\User;
use App\Services\survey123\RegistradorDeDecision;
use App\Services\survey123\RevisorFotosIA;
use App\Services\survey123\SugerenciaDeDecision;
use Database\Seeders\PermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function registroConHallazgos(array $hallazgos): SurveyRegistro
{
    return SurveyRegistro::factory()->create(['hallazgos' => $hallazgos]);
}

function sugerirPara(SurveyRegistro $registro, array $veredicto = [], bool $conRevision = true): array
{
    $revision = $conRevision ? $registro->revisionesIA()->create([
        'modelo' => 'gpt-4o', 'detalle_imagen' => 'high', 'instrucciones_hash' => sha1('x'), 'veredicto' => $veredicto,
        'fotos' => 1, 'tokens_entrada' => 10, 'tokens_salida' => 5,
    ]) : null;

    return app(SugerenciaDeDecision::class)->sugerir($registro->fresh(), $revision, array_keys(app(RegistradorDeDecision::class)->opcionesPara($registro)));
}

test('con un error de la auditoría se sugiere no aprobar', function () {
    $s = sugerirPara(registroConHallazgos([['regla' => 'x', 'severidad' => 'error', 'campo' => 'a', 'mensaje' => 'Falta la serie.']]), conRevision: false);

    expect($s['conclusion'])->toBe(ConclusionAuditoria::NoAprobada)
        ->and($s['motivos'])->toBe(['Falta la serie.'])
        ->and($s['hay_revision_ia'])->toBeFalse()
        ->and($s['ia'])->toBeNull();
});

test('un error que solo trae la IA también pesa', function () {
    $s = sugerirPara(registroConHallazgos([]), ['hallazgos' => [['severidad' => 'error', 'detalle' => 'Foto repetida.']]]);

    expect($s['conclusion'])->toBe(ConclusionAuditoria::NoAprobada)->and($s['motivos'])->toBe(['Revisión de fotos: Foto repetida.']);
});

test('con solo alertas se sugiere aprobar pidiendo correcciones', function () {
    $s = sugerirPara(registroConHallazgos([['regla' => 'x', 'severidad' => 'alerta', 'campo' => 'a', 'mensaje' => 'Hay fotos repetidas.']]), conRevision: false);

    expect($s['conclusion'])->toBe(ConclusionAuditoria::AprobadaConCorrecciones);
});

test('sin hallazgos se sugiere aprobar', function () {
    $s = sugerirPara(registroConHallazgos([]), ['hallazgos' => [['severidad' => 'info', 'detalle' => 'Todo bien.']]]);

    expect($s['conclusion'])->toBe(ConclusionAuditoria::Aprobada)->and($s['motivos'])->toBe([]);
});

test('la opinión de la IA se muestra y avisa cuando no coincide con la regla', function () {
    $registro = registroConHallazgos([['regla' => 'x', 'severidad' => 'error', 'campo' => 'a', 'mensaje' => 'Falta la serie.']]);
    $s = sugerirPara($registro, ['conclusion_sugerida' => 'aprobada', 'razon_conclusion' => 'Las fotos se ven bien.']);

    expect($s['conclusion'])->toBe(ConclusionAuditoria::NoAprobada)
        ->and($s['ia'])->toBe(['conclusion' => ConclusionAuditoria::Aprobada, 'razon' => 'Las fotos se ven bien.'])
        ->and($s['coincide'])->toBeFalse();
});

test('el botón deja elegida la conclusión sugerida sin registrar nada', function () {
    test()->seed(PermissionsSeeder::class);
    Storage::fake('s3');
    $revisor = User::factory()->create();
    $revisor->assignRole('Coordinador');
    $registro = SurveyRegistro::factory()->create(['company_id' => $revisor->company_id, 'hallazgos' => [['regla' => 'x', 'severidad' => 'error', 'campo' => 'a', 'mensaje' => 'Falta la serie.']]]);

    Livewire::actingAs($revisor)->test(SurveyRegistroShow::class, ['registro' => $registro])
        ->assertSee('Sugerencia de la auditoría')
        ->assertSee('Usar esta sugerencia')
        ->call('usarSugerencia')
        ->assertSet('conclusion', 'no_aprobada');

    expect($registro->decisiones()->count())->toBe(0);
});

test('las repetidas se quitan, lo ilegible o de la actividad baja a alerta, y lo que compara datos o una foto obligatoria se queda como error', function () {
    $resultado = RevisorFotosIA::bajarCorregibles([
        ['severidad' => 'error', 'detalle' => 'Foto 1 (foto_medidor): está en un campo incorrecto, no muestra un medidor.'],
        ['severidad' => 'error', 'detalle' => 'La foto 3 es repetida de la foto 1.'],
        ['severidad' => 'error', 'detalle' => 'Foto 2 (foto_medidor): la serie no se alcanza a leer.'],
        ['severidad' => 'error', 'detalle' => 'Foto 6 (foto_actividad1): no muestra la actividad.'],
        ['severidad' => 'error', 'detalle' => 'Foto 4 (foto_ivt): el contrato del IVT es 1234 y se reportó 5678.'],
        ['severidad' => 'info', 'detalle' => 'Fotos casi iguales sin importancia.'],
    ]);

    expect(array_column($resultado, 'severidad'))->toBe(['error', 'alerta', 'alerta', 'error'])
        ->and($resultado[3]['detalle'])->toContain('contrato del IVT');
});

test('lo que la IA lee y no coincide, o una suspensión que no se ve, se sugiere como no aprobada', function () {
    $registro = SurveyRegistro::factory()->create(['hallazgos' => [], 'suspension_ejecutada' => true]);

    expect(sugerirPara($registro, ['datos_leidos' => ['contrato_coincide' => false]])['conclusion'])->toBe(ConclusionAuditoria::NoAprobada)
        ->and(sugerirPara($registro, ['suspension_visible' => false])['conclusion'])->toBe(ConclusionAuditoria::NoAprobada)
        ->and(sugerirPara($registro, ['suspension_visible' => true, 'datos_leidos' => ['serie_coincide' => null]])['conclusion'])->toBe(ConclusionAuditoria::Aprobada);
});

test('la serie de la sonda o del Caps que no coincide es grave y la revisión lo cuenta como observación', function () {
    $registro = SurveyRegistro::factory()->create(['hallazgos' => []]);
    $veredicto = ['datos_leidos' => ['sonda_coincide' => true, 'caps_coincide' => false]];

    expect(sugerirPara($registro, $veredicto)['conclusion'])->toBe(ConclusionAuditoria::NoAprobada)
        ->and(RevisionFotosIA::hayObservaciones($veredicto))->toBeTrue()
        ->and(RevisionFotosIA::hayObservaciones(['datos_leidos' => ['sonda_coincide' => null, 'caps_coincide' => true]]))->toBeFalse();
});

test('la serie de la sonda son los dos primeros dígitos: si se ve 119 y se reportó 11, coincide', function () {
    $registro = SurveyRegistro::factory()->create(['serie_sonda' => '11', 'serie_caps' => '119']);
    $veredicto = [
        'datos_leidos' => ['serie_sonda' => '119', 'serie_caps' => null, 'sonda_coincide' => false, 'caps_coincide' => null],
        'hallazgos' => [
            ['severidad' => 'error', 'detalle' => 'Foto 8 (foto_sonda_suspension): el número de sonda no coincide con el reportado. Se ve 119, se reportó 11.'],
            ['severidad' => 'alerta', 'detalle' => 'Foto 3 repetida.'],
        ],
    ];

    $corregido = RevisorFotosIA::corregirSeriesDeSondaYCaps($veredicto, $registro);

    expect($corregido['datos_leidos']['sonda_coincide'])->toBeTrue()
        ->and(array_column($corregido['hallazgos'], 'detalle'))->toBe(['Foto 3 repetida.']);
});

test('un número que no empieza por la serie de la sonda sigue siendo un error', function () {
    $registro = SurveyRegistro::factory()->create(['serie_sonda' => '11', 'serie_caps' => '119']);
    $veredicto = [
        'datos_leidos' => ['serie_sonda' => '779', 'sonda_coincide' => false],
        'hallazgos' => [['severidad' => 'error', 'detalle' => 'El número de la sonda no coincide.']],
    ];

    expect(RevisorFotosIA::corregirSeriesDeSondaYCaps($veredicto, $registro))->toBe($veredicto);
});

test('la serie del Caps se compara sin la letra C: se ve C119 y se reportó 119, coincide', function () {
    $registro = SurveyRegistro::factory()->create(['serie_sonda' => '11', 'serie_caps' => '119']);
    $veredicto = [
        'datos_leidos' => ['serie_sonda' => null, 'serie_caps' => 'C119', 'sonda_coincide' => null, 'caps_coincide' => false],
        'hallazgos' => [['severidad' => 'error', 'detalle' => 'Foto 5 (foto_caps_suspension): el número del Caps no coincide. Se ve C119, se reportó 119.']],
    ];

    $corregido = RevisorFotosIA::corregirSeriesDeSondaYCaps($veredicto, $registro);

    expect($corregido['datos_leidos']['caps_coincide'])->toBeTrue()->and($corregido['hallazgos'])->toBe([]);

    $otro = ['datos_leidos' => ['serie_caps' => 'C120', 'caps_coincide' => false], 'hallazgos' => [['severidad' => 'error', 'detalle' => 'El Caps no coincide.']]];
    expect(RevisorFotosIA::corregirSeriesDeSondaYCaps($otro, $registro))->toBe($otro);
});

test('las fotos repetidas o parecidas no cuentan para la sugerencia, y el IVT o la actividad incoherente sí son graves', function () {
    $repetidas = registroConHallazgos([['regla' => 'fotos_repetidas', 'severidad' => 'error', 'campo' => 'fotos', 'mensaje' => 'Hay fotos repetidas.'], ['regla' => 'fotos_parecidas', 'severidad' => 'alerta', 'campo' => 'fotos', 'mensaje' => 'Fotos parecidas.']]);

    expect(sugerirPara($repetidas, conRevision: false)['conclusion'])->toBe(ConclusionAuditoria::Aprobada)
        ->and(sugerirPara(registroConHallazgos([]), ['datos_leidos' => ['ivt_coincide' => false]])['conclusion'])->toBe(ConclusionAuditoria::NoAprobada)
        ->and(sugerirPara(registroConHallazgos([]), ['actividad_coherente' => false])['conclusion'])->toBe(ConclusionAuditoria::NoAprobada);
});

test('en el IVT, leer 45 cuando se reportó 145 es una alerta de letra manuscrita y no un error', function () {
    $veredicto = [
        'datos_leidos' => ['ivt_coincide' => false],
        'hallazgos' => [
            ['severidad' => 'error', 'detalle' => 'Foto 6 (foto_ivt): La serie del Caps reportada es 145 y se lee 45 en el IVT.'],
            ['severidad' => 'error', 'detalle' => 'Foto 3 (foto_medidor): la lectura es 1060 y se reportó 1600.'],
        ],
    ];

    $corregido = RevisorFotosIA::corregirLecturasDelIvt($veredicto);

    expect(array_column($corregido['hallazgos'], 'severidad'))->toBe(['alerta', 'error'])
        ->and($corregido['hallazgos'][0]['detalle'])->toContain('letra manuscrita')
        ->and($corregido['datos_leidos']['ivt_coincide'])->toBeNull()
        ->and(sugerirPara(registroConHallazgos([]), ['hallazgos' => [$corregido['hallazgos'][0]], 'datos_leidos' => $corregido['datos_leidos']])['conclusion'])
        ->toBe(ConclusionAuditoria::AprobadaConCorrecciones);
});

test('en el IVT, un número claramente distinto sigue siendo error', function () {
    $veredicto = ['datos_leidos' => ['ivt_coincide' => false], 'hallazgos' => [['severidad' => 'error', 'detalle' => 'Foto 6 (foto_ivt): el contrato del IVT es 291528 y se reportó 845001.']]];

    expect(RevisorFotosIA::corregirLecturasDelIvt($veredicto))->toBe($veredicto);
});
